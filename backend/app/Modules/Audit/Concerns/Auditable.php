<?php

namespace App\Modules\Audit\Concerns;

use App\Modules\Audit\Services\AuditLogger;

/**
 * Records create / update / delete of the model. Models may define:
 *   protected array $auditExclude = ['secret_column'];
 *   public function auditLabel(): string
 */
trait Auditable
{
    /** Bulk operations that record one summary event (template apply, imports) mute per-row auditing. */
    /**
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    public static function withoutAuditing(\Closure $callback): mixed
    {
        \App\Modules\Audit\Services\AuditMute::$depth++;
        try {
            return $callback();
        } finally {
            \App\Modules\Audit\Services\AuditMute::$depth--;
        }
    }

    public static function bootAuditable(): void
    {
        static::created(function ($model): void {
            $model->writeAudit('created', null, $model->auditableAttributes($model->getAttributes()));
        });

        static::updated(function ($model): void {
            $changes = $model->auditableAttributes($model->getChanges());
            if ($changes === []) {
                return;
            }
            $old = array_intersect_key($model->auditableAttributes($model->getOriginal()), $changes);
            $model->writeAudit('updated', $old, $changes);
        });

        static::deleted(function ($model): void {
            $model->writeAudit('deleted', $model->auditableAttributes($model->getOriginal()), null);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function auditableAttributes(array $attributes): array
    {
        $exclude = array_merge(['created_at', 'updated_at', 'tenant_id'], $this->auditExclude ?? []);

        return array_map(
            fn ($value) => $value instanceof \DateTimeInterface ? $value->format(DATE_ATOM) : $value,
            array_diff_key($attributes, array_flip($exclude)),
        );
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    protected function writeAudit(string $action, ?array $old, ?array $new): void
    {
        if (\App\Modules\Audit\Services\AuditMute::$depth > 0) {
            return;
        }

        app(AuditLogger::class)->record($this->getMorphClass().'.'.$action, $this, $old, $new);
    }
}
