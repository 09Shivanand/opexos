<?php

namespace App\Support\Tree;

use App\Support\Exceptions\DomainRuleViolation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Shared mechanics for configurable trees stored as adjacency list + materialised path
 * ("/root/child/self/") + depth: placement rules, cycle prevention, moving whole subtrees.
 *
 * Tree models need: organization_id (nullable allowed), parent_id, level_type_id, path, depth,
 * and a levelType() relation returning a TreeLevel.
 */
final class TreeService
{
    /** @param class-string<Model> $nodeClass */
    public function __construct(
        private readonly string $nodeClass,
        private readonly string $levelClass,
        private readonly string $noun,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            /** @var TreeLevel $level */
            $level = $this->levelClass::query()->findOrFail($data['level_type_id']);
            $parent = ! empty($data['parent_id']) ? $this->nodeClass::query()->lockForUpdate()->findOrFail($data['parent_id']) : null;

            if ($parent && $parent->organization_id !== ($data['organization_id'] ?? null)) {
                throw new DomainRuleViolation('The parent belongs to a different organization.', 'parent_organization_mismatch');
            }
            self::assertLevelFits($level, $parent?->levelType);

            $node = new $this->nodeClass($data);
            $node->id = (string) Str::uuid7();
            $node->path = ($parent?->path ?? '/').$node->id.'/';
            $node->depth = $parent ? $parent->depth + 1 : 0;
            $node->save();

            return $node->load('levelType');
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Model $node, array $data): Model
    {
        return DB::transaction(function () use ($node, $data) {
            $node = $this->nodeClass::query()->lockForUpdate()->findOrFail($node->getKey());

            $moving = array_key_exists('parent_id', $data) && $data['parent_id'] !== $node->parent_id;
            $relevelling = isset($data['level_type_id']) && $data['level_type_id'] !== $node->level_type_id;

            $parent = $moving
                ? ($data['parent_id'] ? $this->nodeClass::query()->lockForUpdate()->findOrFail($data['parent_id']) : null)
                : $node->parent;
            $level = $relevelling ? $this->levelClass::query()->findOrFail($data['level_type_id']) : $node->levelType;

            if ($moving && $parent) {
                if ($parent->organization_id !== $node->organization_id) {
                    throw new DomainRuleViolation("An {$this->noun} cannot be moved to a different organization.", 'parent_organization_mismatch');
                }
                if ($parent->getKey() === $node->getKey() || str_starts_with($parent->path, $node->path)) {
                    throw new DomainRuleViolation("An {$this->noun} cannot be moved under itself or its descendants.", 'hierarchy_cycle');
                }
            }

            if ($moving || $relevelling) {
                self::assertLevelFits($level, $parent?->levelType);
            }

            if ($relevelling) {
                $childLevels = $this->levelClass::query()->whereIn('id', $node->children()->select('level_type_id'))->get();
                foreach ($childLevels as $childLevel) {
                    self::assertLevelFits($childLevel, $level);
                }
            }

            $oldPath = $node->path;
            $oldDepth = $node->depth;
            $node->fill(collect($data)->except(['organization_id'])->all());

            if ($moving) {
                $node->path = ($parent?->path ?? '/').$node->getKey().'/';
                $node->depth = $parent ? $parent->depth + 1 : 0;
            }
            $node->save();

            if ($moving) {
                $table = $node->getTable();
                DB::update(
                    "update {$table} set path = ? || substr(path, ?), depth = depth + ? where tenant_id = ? and path like ? and id <> ?",
                    [$node->path, strlen($oldPath) + 1, $node->depth - $oldDepth, $node->tenant_id, $oldPath.'%', $node->getKey()],
                );
            }

            return $node->load('levelType');
        });
    }

    public function delete(Model $node): void
    {
        DB::transaction(function () use ($node) {
            if ($node->children()->exists()) {
                throw new DomainRuleViolation('Remove or move the child units first.', 'has_children');
            }
            $node->delete();
        });
    }

    public static function assertLevelFits(TreeLevel $level, ?TreeLevel $parentLevel): void
    {
        if ($level->canBeChildOf($parentLevel)) {
            return;
        }

        throw new DomainRuleViolation(
            $parentLevel === null
                ? "A {$level->displayName()} cannot be placed at the top of the hierarchy."
                : "A {$level->displayName()} cannot be placed under a {$parentLevel->displayName()}.",
            'invalid_hierarchy_level',
        );
    }

    /** @return list<string> */
    public static function ancestorIds(string $path): array
    {
        $ids = array_values(array_filter(explode('/', $path)));
        array_pop($ids);

        return $ids;
    }
}
