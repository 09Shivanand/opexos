<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Modules\Files\Services\TenantStorage;
use App\Modules\Operations\Jobs\ProcessDataImport;
use App\Modules\Operations\Models\DataImport;
use App\Modules\Operations\Services\CsvImporter;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class DataImportController
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('imports.run'), 403);
        $imports = DataImport::query()->visibleTo($request->user(), 'imports.run')->with('file')
            ->orderByDesc('created_at')->limit(50)->get()->map(fn ($i) => $this->present($i, false));

        return ApiResponse::ok($imports);
    }

    public function templates(): JsonResponse
    {
        return ApiResponse::ok(collect(CsvImporter::COLUMNS)->map(fn ($cols, $entity) => [
            'entity' => $entity,
            'columns' => collect($cols)->map(fn ($rules, $col) => ['name' => $col, 'required' => $rules[0] === 'required'])->values(),
        ])->values());
    }

    public function store(Request $request, TenantStorage $storage): JsonResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'uuid', TenantRule::exists('organizations')],
            'entity' => ['required', Rule::in(array_keys(CsvImporter::COLUMNS))],
            'file' => ['required', 'file', 'max:10240'],
        ]);
        abort_unless($request->user()->hasPermission('imports.run', $data['organization_id']), 403);

        $file = $storage->store($request->file('file'), 'import');
        $import = DataImport::create([
            'organization_id' => $data['organization_id'],
            'entity' => $data['entity'],
            'file_id' => $file->id,
            'created_by' => $request->user()->id,
        ]);
        ProcessDataImport::dispatch($import->id, false);

        return ApiResponse::created($this->present($import->fresh('file'), true), 'File received. Checking it now.');
    }

    public function show(Request $request, string $import): JsonResponse
    {
        return ApiResponse::ok($this->present($this->find($request, $import), true));
    }

    public function commit(Request $request, string $import): JsonResponse
    {
        $model = $this->find($request, $import);
        if ($model->status !== 'validated') {
            throw new DomainRuleViolation('Only a checked import can be applied.', 'import_not_validated');
        }
        if ($model->rows_valid === 0) {
            throw new DomainRuleViolation('There are no valid rows to import.', 'import_empty');
        }
        $model->update(['status' => 'committing']);
        ProcessDataImport::dispatch($model->id, true);

        return ApiResponse::ok($this->present($model->fresh('file'), true), 'Importing now.');
    }

    public function errors(Request $request, string $import): Response
    {
        $model = $this->find($request, $import);
        $out = fopen('php://temp', 'w+');
        \App\Support\Csv\SafeCsv::put($out, ['row', 'column', 'problem']);
        foreach ($model->errors as $e) {
            \App\Support\Csv\SafeCsv::put($out, [$e['row'], $e['field'], $e['message']]);
        }
        rewind($out);

        return response(stream_get_contents($out), 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="import-'.$model->entity.'-errors.csv"',
        ]);
    }

    private function find(Request $request, string $id): DataImport
    {
        abort_unless(\Illuminate\Support\Str::isUuid($id), 404);
        $import = DataImport::query()->with('file')->findOrFail($id);
        abort_unless($request->user()->hasPermission('imports.run', $import->organization_id), 404);

        return $import;
    }

    /** @return array<string, mixed> */
    private function present(DataImport $i, bool $detail): array
    {
        return [
            'id' => $i->id,
            'organization_id' => $i->organization_id,
            'entity' => $i->entity,
            'file_name' => $i->file?->original_name,
            'status' => $i->status,
            'rows_total' => $i->rows_total,
            'rows_valid' => $i->rows_valid,
            'rows_created' => $i->rows_created,
            'rows_updated' => $i->rows_updated,
            'error_count' => count($i->errors ?? []),
            'errors' => $detail ? array_slice($i->errors ?? [], 0, 100) : null,
            'preview' => $detail ? $i->preview : null,
            'failure' => $i->failure,
            'committed_at' => $i->committed_at?->toIso8601String(),
            'created_at' => $i->created_at?->toIso8601String(),
        ];
    }
}
