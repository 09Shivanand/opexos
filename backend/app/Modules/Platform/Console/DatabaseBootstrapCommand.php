<?php

namespace App\Modules\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;

/**
 * One-time setup of a managed PostgreSQL (RDS, Cloud SQL, Azure) — what docker/postgres/init.sql
 * does for the local stack. Run it connected as the provider's admin user:
 *
 *   DB_USERNAME=<admin> DB_PASSWORD=… DB_DATABASE=postgres \
 *   DB_OWNER_USERNAME=opexos_owner DB_OWNER_PASSWORD=… DB_RUNTIME_USERNAME=opexos_app DB_RUNTIME_PASSWORD=… \
 *   php artisan opexos:db-bootstrap --database=opexos
 *
 * Creates (or re-passwords) the owner and runtime roles — neither superuser nor able to bypass
 * row-level security — and the database owned by the owner role, with nobody else allowed to
 * create objects in it. Safe to run again.
 */
final class DatabaseBootstrapCommand extends Command
{
    protected $signature = 'opexos:db-bootstrap {--database=opexos : Database to create for OpExOS}';

    protected $description = 'Create the owner and runtime database roles and the OpExOS database (run once as the admin user)';

    public function handle(): int
    {
        $db = (string) $this->option('database');
        $owner = (string) env('DB_OWNER_USERNAME', 'opexos_owner');
        $runtime = (string) env('DB_RUNTIME_USERNAME', 'opexos_app');
        $passwords = [$owner => (string) env('DB_OWNER_PASSWORD', ''), $runtime => (string) env('DB_RUNTIME_PASSWORD', '')];
        foreach ([$db, $owner, $runtime] as $name) {
            if (! preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $name)) {
                $this->error("Invalid identifier: {$name}");

                return self::INVALID;
            }
        }
        foreach ($passwords as $role => $password) {
            if (strlen($password) < 16) {
                $this->error("Set a password of at least 16 characters for {$role}.");

                return self::INVALID;
            }
        }
        if ($owner === $runtime) {
            $this->error('The owner and runtime roles must differ.');

            return self::INVALID;
        }

        $pdo = DB::connection()->getPdo();
        $admin = DB::selectOne('select current_user as u')->u;
        foreach ($passwords as $role => $password) {
            $exists = DB::selectOne('select 1 as x from pg_roles where rolname = ?', [$role]);
            $verb = $exists ? 'ALTER' : 'CREATE';
            DB::statement("{$verb} ROLE \"{$role}\" LOGIN PASSWORD ".$pdo->quote($password).' NOSUPERUSER NOBYPASSRLS NOCREATEROLE NOCREATEDB');
            $this->line(($exists ? 'Updated' : 'Created')." role {$role}.");
        }
        // Managed services: the admin must be a member of a role to create objects owned by it.
        DB::statement("GRANT \"{$owner}\" TO \"{$admin}\"");

        if (! DB::selectOne('select 1 as x from pg_database where datname = ?', [$db])) {
            DB::statement("CREATE DATABASE \"{$db}\" OWNER \"{$owner}\"");
            $this->line("Created database {$db}.");
        } else {
            DB::statement("ALTER DATABASE \"{$db}\" OWNER TO \"{$owner}\"");
        }

        // Schema rights live inside the new database: connect to it with the same credentials.
        $c = config('database.connections.'.config('database.default'));
        $target = new PDO(sprintf('pgsql:host=%s;port=%s;dbname=%s;sslmode=%s', $c['host'], $c['port'], $db, $c['sslmode'] ?? 'prefer'), $c['username'], $c['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach ([
            "ALTER SCHEMA public OWNER TO \"{$owner}\"",
            'REVOKE CREATE ON SCHEMA public FROM PUBLIC',
            "GRANT USAGE ON SCHEMA public TO \"{$runtime}\"",
        ] as $sql) {
            $target->exec($sql);
        }

        $this->info("Ready: migrate as {$owner} (then opexos:grant-runtime-role), run the application as {$runtime}.");

        return self::SUCCESS;
    }
}
