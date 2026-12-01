<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL Row-Level Security helpers used by migrations.
 * See docs/architecture/02-multi-tenancy.md.
 */
final class Rls
{
    public static function enable(string $table, bool $allowPlatformRows = false): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $tenant = "tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid";
        $bypass = "current_setting('app.bypass_tenant', true) = 'on'";
        $condition = "({$tenant} OR {$bypass}";
        if ($allowPlatformRows) {
            $condition .= " OR (tenant_id IS NULL AND current_setting('app.platform_scope', true) = 'on')";
        }
        $condition .= ')';

        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
        DB::statement("CREATE POLICY tenant_isolation ON {$table} USING {$condition} WITH CHECK {$condition}");
    }

    public static function disable(string $table): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
        DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
    }
}
