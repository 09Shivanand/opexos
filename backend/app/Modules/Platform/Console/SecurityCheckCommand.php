<?php

namespace App\Modules\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Verifies the security posture the code relies on but cannot enforce by itself.
 * Run it as the RUNTIME role at deploy time and in CI. Exit code 1 on any failure;
 * warnings become failures in production or with --strict.
 *
 *   database  · runtime role is not superuser, cannot bypass RLS, owns no table
 *   isolation · every table with tenant_id has RLS enabled + forced, every policy tenant-bound
 *   integrity · append-only / immutability triggers present and enabled
 *   config    · debug off, app key set, token lifetime bounded, explicit CORS origins
 */
final class SecurityCheckCommand extends Command
{
    protected $signature = 'opexos:security-check {--strict : Treat warnings as failures} {--json : Machine-readable output}';

    protected $description = 'Verify database isolation, integrity triggers and production configuration';

    /** Tables whose rows are read before a tenant is known (documented in docs/database). */
    public const GLOBAL_TABLES = ['personal_access_tokens'];

    /** Triggers that make history tamper-evident. */
    public const REQUIRED_TRIGGERS = [
        'audit_logs' => ['audit_logs_no_update_delete', 'audit_logs_no_truncate'],
        'observations' => ['observations_immutable'],
        'observation_classifications' => ['observation_classifications_immutable'],
        'observation_attachments' => ['observation_attachments_immutable'],
        'ai_interactions' => ['ai_interactions_immutable'],
        'action_comments' => ['action_comments_immutable'],
        'template_versions' => ['template_versions_no_edit'],
        'tenant_deletions' => ['tenant_deletions_guard', 'tenant_deletions_no_truncate'],
    ];

    /** @var list<array{level: string, area: string, message: string}> */
    private array $findings = [];

    public function handle(): int
    {
        $strict = $this->option('strict') || app()->isProduction();

        $this->database($strict);
        $this->isolation();
        $this->integrity();
        $this->configuration($strict);

        $failures = array_filter($this->findings, fn ($f) => $f['level'] === 'fail');
        if ($this->option('json')) {
            $this->line(json_encode(['ok' => ! $failures, 'findings' => $this->findings], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            foreach ($this->findings as $f) {
                $this->line(sprintf('%-5s %-10s %s', strtoupper($f['level']), $f['area'], $f['message']));
            }
            $this->line($failures ? sprintf('%d check(s) failed.', count($failures)) : 'Security checks passed.');
        }

        return $failures ? self::FAILURE : self::SUCCESS;
    }

    private function add(string $level, string $area, string $message): void
    {
        $this->findings[] = compact('level', 'area', 'message');
    }

    private function database(bool $strict): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->add('fail', 'database', 'PostgreSQL is required: tenant isolation relies on row-level security.');

            return;
        }
        $role = DB::selectOne('select current_user as name, rolsuper, rolbypassrls from pg_roles where rolname = current_user');
        if ($role->rolsuper || $role->rolbypassrls) {
            $this->add('fail', 'database', "Role {$role->name} is a superuser or bypasses RLS: tenant isolation is off.");
        } else {
            $this->add('ok', 'database', "Role {$role->name} is subject to row-level security.");
        }
        $owned = DB::selectOne("select count(*) as c from pg_tables where schemaname = 'public' and tableowner = current_user")->c;
        if ($owned > 0) {
            $this->add($strict ? 'fail' : 'warn', 'database', "Role {$role->name} owns {$owned} tables and could ALTER them (disable RLS or triggers). Migrate as a separate owner role and run opexos:grant-runtime-role.");
        } else {
            $this->add('ok', 'database', 'The runtime role owns no tables (no DDL possible).');
        }
    }

