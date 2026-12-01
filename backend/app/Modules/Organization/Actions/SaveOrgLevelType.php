<?php

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Models\OrgLevelType;
use App\Modules\Organization\Models\OrgUnit;
use App\Support\Exceptions\DomainRuleViolation;
use Illuminate\Support\Facades\DB;

final class SaveOrgLevelType
{
    /** @param array<string, mixed> $data */
    public function create(array $data): OrgLevelType
    {
        return DB::transaction(function () use ($data) {
            $this->assertParentsExist($data['allowed_parent_codes'] ?? [], $data['code']);

            return OrgLevelType::create($data);
        });
    }

    /** @param array<string, mixed> $data */
    public function update(OrgLevelType $level, array $data): OrgLevelType
    {
        unset($data['code']); // codes are stable identifiers referenced by templates

        return DB::transaction(function () use ($level, $data) {
            if (array_key_exists('allowed_parent_codes', $data)) {
                $this->assertParentsExist($data['allowed_parent_codes'], $level->code);
            }
            $level->fill($data + ['is_customised' => true])->save();

            return $level;
        });
    }

    public function delete(OrgLevelType $level): void
    {
        DB::transaction(function () use ($level) {
            if (OrgUnit::withTrashed()->where('level_type_id', $level->id)->exists()) {
                throw new DomainRuleViolation("“{$level->name}” is used by org units and cannot be deleted.", 'level_in_use');
            }

            OrgLevelType::query()->whereJsonContains('allowed_parent_codes', $level->code)->get()
                ->each(function (OrgLevelType $other) use ($level) {
                    $other->allowed_parent_codes = array_values(array_diff($other->allowed_parent_codes, [$level->code]));
                    $other->save();
                });

            $level->delete();
        });
    }

    /** @param list<string> $codes */
    private function assertParentsExist(array $codes, string $selfCode): void
    {
        $codes = array_values(array_diff(array_unique($codes), [$selfCode]));
        if ($codes === []) {
            return;
        }
        $known = OrgLevelType::query()->whereIn('code', $codes)->pluck('code')->all();
        $missing = array_diff($codes, $known);
        if ($missing !== []) {
            throw new DomainRuleViolation('Unknown parent level(s): '.implode(', ', $missing).'.', 'unknown_parent_level');
        }
    }
}
