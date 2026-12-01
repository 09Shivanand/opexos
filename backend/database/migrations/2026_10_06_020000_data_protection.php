<?php

use App\Support\Database\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data protection (hardening §12.3): retention, workspace export and workspace deletion.
 *
 * History that is append-only (audit log, AI interactions, raw observations and their
 * evidence, action comments) can be removed in exactly two ways, both SECURITY DEFINER
 * functions owned by the schema owner:
 *
 *   opexos_purge_history(table, before)  retention; floors enforced here, in SQL:
 *                                         audit log ≥ 365 days, AI interactions ≥ 180 days
 *   opexos_purge_tenant(deletion_id)     hard deletion of a whole workspace, only for a
 *                                         recorded request whose waiting period (≥ 7 days,
 *                                         set by the database clock) has passed
 *
 * The append-only triggers let a statement through only while such a function runs: the
 * transaction-local flag `opexos.purge` must be on AND the current user must be the table
 * owner. The runtime role is not the owner, so setting the flag itself achieves nothing.
 */
return new class extends Migration
{
    private const GUARDED = [
        'audit_logs_append_only', 'ai_interactions_protect', 'observations_protect_raw',
        'observation_classifications_protect', 'observation_attachments_append_only', 'action_comments_append_only',
    ];

    private const GUARD = "IF opexos_purging(TG_RELID) AND TG_OP <> 'TRUNCATE' THEN IF TG_OP = 'DELETE' THEN RETURN OLD; END IF; RETURN NEW; END IF; -- opexos:purge-guard";

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION opexos_purging(rel oid) RETURNS boolean
            LANGUAGE sql STABLE AS $$
                SELECT coalesce(current_setting('opexos.purge', true), '') = 'on'
                   AND current_user = (SELECT pg_get_userbyid(relowner) FROM pg_class WHERE oid = rel)
            $$;
        SQL);

        foreach (self::GUARDED as $fn) {
            $def = DB::selectOne('select pg_get_functiondef(p.oid) as d from pg_proc p join pg_namespace n on n.oid = p.pronamespace where n.nspname = ? and p.proname = ?', ['public', $fn])->d ?? null;
            if (! $def) {
                throw new RuntimeException("Trigger function {$fn} not found");
            }
            if (str_contains($def, 'opexos:purge-guard')) {
                continue;
            }
            $guarded = preg_replace('/\bBEGIN\b/i', 'BEGIN '.self::GUARD, $def, 1, $n);
            if ($n !== 1) {
                throw new RuntimeException("Could not add the purge guard to {$fn}");
            }
            DB::unprepared($guarded);
        }

        DB::statement('ALTER TABLE tenants DROP CONSTRAINT IF EXISTS tenants_status_check');
        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_status_check CHECK (status IN ('active', 'suspended', 'pending_deletion'))");

        // Report files past their retention are removed; the run stays, marked expired.
        DB::statement('ALTER TABLE report_runs DROP CONSTRAINT IF EXISTS report_runs_status_check');
        DB::statement("ALTER TABLE report_runs ADD CONSTRAINT report_runs_status_check CHECK (status IN ('queued', 'running', 'done', 'failed', 'expired'))");

        // One row per deletion request: who, when, why, when it may be purged, what was removed.
        Schema::create('tenant_deletions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            // Platform record, not tenant data: it outlives the workspace (no foreign key, no RLS).
            $t->uuid('workspace_id')->index();
            $t->string('slug', 63);
            $t->string('name', 160);
            $t->uuid('requested_by')->nullable();
            $t->string('reason', 500)->nullable();
            $t->timestampTz('requested_at');
            $t->timestampTz('purge_after');
            $t->timestampTz('cancelled_at')->nullable();
            $t->uuid('cancelled_by')->nullable();
            $t->timestampTz('purged_at')->nullable();
            $t->jsonb('row_counts')->nullable();
            $t->integer('files_removed')->nullable();
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION tenant_deletions_guard() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    -- The database clock decides, not the caller.
                    NEW.requested_at := now();
                    NEW.purge_after := greatest(coalesce(NEW.purge_after, now()), now() + interval '7 days');
                    NEW.cancelled_at := NULL; NEW.cancelled_by := NULL; NEW.purged_at := NULL; NEW.row_counts := NULL; NEW.files_removed := NULL;
                    RETURN NEW;
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'workspace deletion records are permanent' USING ERRCODE = '42501';
                END IF;
                IF (NEW.id, NEW.workspace_id, NEW.slug, NEW.name, NEW.requested_by, NEW.reason, NEW.requested_at, NEW.purge_after)
                   IS DISTINCT FROM (OLD.id, OLD.workspace_id, OLD.slug, OLD.name, OLD.requested_by, OLD.reason, OLD.requested_at, OLD.purge_after) THEN
                    RAISE EXCEPTION 'a deletion request cannot be edited' USING ERRCODE = '42501';
                END IF;
                IF OLD.purged_at IS NOT NULL AND (NEW.purged_at, NEW.row_counts, NEW.cancelled_at) IS DISTINCT FROM (OLD.purged_at, OLD.row_counts, OLD.cancelled_at) THEN
                    RAISE EXCEPTION 'this workspace was already purged' USING ERRCODE = '42501';
                END IF;
                IF (NEW.purged_at, NEW.row_counts) IS DISTINCT FROM (OLD.purged_at, OLD.row_counts) AND NOT opexos_purging(TG_RELID) THEN
                    RAISE EXCEPTION 'only the purge may record a purge' USING ERRCODE = '42501';
                END IF;
                IF OLD.cancelled_at IS NOT NULL AND NEW.cancelled_at IS DISTINCT FROM OLD.cancelled_at THEN
                    RAISE EXCEPTION 'a cancelled request stays cancelled; request again' USING ERRCODE = '42501';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER tenant_deletions_guard BEFORE INSERT OR UPDATE OR DELETE ON tenant_deletions FOR EACH ROW EXECUTE FUNCTION tenant_deletions_guard();
            CREATE TRIGGER tenant_deletions_no_truncate BEFORE TRUNCATE ON tenant_deletions FOR EACH STATEMENT EXECUTE FUNCTION audit_logs_append_only();
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION opexos_purge_history(p_table text, p_before timestamptz) RETURNS integer
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
            DECLARE
                v_tenant uuid := nullif(current_setting('app.tenant_id', true), '')::uuid;
                v_floor interval;
                v_count integer;
            BEGIN
                v_floor := CASE p_table WHEN 'audit_logs' THEN interval '365 days' WHEN 'ai_interactions' THEN interval '180 days' END;
                IF v_floor IS NULL THEN
                    RAISE EXCEPTION 'retention is not available for %', p_table USING ERRCODE = '42501';
                END IF;
                IF v_tenant IS NULL THEN
                    RAISE EXCEPTION 'retention runs inside one workspace' USING ERRCODE = '42501';
                END IF;
                PERFORM set_config('opexos.purge', 'on', true);
                EXECUTE format('DELETE FROM %I WHERE tenant_id = $1 AND created_at < $2', p_table)
                    USING v_tenant, least(p_before, now() - v_floor);
                GET DIAGNOSTICS v_count = ROW_COUNT;
                PERFORM set_config('opexos.purge', 'off', true);
                RETURN v_count;
            END $$;

            CREATE OR REPLACE FUNCTION opexos_purge_tenant(p_deletion uuid) RETURNS jsonb
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
            DECLARE
                d tenant_deletions%ROWTYPE;
                v_status text;
                v_table text;
                v_n bigint;
                v_counts jsonb := '{}'::jsonb;
                v_blocked int;
                v_progress boolean;
            BEGIN
                SELECT * INTO d FROM tenant_deletions WHERE id = p_deletion FOR UPDATE;
                IF NOT FOUND OR d.cancelled_at IS NOT NULL OR d.purged_at IS NOT NULL THEN
                    RAISE EXCEPTION 'no open deletion request %', p_deletion USING ERRCODE = '42501';
                END IF;
                IF d.purge_after > now() THEN
                    RAISE EXCEPTION 'the waiting period ends at %', d.purge_after USING ERRCODE = '42501';
                END IF;
                SELECT status INTO v_status FROM tenants WHERE id = d.workspace_id FOR UPDATE;
                IF v_status IS DISTINCT FROM 'pending_deletion' THEN
                    RAISE EXCEPTION 'workspace is not pending deletion' USING ERRCODE = '42501';
                END IF;

                PERFORM set_config('opexos.purge', 'on', true);
                PERFORM set_config('app.bypass_tenant', 'off', true);
                PERFORM set_config('app.tenant_id', d.workspace_id::text, true);

                -- Delete table by table; a table still referenced by another is retried on the next pass.
                LOOP
                    v_blocked := 0;
                    v_progress := false;
                    FOR v_table IN
                        SELECT c.table_name FROM information_schema.columns c
                        JOIN information_schema.tables t ON t.table_name = c.table_name AND t.table_schema = c.table_schema AND t.table_type = 'BASE TABLE'
                        WHERE c.table_schema = 'public' AND c.column_name = 'tenant_id'
                        ORDER BY c.table_name
                    LOOP
                        BEGIN
                            EXECUTE format('DELETE FROM %I WHERE tenant_id = $1', v_table) USING d.workspace_id;
                            GET DIAGNOSTICS v_n = ROW_COUNT;
                            IF v_n > 0 THEN
                                v_progress := true;
                                v_counts := jsonb_set(v_counts, ARRAY[v_table], to_jsonb(coalesce((v_counts ->> v_table)::bigint, 0) + v_n));
                            END IF;
                        EXCEPTION WHEN foreign_key_violation THEN
                            v_blocked := v_blocked + 1;
                        END;
                    END LOOP;
                    EXIT WHEN v_blocked = 0;
                    IF NOT v_progress THEN
                        RAISE EXCEPTION 'purge blocked by circular references in % tables', v_blocked;
                    END IF;
                END LOOP;

                DELETE FROM tenants WHERE id = d.workspace_id;
                UPDATE tenant_deletions SET purged_at = now(), row_counts = v_counts WHERE id = p_deletion;
                PERFORM set_config('opexos.purge', 'off', true);
                PERFORM set_config('app.tenant_id', '', true);
                RETURN v_counts;
            END $$;
        SQL);

        // Workspace exports: one ZIP per request, kept for a few days.
        Schema::create('workspace_exports', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 20)->default('queued');   // queued, running, done, failed, expired
            $t->foreignUuid('file_id')->nullable()->constrained('files')->nullOnDelete();
            $t->jsonb('row_counts')->nullable();
            $t->integer('file_count')->nullable();
            $t->string('error', 1000)->nullable();
            $t->timestampTz('started_at')->nullable();
            $t->timestampTz('finished_at')->nullable();
            $t->timestampTz('expires_at')->nullable();
            $t->timestampsTz();
            $t->index(['tenant_id', 'created_at']);
        });
        Rls::enable('workspace_exports');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        Schema::dropIfExists('workspace_exports');
        DB::statement('ALTER TABLE tenants DROP CONSTRAINT IF EXISTS tenants_status_check');
        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_status_check CHECK (status IN ('active', 'suspended'))");
        DB::statement('ALTER TABLE report_runs DROP CONSTRAINT IF EXISTS report_runs_status_check');
        DB::statement("ALTER TABLE report_runs ADD CONSTRAINT report_runs_status_check CHECK (status IN ('queued', 'running', 'done', 'failed'))");
        DB::unprepared('DROP FUNCTION IF EXISTS opexos_purge_tenant(uuid); DROP FUNCTION IF EXISTS opexos_purge_history(text, timestamptz);');
        Schema::dropIfExists('tenant_deletions');
        DB::unprepared('DROP FUNCTION IF EXISTS tenant_deletions_guard();');
        foreach (self::GUARDED as $fn) {
            $def = DB::selectOne('select pg_get_functiondef(p.oid) as d from pg_proc p join pg_namespace n on n.oid = p.pronamespace where n.nspname = ? and p.proname = ?', ['public', $fn])->d ?? null;
            if ($def && str_contains($def, 'opexos:purge-guard')) {
                DB::unprepared(str_replace(' '.self::GUARD, '', $def));
            }
        }
        DB::unprepared('DROP FUNCTION IF EXISTS opexos_purging(oid);');
    }
};
