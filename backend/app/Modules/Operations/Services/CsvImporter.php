<?php

namespace App\Modules\Operations\Services;

use App\Modules\Configuration\Models\ClassificationScheme;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Modules\Operations\Models\Batch;
use App\Modules\Operations\Models\DataImport;
use App\Modules\Operations\Models\Equipment;
use App\Modules\Operations\Models\Operator;
use App\Modules\Operations\Models\Team;
use App\Modules\Organization\Models\OrgUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Validates and imports equipment, operators or batches from CSV. Codes (not ids) reference
 * related records so files can be prepared in Excel. Idempotent: rows upsert on their code.
 */
final class CsvImporter
{
    public const MAX_ROWS = 5000;

    /** Column definitions per entity: header => [required, validation rules]. */
    public const COLUMNS = [
        'equipment' => [
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:160'],
            'org_unit_code' => ['nullable', 'string', 'max:40'],
            'type_code' => ['nullable', 'string', 'max:60'],
            'manufacturer' => ['nullable', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:120'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'active' => ['nullable', 'in:yes,no,true,false,1,0'],
        ],
        'operators' => [
            'code' => ['required', 'string', 'max:40'],
            'display_name' => ['nullable', 'string', 'max:160'],
            'team_code' => ['nullable', 'string', 'max:40'],
            'skill_level_code' => ['nullable', 'string', 'max:60'],
            'active' => ['nullable', 'in:yes,no,true,false,1,0'],
        ],
        'batches' => [
            'batch_no' => ['required', 'string', 'max:60'],
            'product' => ['nullable', 'string', 'max:160'],
            'campaign' => ['nullable', 'string', 'max:120'],
            'stage' => ['nullable', 'string', 'max:120'],
            'org_unit_code' => ['nullable', 'string', 'max:40'],
            'planned_start' => ['nullable', 'date'],
            'started_at' => ['nullable', 'date'],
            'ended_at' => ['nullable', 'date'],
            'status' => ['nullable', 'in:planned,in_progress,completed,cancelled'],
        ],
    ];

    /** @var array<string, array<string, string>> */
    private array $lookups = [];

    /**
     * @return array{rows: list<array<string, mixed>>, errors: list<array{row: int, field: string, message: string}>, total: int}
     */
    public function parse(DataImport $import, string $csv): array
    {
        $columns = self::COLUMNS[$import->entity];
        $lines = preg_split('/\r\n|\n|\r/', ltrim($csv, "\xEF\xBB\xBF"));
        $lines = array_values(array_filter($lines, fn ($l) => trim($l) !== ''));
        if ($lines === []) {
            return ['rows' => [], 'errors' => [['row' => 1, 'field' => '', 'message' => 'The file is empty.']], 'total' => 0];
        }

        $header = array_map(fn ($h) => strtolower(trim($h)), str_getcsv(array_shift($lines)));
        $missing = array_diff(array_keys(array_filter($columns, fn ($r) => $r[0] === 'required')), $header);
        $unknown = array_diff($header, array_keys($columns));
        $errors = [];
        foreach ($missing as $m) {
            $errors[] = ['row' => 1, 'field' => $m, 'message' => "Required column “{$m}” is missing."];
        }
        foreach ($unknown as $u) {
            $errors[] = ['row' => 1, 'field' => $u, 'message' => "Unknown column “{$u}”. Expected: ".implode(', ', array_keys($columns)).'.'];
        }
        if ($errors) {
            return ['rows' => [], 'errors' => $errors, 'total' => count($lines)];
        }
        if (count($lines) > self::MAX_ROWS) {
            return ['rows' => [], 'errors' => [['row' => 1, 'field' => '', 'message' => 'Files are limited to '.self::MAX_ROWS.' rows.']], 'total' => count($lines)];
        }

        $rows = [];
        $seen = [];
        $key = $import->entity === 'batches' ? 'batch_no' : 'code';
        foreach ($lines as $i => $line) {
            $rowNo = $i + 2;
            $values = str_getcsv($line);
            $record = [];
            foreach ($header as $idx => $col) {
                $v = isset($values[$idx]) ? trim($values[$idx]) : '';
                $record[$col] = $v === '' ? null : $v;
            }

            $v = Validator::make($record, $columns);
            if ($v->fails()) {
                foreach ($v->errors()->messages() as $field => $msgs) {
                    $errors[] = ['row' => $rowNo, 'field' => $field, 'message' => $msgs[0]];
                }

                continue;
            }

            $dupe = mb_strtolower((string) $record[$key]);
            if (isset($seen[$dupe])) {
                $errors[] = ['row' => $rowNo, 'field' => $key, 'message' => "Duplicate of row {$seen[$dupe]}."];

                continue;
            }
            $seen[$dupe] = $rowNo;

            [$mapped, $rowErrors] = $this->map($import, $record);
            foreach ($rowErrors as $field => $message) {
                $errors[] = ['row' => $rowNo, 'field' => $field, 'message' => $message];
            }
            if (! $rowErrors) {
                $rows[] = ['row' => $rowNo, 'data' => $mapped];
            }
        }

        return ['rows' => $rows, 'errors' => $errors, 'total' => count($lines)];
    }

    /**
     * @param  list<array{row: int, data: array<string, mixed>}>  $rows
     * @return array{created: int, updated: int, preview: list<array<string, mixed>>}
     */
    public function plan(DataImport $import, array $rows): array
    {
        [$class, $key] = $this->target($import->entity);
        $existing = $class::query()->where('organization_id', $import->organization_id)
            ->selectRaw("id, lower({$key}) as k")->pluck('id', 'k')->all();

        $created = $updated = 0;
        $preview = [];
        foreach ($rows as $r) {
            $exists = isset($existing[mb_strtolower((string) $r['data'][$key])]);
            $exists ? $updated++ : $created++;
            if (count($preview) < 20) {
                $preview[] = ['row' => $r['row'], 'action' => $exists ? 'update' : 'create', $key => $r['data'][$key], 'name' => $r['data']['name'] ?? $r['data']['display_name'] ?? $r['data']['product'] ?? null];
            }
        }

        return ['created' => $created, 'updated' => $updated, 'preview' => $preview];
    }

    /**
     * @param  list<array{row: int, data: array<string, mixed>}>  $rows
     * @return array{created: int, updated: int}
     */
    public function commit(DataImport $import, array $rows): array
    {
        [$class, $key] = $this->target($import->entity);
        $created = $updated = 0;

        DB::transaction(function () use ($rows, $class, $key, $import, &$created, &$updated) {
            foreach ($rows as $r) {
                /** @var Model|null $model */
                $model = $class::query()->where('organization_id', $import->organization_id)
                    ->whereRaw("lower({$key}) = ?", [mb_strtolower((string) $r['data'][$key])])->first();
                if ($model) {
                    $model->fill($r['data'])->save();
                    $updated++;
                } else {
                    (new $class(['organization_id' => $import->organization_id, ...$r['data']]))->save();
                    $created++;
                }
            }
        });

        return ['created' => $created, 'updated' => $updated];
    }

    /** @return array{0: class-string<Model>, 1: string} */
    private function target(string $entity): array
    {
        return match ($entity) {
            'equipment' => [Equipment::class, 'code'],
            'operators' => [Operator::class, 'code'],
            'batches' => [Batch::class, 'batch_no'],
        };
    }

    /**
     * @param  array<string, mixed>  $r
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function map(DataImport $import, array $r): array
    {
        $errors = [];
        $bool = fn ($v) => $v === null ? true : in_array(strtolower($v), ['yes', 'true', '1'], true);
        $ref = function (string $field, string $kind) use ($import, $r, &$errors): ?string {
            if (empty($r[$field])) {
                return null;
            }
            $id = $this->lookup($import, $kind)[mb_strtolower($r[$field])] ?? null;
            if ($id === null) {
                $errors[$field] = "No {$kind} with code “{$r[$field]}” in this organization.";
            }

            return $id;
        };

        $data = match ($import->entity) {
            'equipment' => [
                'code' => $r['code'], 'name' => $r['name'],
                'org_unit_id' => $ref('org_unit_code', 'org unit'),
                'type_value_id' => $ref('type_code', 'equipment type'),
                'manufacturer' => $r['manufacturer'] ?? null, 'model' => $r['model'] ?? null, 'serial_number' => $r['serial_number'] ?? null,
                'active' => $bool($r['active'] ?? null),
            ],
            'operators' => [
                'code' => $r['code'], 'display_name' => $r['display_name'] ?? null,
                'team_id' => $ref('team_code', 'team'),
                'skill_level_value_id' => $ref('skill_level_code', 'skill level'),
                'active' => $bool($r['active'] ?? null),
            ],
            'batches' => array_filter([
                'batch_no' => $r['batch_no'], 'product' => $r['product'] ?? null, 'campaign' => $r['campaign'] ?? null, 'stage' => $r['stage'] ?? null,
                'org_unit_id' => $ref('org_unit_code', 'org unit'),
                'planned_start' => $r['planned_start'] ?? null, 'started_at' => $r['started_at'] ?? null, 'ended_at' => $r['ended_at'] ?? null,
                'status' => $r['status'] ?? 'planned',
            ], fn ($v) => $v !== null),
        };

        if ($import->entity === 'batches' && ! empty($r['started_at']) && ! empty($r['ended_at']) && strtotime($r['ended_at']) < strtotime($r['started_at'])) {
            $errors['ended_at'] = 'Ends before it starts.';
        }

        return [$data, $errors];
    }

    /** @return array<string, string> lower(code) => id */
    private function lookup(DataImport $import, string $kind): array
    {
        return $this->lookups[$kind] ??= match ($kind) {
            'org unit' => OrgUnit::query()->where('organization_id', $import->organization_id)->selectRaw('id, lower(code) as k')->pluck('id', 'k')->all(),
            'team' => Team::query()->where('organization_id', $import->organization_id)->selectRaw('id, lower(code) as k')->pluck('id', 'k')->all(),
            'equipment type' => $this->classification(ClassificationScheme::EQUIPMENT_TYPE),
            'skill level' => $this->classification(ClassificationScheme::SKILL_LEVEL),
        };
    }

    /** @return array<string, string> */
    private function classification(string $schemeCode): array
    {
        return ClassificationValue::query()
            ->whereIn('scheme_id', ClassificationScheme::query()->where('code', $schemeCode)->select('id'))
            ->selectRaw('id, lower(code) as k')->pluck('id', 'k')->all();
    }
}
