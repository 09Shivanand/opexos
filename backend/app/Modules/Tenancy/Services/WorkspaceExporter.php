<?php

namespace App\Modules\Tenancy\Services;

use App\Modules\Files\Models\StoredFile;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Writes the current workspace to a ZIP: one JSON-lines file per table (data/<table>.jsonl),
 * every stored file (files/…), workspace.json, manifest.json and a README. Runs under the
 * workspace's tenant context, so row-level security limits it to that workspace.
 *
 * Secrets are never exported: password and token hashes, sessions, reset links.
 */
final class WorkspaceExporter
{
    public const FORMAT_VERSION = 1;

    /** Tables that only hold credentials or sessions. */
    public const SKIP_TABLES = ['personal_access_tokens', 'password_reset_tokens'];

    /** Columns that hold credentials. */
    public const SKIP_COLUMNS = ['users' => ['password', 'remember_token'], 'user_invitations' => ['token_hash']];

    public function __construct(private readonly TenantContext $context) {}

    /** @return array{path: string, row_counts: array<string, int>, file_count: int} */
    public function build(?string $excludeFileId = null): array
    {
        $tenant = $this->context->tenant() ?? throw new RuntimeException('Export runs inside a workspace.');
        $path = tempnam(sys_get_temp_dir(), 'opexos-export-').'.zip';
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export archive.');
        }
        $tmp = [];
        $counts = [];

        foreach ($this->tables() as $table) {
            $skip = self::SKIP_COLUMNS[$table] ?? [];
            $file = tempnam(sys_get_temp_dir(), 'opexos-t-');
            $tmp[] = $file;
            $h = fopen($file, 'wb');
            $n = 0;
            $query = DB::table($table)->where('tenant_id', $tenant->id);
            $rows = $this->hasId($table) ? $query->lazyById(2000) : $query->orderBy(DB::raw('1'))->lazy(2000);
            foreach ($rows as $row) {
                $data = array_diff_key((array) $row, array_flip($skip));
                fwrite($h, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
                $n++;
            }
            fclose($h);
            $zip->addFile($file, "data/{$table}.jsonl");
            $counts[$table] = $n;
        }

        $fileCount = 0;
        $exports = DB::table('workspace_exports')->whereNotNull('file_id')->pluck('file_id')->all();
        foreach (StoredFile::query()->whereNotIn('id', array_filter([...$exports, $excludeFileId]))->orderBy('created_at')->lazy(500) as $f) {
            $disk = Storage::disk($f->disk);
            if (! $disk->exists($f->path)) {
                continue;
            }
            $local = tempnam(sys_get_temp_dir(), 'opexos-f-');
            $tmp[] = $local;
            file_put_contents($local, $disk->readStream($f->path));
            $zip->addFile($local, "files/{$f->category}/{$f->id}-".basename($f->original_name));
            $fileCount++;
        }

        $zip->addFromString('workspace.json', json_encode([
            'id' => $tenant->id, 'slug' => $tenant->slug, 'name' => $tenant->name, 'locale' => $tenant->locale, 'timezone' => $tenant->timezone,
            'currency' => $tenant->currency, 'unit_system' => $tenant->unit_system, 'branding' => $tenant->branding,
            'settings' => array_diff_key($tenant->settings ?? [], array_flip(['entitlements'])), 'created_at' => $tenant->created_at?->toIso8601String(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('manifest.json', json_encode([
            'format' => 'opexos-workspace-export', 'format_version' => self::FORMAT_VERSION,
            'generated_at' => now()->toIso8601String(), 'workspace' => $tenant->slug,
            'schema_migration' => DB::table('migrations')->orderByDesc('id')->value('migration'),
            'tables' => $counts, 'files' => $fileCount,
            'excluded' => ['tables' => self::SKIP_TABLES, 'columns' => self::SKIP_COLUMNS, 'reason' => 'credentials and sessions are never exported'],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('README.txt', self::README);
        $zip->close();
        array_map('unlink', $tmp);

        return ['path' => $path, 'row_counts' => $counts, 'file_count' => $fileCount];
    }

    /** @return list<string> */
    private function tables(): array
    {
        return collect(DB::select("select c.table_name from information_schema.columns c
            join information_schema.tables t on t.table_name = c.table_name and t.table_schema = c.table_schema and t.table_type = 'BASE TABLE'
            where c.table_schema = 'public' and c.column_name = 'tenant_id' order by c.table_name"))
            ->pluck('table_name')->reject(fn ($t) => in_array($t, self::SKIP_TABLES, true))->values()->all();
    }

    private function hasId(string $table): bool
    {
        return (bool) DB::selectOne("select 1 as x from information_schema.columns where table_schema = 'public' and table_name = ? and column_name = 'id'", [$table]);
    }

    private const README = <<<'TXT'
        OpExOS workspace export
        =======================

        workspace.json   the workspace's name, locale, branding and settings
        manifest.json    when it was made, the database schema version, row counts per table
        data/*.jsonl     one file per table, one JSON object per line, every column as stored
                         (ids are UUIDs; times are UTC; *_id columns refer to rows in other files)
        files/           attachments, imports and generated reports, named <file id>-<original name>

        Not included: passwords, sign-in tokens and password reset links.

        Raw observations are complete, including superseded and voided rows: the "status" and
        "supersedes_id" columns show how each correction was made. To reproduce the analysis,
        use rows with status = submitted and data_quality <> excluded.
        TXT;
}
