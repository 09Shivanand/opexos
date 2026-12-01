<?php

namespace App\Modules\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Run as the OWNER role after migrations. Gives the runtime role data access only:
 * SELECT/INSERT/UPDATE/DELETE on tables, USAGE on sequences, EXECUTE on functions.
 * The runtime role then cannot ALTER a table, so it can neither switch row-level
 * security off nor disable the append-only triggers (audit log, raw observations).
 */
final class GrantRuntimeRoleCommand extends Command
{
    protected $signature = 'opexos:grant-runtime-role {role? : Runtime role (default DB_RUNTIME_USERNAME)}';

    protected $description = 'Grant the runtime database role data-only access to the schema (run as the owner after migrating)';

    public function handle(): int
    {
        $role = (string) ($this->argument('role') ?: env('DB_RUNTIME_USERNAME', ''));
        if ($role === '') {
            $this->info('No separate runtime role configured (DB_RUNTIME_USERNAME); nothing to grant.');

            return self::SUCCESS;
        }
        if (! preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $role)) {
            $this->error('Invalid role name.');

            return self::FAILURE;
        }
        $me = DB::selectOne('select current_user as u')->u;
        if ($role === $me) {
            $this->error('The runtime role must differ from the role that owns the schema.');

            return self::FAILURE;
        }
        if (! DB::selectOne('select 1 as x from pg_roles where rolname = ?', [$role])) {
            $this->error("Role {$role} does not exist.");

            return self::FAILURE;
        }

        $q = '"'.$role.'"';
        foreach ([
            "GRANT USAGE ON SCHEMA public TO {$q}",
            "GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO {$q}",
            "GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO {$q}",
            "GRANT EXECUTE ON ALL FUNCTIONS IN SCHEMA public TO {$q}",
            // Tables created by later migrations follow automatically.
            "ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO {$q}",
            "ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO {$q}",
            "ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT EXECUTE ON FUNCTIONS TO {$q}",
            // No DDL, no TRUNCATE (TRUNCATE ignores row-level security).
            "REVOKE CREATE ON SCHEMA public FROM {$q}",
            "REVOKE TRUNCATE, REFERENCES, TRIGGER ON ALL TABLES IN SCHEMA public FROM {$q}",
        ] as $sql) {
            DB::statement($sql);
        }
        $this->info("Runtime role {$role}: data access granted, schema changes not.");

        return self::SUCCESS;
    }
}
