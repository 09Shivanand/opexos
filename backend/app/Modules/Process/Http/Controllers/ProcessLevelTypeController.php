<?php

namespace App\Modules\Process\Http\Controllers;

use App\Modules\Process\Models\ProcessLevelType;
use App\Modules\Process\Models\ProcessNode;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ProcessLevelTypeController
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('processes.view') || $request->user()->hasPermission('configuration.manage'), 403);

        return ApiResponse::ok(ProcessLevelType::query()->orderBy('sort_order')->orderBy('name')->get()->map(fn ($l) => $this->present($l)));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('configuration.manage'), 403);
        $data = $request->validate($this->rules(true));
        $this->assertParents($data['allowed_parent_codes'] ?? [], $data['code']);
        $level = ProcessLevelType::create($data + ['sort_order' => (int) ProcessLevelType::query()->max('sort_order') + 10]);

        return ApiResponse::created($this->present($level), 'Level created.');
    }

    public function update(Request $request, ProcessLevelType $processLevelType): JsonResponse
    {
        abort_unless($request->user()->hasPermission('configuration.manage'), 403);
        $data = $request->validate($this->rules(false));
        if (isset($data['allowed_parent_codes'])) {
            $this->assertParents($data['allowed_parent_codes'], $processLevelType->code);
        }
        $processLevelType->fill($data + ['is_customised' => true])->save();

        return ApiResponse::ok($this->present($processLevelType), 'Level saved.');
    }

    public function destroy(Request $request, ProcessLevelType $processLevelType): JsonResponse
    {
        abort_unless($request->user()->hasPermission('configuration.manage'), 403);
        DB::transaction(function () use ($processLevelType) {
            if (ProcessNode::withTrashed()->where('level_type_id', $processLevelType->id)->exists()) {
                throw new DomainRuleViolation("“{$processLevelType->name}” is used in process maps and cannot be deleted.", 'level_in_use');
            }
            ProcessLevelType::query()->whereJsonContains('allowed_parent_codes', $processLevelType->code)->get()->each(function ($l) use ($processLevelType) {
                $l->allowed_parent_codes = array_values(array_diff($l->allowed_parent_codes, [$processLevelType->code]));
                $l->save();
            });
            $processLevelType->delete();
        });

        return ApiResponse::noContent('Level deleted.');
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return [
            'code' => $creating ? ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,39}$/', TenantRule::unique('process_level_types', 'code')] : ['prohibited'],
            'name' => [$req, 'string', 'max:80'],
            'plural_name' => [$req, 'string', 'max:80'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'allows_root' => ['sometimes', 'boolean'],
            'capturable' => ['sometimes', 'boolean'],
            'allowed_parent_codes' => ['sometimes', 'array', 'max:20'],
            'allowed_parent_codes.*' => ['string', 'distinct', 'regex:/^[a-z][a-z0-9_]{0,39}$/'],
        ];
    }

    /** @param list<string> $codes */
    private function assertParents(array $codes, string $self): void
    {
        $codes = array_values(array_diff($codes, [$self]));
        $missing = array_diff($codes, ProcessLevelType::query()->whereIn('code', $codes)->pluck('code')->all());
        if ($missing) {
            throw new DomainRuleViolation('Unknown parent level(s): '.implode(', ', $missing).'.', 'unknown_parent_level');
        }
    }

    /** @return array<string, mixed> */
    private function present(ProcessLevelType $l): array
    {
        return ['id' => $l->id, 'code' => $l->code, 'name' => $l->name, 'plural_name' => $l->plural_name, 'sort_order' => $l->sort_order, 'allows_root' => $l->allows_root, 'capturable' => $l->capturable, 'allowed_parent_codes' => $l->allowed_parent_codes ?? [], 'template_key' => $l->template_key];
    }
}
