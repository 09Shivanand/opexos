<?php

use App\Support\Database\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KPI applicability (methodology, industry, data source); finding confidence and root-cause
 * status; recommendation risk; the full action lifecycle with priority and comments; and
 * opportunities — estimated value kept apart from target, realised and validated benefits.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kpi_definitions', function (Blueprint $t) {
            $t->jsonb('methodologies')->default('[]');
            $t->jsonb('industries')->default('[]');
            $t->string('data_source', 30)->default('observations');
        });
        DB::statement("ALTER TABLE kpi_definitions ADD CONSTRAINT kpi_definitions_source_check CHECK (data_source IN ('observations','sampling','process_map','improvement','manual'))");

        Schema::table('findings', function (Blueprint $t) {
            $t->string('confidence', 10)->nullable();
            $t->string('root_cause_status', 20)->default('not_started');
        });
        DB::statement("ALTER TABLE findings ADD CONSTRAINT findings_confidence_check CHECK (confidence IS NULL OR confidence IN ('low','medium','high'))");
        DB::statement("ALTER TABLE findings ADD CONSTRAINT findings_root_cause_check CHECK (root_cause_status IN ('not_started','hypothesis','investigating','confirmed'))");

        Schema::table('recommendations', function (Blueprint $t) {
            $t->string('risk', 10)->nullable();
            $t->foreignUuid('category_value_id')->nullable()->constrained('classification_values')->nullOnDelete();
        });
        DB::statement("ALTER TABLE recommendations ADD CONSTRAINT recommendations_risk_check CHECK (risk IS NULL OR risk IN ('low','medium','high'))");

        DB::statement('ALTER TABLE actions DROP CONSTRAINT actions_status_check');
        DB::statement("UPDATE actions SET status = 'completed' WHERE status = 'done'");
        DB::statement("UPDATE actions SET status = 'validated' WHERE status = 'verified'");
        DB::statement("ALTER TABLE actions ADD CONSTRAINT actions_status_check CHECK (status IN ('open','assigned','in_progress','blocked','completed','validated','closed','cancelled'))");
        Schema::table('actions', function (Blueprint $t) {
            $t->unsignedSmallInteger('priority')->default(3);
            $t->string('blocked_reason', 1000)->nullable();
            $t->timestampTz('closed_at')->nullable();
        });
        DB::statement('ALTER TABLE actions ADD CONSTRAINT actions_priority_check CHECK (priority BETWEEN 1 AND 4)');

        Schema::create('action_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('action_id')->constrained('actions')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->foreignUuid('file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('kind', 20)->default('comment');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['tenant_id', 'action_id', 'created_at']);
        });
        DB::statement("ALTER TABLE action_comments ADD CONSTRAINT action_comments_kind_check CHECK (kind IN ('comment','evidence','status'))");

        Schema::create('opportunities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('finding_id')->constrained('findings')->cascadeOnDelete();
            $table->foreignUuid('recommendation_id')->nullable()->constrained('recommendations')->nullOnDelete();
            $table->string('title', 255);
            $table->string('method', 20);
            $table->jsonb('inputs');
            $table->decimal('estimated_value', 18, 2)->nullable();
            $table->string('value_unit', 30)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('basis', 1000);
            $table->string('status', 20)->default('estimated');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'finding_id']);
            $table->index(['tenant_id', 'organization_id']);
        });
        DB::statement("ALTER TABLE opportunities ADD CONSTRAINT opportunities_method_check CHECK (method IN ('labour','capacity','time','custom'))");
        DB::statement("ALTER TABLE opportunities ADD CONSTRAINT opportunities_status_check CHECK (status IN ('estimated','targeted','withdrawn'))");

        DB::statement('ALTER TABLE ai_interactions DROP CONSTRAINT ai_interactions_status_check');
        DB::statement("ALTER TABLE ai_interactions ADD CONSTRAINT ai_interactions_status_check CHECK (status IN ('queued','succeeded','rejected_schema','rejected_grounding','rejected_policy','failed'))");

        foreach (['action_comments', 'opportunities'] as $t) {
            Rls::enable($t);
        }
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION action_comments_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'action history is append-only' USING ERRCODE = '42501';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER action_comments_immutable BEFORE UPDATE OR DELETE ON action_comments
                FOR EACH ROW WHEN (pg_trigger_depth() = 0) EXECUTE FUNCTION action_comments_append_only();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities');
        Schema::dropIfExists('action_comments');
        DB::unprepared('DROP FUNCTION IF EXISTS action_comments_append_only()');
        Schema::table('actions', fn (Blueprint $t) => $t->dropColumn(['priority', 'blocked_reason', 'closed_at']));
        DB::statement('ALTER TABLE actions DROP CONSTRAINT actions_status_check');
        DB::statement("ALTER TABLE actions ADD CONSTRAINT actions_status_check CHECK (status IN ('open','in_progress','done','verified','cancelled'))");
        Schema::table('recommendations', function (Blueprint $t) {
            $t->dropConstrainedForeignId('category_value_id');
            $t->dropColumn('risk');
        });
        Schema::table('findings', fn (Blueprint $t) => $t->dropColumn(['confidence', 'root_cause_status']));
        Schema::table('kpi_definitions', fn (Blueprint $t) => $t->dropColumn(['methodologies', 'industries', 'data_source']));
    }
};
