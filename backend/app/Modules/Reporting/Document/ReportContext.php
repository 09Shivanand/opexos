<?php

namespace App\Modules\Reporting\Document;

use App\Modules\Analysis\Services\AnalysisCache;
use App\Modules\Configuration\Services\Vocabulary;
use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Improvement\Models\Action;
use App\Modules\Improvement\Models\Benefit;
use App\Modules\Improvement\Models\Finding;
use App\Modules\Improvement\Models\Recommendation;
use App\Modules\Kpi\Services\KpiService;
use App\Modules\Organization\Models\Organization;
use App\Modules\Reporting\Models\ReportNarrative;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Everything a report may print, loaded lazily and only from approved or valid data:
 * analysis from valid observations, findings and recommendations that were approved,
 * actions that implement approved recommendations, narratives a person approved.
 */
final class ReportContext
{
    /** @var array<string, mixed> */
    private array $memo = [];

    /** Report version: the n-th generation of this template for this subject. */
    public int $version = 1;

    /**
     * @param  array<string, mixed>  $branding
     */
    public function __construct(
        public readonly string $scopeType,
        public readonly Study|Project $subject,
        public readonly Organization $organization,
        public readonly array $branding,
        public readonly Vocabulary $vocabulary,
        private readonly AnalysisCache $analysis,
        private readonly KpiService $kpis,
        public readonly CarbonImmutable $generatedAt,
        public readonly ?string $requestedBy = null,
    ) {}

    public function isStudy(): bool
    {
        return $this->scopeType === 'study';
    }

    public function study(): ?Study
    {
        return $this->subject instanceof Study ? $this->subject : null;
    }

    public function project(): Project
    {
        return $this->memo['project'] ??= $this->subject instanceof Project ? $this->subject : Project::query()->findOrFail($this->subject->project_id);
    }

    /** @return Collection<int, Study> */
    public function studies(): Collection
    {
        return $this->memo['studies'] ??= $this->isStudy()
            ? collect([$this->subject])
            : Study::query()->where('project_id', $this->subject->id)->whereNotIn('status', ['cancelled'])->orderBy('code')->get();
    }

    /** @return array<string, mixed>|null */
    public function analysis(string $kind, ?Study $study = null, array $options = []): ?array
    {
        $study ??= $this->study();
        if (! $study) {
            return null;
        }
        $key = "a:{$study->id}:{$kind}:".json_encode($options);

        return $this->memo[$key] ??= $this->analysis->get($study, $kind, [], $options)['data'];
    }

    /** @return list<array<string, mixed>> KPIs with a value, latest first computed if missing */
    public function kpis(): array
    {
        if (! isset($this->memo['kpis'])) {
            $exists = \App\Modules\Kpi\Models\KpiValue::query()->where('scope_type', $this->scopeType)->where('scope_id', $this->subject->id)->exists();
            if (! $exists) {
                $this->isStudy() ? $this->kpis->computeForStudy($this->subject) : $this->kpis->computeForProject($this->subject);
            }
            $this->memo['kpis'] = $this->kpis->latest($this->scopeType, $this->subject->id, true);
        }

        return $this->memo['kpis'];
    }

    /** @return Collection<int, Finding> approved or closed findings only */
    public function findings(): Collection
    {
        return $this->memo['findings'] ??= Finding::query()
            ->whereIn('status', Finding::PUBLISHED)
            ->when($this->isStudy(), fn ($q) => $q->where('study_id', $this->subject->id), fn ($q) => $q->where('project_id', $this->subject->id))
            ->with(['severity', 'category', 'study', 'kpi', 'owner'])->withCount('evidence')
            ->get()->sortBy(fn (Finding $f) => [self::severityRank($f->severity?->semantic), $f->reviewed_at?->getTimestamp() ?? 0])->values();
    }

    /** @return Collection<int, Recommendation> approved or implemented */
    public function recommendations(): Collection
    {
        return $this->memo['recs'] ??= Recommendation::query()->whereIn('status', Recommendation::PUBLISHED)
            ->whereIn('finding_id', $this->findings()->pluck('id'))->with(['owner', 'finding'])->orderBy('priority')->orderBy('created_at')->get();
    }

    /** @return Collection<int, Action> */
    public function actions(): Collection
    {
        return $this->memo['actions'] ??= Action::query()->whereIn('recommendation_id', $this->recommendations()->pluck('id'))
            ->where('status', '!=', 'cancelled')->with(['owner', 'recommendation'])->orderByRaw('due_on asc nulls last')->get();
    }

    /** @return Collection<int, Benefit> */
    public function benefits(): Collection
    {
        return $this->memo['benefits'] ??= Benefit::query()->whereIn('action_id', $this->actions()->pluck('id'))->with(['kpi', 'action'])->get();
    }

    /** Approved narrative text for a section, or null. */
    public function narrative(string $section): ?string
    {
        $this->memo['narratives'] ??= ReportNarrative::query()->where('scope_type', $this->scopeType)->where('scope_id', $this->subject->id)
            ->where('status', 'approved')->pluck('content', 'section')->all();

        return $this->memo['narratives'][$section] ?? null;
    }

    /** @return list<string> sections whose approved text started as an AI draft */
    public function aiAssistedSections(): array
    {
        return ReportNarrative::query()->where('scope_type', $this->scopeType)->where('scope_id', $this->subject->id)
            ->where('status', 'approved')->where('origin', 'ai')->pluck('section')->all();
    }

    public function term(string $key, bool $plural = false): string
    {
        return $plural ? $this->vocabulary->plural($key) : $this->vocabulary->singular($key);
    }

    public static function severityRank(?string $semantic): int
    {
        return match ($semantic) {
            'critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3, default => 4,
        };
    }
}