    private function isolation(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        $tables = collect(DB::select(
            "select c.table_name, k.relrowsecurity, k.relforcerowsecurity
               from information_schema.columns c
               join pg_class k on k.relname = c.table_name and k.relkind in ('r', 'p')
               join pg_namespace n on n.oid = k.relnamespace and n.nspname = 'public'
              where c.table_schema = 'public' and c.column_name = 'tenant_id'"
        ))->reject(fn ($t) => in_array($t->table_name, self::GLOBAL_TABLES, true));

        $bad = [];
        foreach ($tables as $t) {
            if (! $t->relrowsecurity || ! $t->relforcerowsecurity) {
                $bad[] = "{$t->table_name} (RLS ".(! $t->relrowsecurity ? 'disabled' : 'not forced').')';

                continue;
            }
            $policies = DB::select('select policyname, qual, with_check from pg_policies where schemaname = ? and tablename = ?', ['public', $t->table_name]);
            if (! $policies) {
                $bad[] = "{$t->table_name} (no policy)";
            }
            foreach ($policies as $p) {
                $using = str_contains((string) $p->qual, "current_setting('app.tenant_id'");
                $check = str_contains((string) ($p->with_check ?? $p->qual), "current_setting('app.tenant_id'");
                if (! $using || ! $check) {
                    $bad[] = "{$t->table_name}.{$p->policyname} (".(! $using ? 'USING' : 'WITH CHECK').' not tenant-bound)';
                }
            }
        }
        $bad
            ? $this->add('fail', 'isolation', 'Not isolated: '.implode(', ', $bad))
            : $this->add('ok', 'isolation', sprintf('%d tenant tables: RLS enabled, forced and tenant-bound.', $tables->count()));
    }

    private function integrity(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        $present = collect(DB::select("select c.relname as tbl, t.tgname, t.tgenabled from pg_trigger t join pg_class c on c.oid = t.tgrelid where not t.tgisinternal"))
            ->groupBy('tbl');
        $missing = [];
        foreach (self::REQUIRED_TRIGGERS as $table => $names) {
            foreach ($names as $name) {
                $t = $present->get($table)?->firstWhere('tgname', $name);
                if (! $t) {
                    $missing[] = "{$table}.{$name} missing";
                } elseif ($t->tgenabled === 'D') {
                    $missing[] = "{$table}.{$name} disabled";
                }
            }
        }
        $missing
            ? $this->add('fail', 'integrity', implode(', ', $missing))
            : $this->add('ok', 'integrity', 'Audit log, raw observations, AI interactions and comments are append-only.');
    }

    private function configuration(bool $strict): void
    {
        $level = $strict ? 'fail' : 'warn';
        if (config('app.debug')) {
            $this->add($level, 'config', 'APP_DEBUG is on: errors would expose stack traces and settings.');
        }
        if (! config('app.key')) {
            $this->add('fail', 'config', 'APP_KEY is not set.');
        }
        // Tokens get expires_at from the workspace setting, bounded by this ceiling.
        foreach (['token_ttl_minutes' => 'SANCTUM_TOKEN_TTL_MINUTES', 'max_token_ttl_minutes' => 'SANCTUM_MAX_TOKEN_TTL_MINUTES'] as $key => $env) {
            $ttl = (int) config("opexos.auth.{$key}");
            if ($ttl <= 0 || $ttl > 24 * 60) {
                $this->add($level, 'config', "Access tokens must expire within 24 hours ({$env} = {$ttl}).");
            }
        }
        $origins = (array) config('cors.allowed_origins', []);
        if (in_array('*', $origins, true)) {
            $this->add($level, 'config', 'CORS allows any origin; list the SPA origins in FRONTEND_URLS.');
        }
        if (config('opexos.files.scanner') !== 'clamav') {
            // Customers upload attachments and imports; production must scan them.
            $this->add(app()->isProduction() ? 'fail' : 'warn', 'config', 'Uploaded files are not virus-scanned (FILES_VIRUS_SCANNER=clamav).');
        }
        if (app()->isProduction() && ! str_starts_with((string) config('app.url'), 'https://')) {
            $this->add('fail', 'config', 'APP_URL must use https in production.');
        }
        if (! collect($this->findings)->where('area', 'config')->count()) {
            $this->add('ok', 'config', 'Debug off, key set, tokens expire, CORS origins explicit.');
        }
    }
}
