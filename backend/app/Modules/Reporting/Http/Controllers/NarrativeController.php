<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Reporting\Models\ReportNarrative;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Written report sections. Saving text makes it a draft; a reviewer (findings.approve)
 * approves it before it is printed. Editing approved text sends it back to draft.
 */
final class NarrativeController
{
    public function index(Request $request, string $id, string $scopeType): JsonResponse
    {
        $subject = $this->subject($scopeType, $id);
        abort_unless($request->user()->hasPermission('reports.generate', $subject->organization_id), 403);
        $items = ReportNarrative::query()->where('scope_type', $scopeType)->where('scope_id', $subject->id)->with(['approver', 'editor'])->get()->keyBy('section');

        return ApiResponse::ok(collect(ReportNarrative::SECTIONS)->map(fn ($s) => isset($items[$s]) ? self::toArray($items[$s]) : ['section' => $s, 'id' => null, 'content' => null, 'status' => null, 'origin' => null])->values());
    }

    public function save(Request $request, string $id, string $section, string $scopeType): JsonResponse
    {
        $subject = $this->subject($scopeType, $id);
        abort_unless($request->user()->hasPermission('reports.generate', $subject->organization_id), 403);
        abort_unless(in_array($section, ReportNarrative::SECTIONS, true), 404);
        $data = $request->validate(['content' => ['required', 'string', 'min:10', 'max:20000']]);

        $n = ReportNarrative::query()->firstOrNew(['scope_type' => $scopeType, 'scope_id' => $subject->id, 'section' => $section]);
        if ($n->exists && $n->content === $data['content']) {
            return ApiResponse::ok(self::toArray($n->load(['approver', 'editor'])));
        }
        $n->content = $data['content'];
        $n->status = 'draft';
        $n->updated_by = $request->user()->id;
        $n->forceFill(['approved_by' => null, 'approved_at' => null]);
        $n->save();

        return ApiResponse::ok(self::toArray($n->fresh(['approver', 'editor'])), 'Saved as draft. It appears in reports once approved.');
    }

    public function approve(Request $request, string $narrative): JsonResponse
    {
        abort_unless(Str::isUuid($narrative), 404);
        $n = ReportNarrative::query()->findOrFail($narrative);
        $subject = $this->subject($n->scope_type, $n->scope_id);
        abort_unless($request->user()->hasPermission('findings.approve', $subject->organization_id), 403);
        if ($n->status === 'approved') {
            throw new DomainRuleViolation('This text is already approved.', 'already_approved');
        }
        $n->forceFill(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()])->save();
        if ($n->origin === 'ai' && $n->ai_interaction_id) {
            $drafted = collect(\App\Modules\Intelligence\Models\AiInteraction::query()->find($n->ai_interaction_id)?->output['result']['sections'] ?? [])->firstWhere('section', $n->section);
            app(\App\Modules\Intelligence\Services\AiReviewRecorder::class)->record($n->ai_interaction_id, $n->id, ($drafted['content'] ?? null) === $n->content ? 'accepted' : 'edited', $request->user());
        }

        return ApiResponse::ok(self::toArray($n->fresh(['approver', 'editor'])), 'Approved for reports.');
    }

    private function subject(string $scopeType, string $id): Model
    {
        abort_unless(in_array($scopeType, ['study', 'project'], true) && Str::isUuid($id), 404);
        $subject = $scopeType === 'study' ? Study::query()->findOrFail($id) : Project::query()->findOrFail($id);
        Gate::authorize('view', $subject);

        return $subject;
    }

    /** @return array<string, mixed> */
    private static function toArray(ReportNarrative $n): array
    {
        return [
            'id' => $n->id, 'section' => $n->section, 'content' => $n->content, 'status' => $n->status, 'origin' => $n->origin, 'ai_interaction_id' => $n->ai_interaction_id,
            'updated_by' => $n->editor ? ['id' => $n->editor->id, 'name' => $n->editor->name] : null,
            'approved_by' => $n->approver ? ['id' => $n->approver->id, 'name' => $n->approver->name] : null,
            'approved_at' => $n->approved_at?->toIso8601String(), 'updated_at' => $n->updated_at?->toIso8601String(),
        ];
    }
}
