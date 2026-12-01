<?php

namespace App\Modules\Configuration\Http\Controllers;

use App\Modules\Configuration\Actions\ApplyIndustryTemplate;
use App\Modules\Configuration\Models\IndustryTemplate;
use App\Modules\Configuration\Models\TemplateApplication;
use App\Modules\Configuration\Models\TemplateVersion;
use App\Modules\Configuration\Services\TemplateRegistry;
use App\Modules\Process\Actions\ImportProcessLibrary;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class TemplateController
{
    /** Catalogue of published templates with what this workspace has applied. */
    public function index(Request $request, TenantContext $context): JsonResponse
    {
        abort_unless($request->user()->hasPermission('configuration.manage') || $request->user()->hasPermission('processes.view'), 403);

        $applied = TemplateApplication::query()->with('version.template')->orderByDesc('applied_at')->get();
        $latestApplied = $applied->groupBy(fn ($a) => $a->version->template->code)->map->first();

        $templates = $context->runAsPlatform(fn () => IndustryTemplate::query()->where('status', 'active')->orderBy('name')->get())
            ->map(function (IndustryTemplate $t) use ($latestApplied) {
                $latest = $t->latestPublished();
                $mine = $latestApplied->get($t->code);

                return [
                    'code' => $t->code,
                    'name' => $t->name,
                    'description' => $t->description,
                    'latest_version' => $latest?->version,
                    'latest_version_id' => $latest?->id,
                    'applied_version' => $mine?->version->version,
                    'applied_at' => $mine?->applied_at?->toIso8601String(),
                    'upgrade_available' => $mine && $latest && version_compare($latest->version, $mine->version->version, '>'),
                    'counts' => $latest ? [
                        'process_library' => self::countNodes($latest->definition['process_library'] ?? []),
                        'classification_schemes' => count($latest->definition['classification_schemes'] ?? []),
                        'kpis' => count($latest->definition['kpis'] ?? []),
                        'custom_fields' => count($latest->definition['custom_fields'] ?? []),
                    ] : null,
                ];
            })->values();

        return ApiResponse::ok($templates, meta: [
            'history' => $applied->take(20)->map(fn ($a) => ['template' => $a->version->template->code, 'version' => $a->version->version, 'applied_at' => $a->applied_at->toIso8601String(), 'summary' => $a->summary])->values(),
        ]);
    }

    public function apply(Request $request, ApplyIndustryTemplate $apply): JsonResponse
    {
        abort_unless($request->user()->hasPermission('configuration.manage'), 403);
        $data = $request->validate([
            'version_id' => ['required', 'uuid', Rule::exists('template_versions', 'id')->where('status', 'published')],
            'organization_id' => ['nullable', 'uuid', TenantRule::exists('organizations')],
            'sections' => ['nullable', 'array'],
            'sections.*' => [Rule::in(ApplyIndustryTemplate::SECTIONS)],
        ]);

        $version = TemplateVersion::query()->findOrFail($data['version_id']);
        $result = $apply->handle($version, $request->user(), $data['organization_id'] ?? null, $data['sections'] ?? null);

        return ApiResponse::ok($result, "{$version->definition['name']} {$version->version} applied.");
    }

    /** What would change when moving from the applied version to another one. */
    public function diff(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('configuration.manage'), 403);
        $data = $request->validate(['from' => ['required', 'uuid', Rule::exists('template_versions', 'id')], 'to' => ['required', 'uuid', Rule::exists('template_versions', 'id')]]);
        $from = TemplateVersion::query()->findOrFail($data['from']);
        $to = TemplateVersion::query()->findOrFail($data['to']);
        if ($from->template_id !== $to->template_id) {
            throw new DomainRuleViolation('Both versions must belong to the same template.', 'template_mismatch');
        }

        return ApiResponse::ok(TemplateRegistry::diff($from->definition, $to->definition));
    }

    /** A template's process library as a tree, for the import picker. */
    public function library(Request $request, string $code, TemplateRegistry $registry): JsonResponse
    {
        abort_unless($request->user()->hasPermission('processes.view'), 403);
        $version = $registry->latest($code) ?? abort(404);

        return ApiResponse::ok([
            'version_id' => $version->id,
            'version' => $version->version,
            'nodes' => $version->definition['process_library'] ?? [],
        ]);
    }

    public function importLibrary(Request $request, ImportProcessLibrary $import): JsonResponse
    {
        $data = $request->validate([
            'version_id' => ['required', 'uuid', Rule::exists('template_versions', 'id')->where('status', 'published')],
            'organization_id' => ['nullable', 'uuid', TenantRule::exists('organizations')],
            'parent_id' => ['nullable', 'uuid'],
            'org_unit_id' => ['nullable', 'uuid'],
            'node_keys' => ['required', 'array', 'min:1', 'max:500'],
            'node_keys.*' => ['string', 'max:120'],
            'on_conflict' => ['nullable', Rule::in(['skip', 'rename'])],
        ]);
        $org = $data['organization_id'] ?? null;
        Gate::authorize('create', [\App\Modules\Process\Models\ProcessNode::class, $org]);
        if (! empty($data['parent_id'])) {
            $request->validate(['parent_id' => [$org ? TenantRule::inOrganization('process_nodes', $org) : TenantRule::exists('process_nodes')]]);
        }
        if (! empty($data['org_unit_id'])) {
            $request->validate(['org_unit_id' => [TenantRule::inOrganization('org_units', $org)]]);
        }

        $result = $import->handle(TemplateVersion::query()->findOrFail($data['version_id']), $org, $data['node_keys'], $data['parent_id'] ?? null, $data['org_unit_id'] ?? null, $data['on_conflict'] ?? 'skip');

        return ApiResponse::ok($result, "{$result['created']} element(s) imported.");
    }

    /** @param list<array<string, mixed>> $nodes */
    private static function countNodes(array $nodes): int
    {
        return array_sum(array_map(fn ($n) => 1 + self::countNodes($n['children'] ?? []), $nodes));
    }
}
