<?php

use App\Support\Database\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 60);
            $table->string('name', 160);
            $table->string('description', 500)->nullable();
            $table->string('scope', 20);
            $table->jsonb('sections');
            $table->boolean('active')->default(true);
            $table->string('template_key', 40)->nullable();
            $table->boolean('is_customised')->default(false);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
        });
        DB::statement("ALTER TABLE report_templates ADD CONSTRAINT report_templates_scope_check CHECK (scope IN ('study','project'))");

        Schema::create('report_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('report_template_id')->constrained('report_templates')->restrictOnDelete();
            $table->string('scope_type', 20);
            $table->uuid('scope_id');
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('format', 10);
            $table->string('status', 20)->default('queued');
            $table->foreignUuid('file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->jsonb('params')->default('{}');
            $table->jsonb('ai_sections')->default('[]');
            $table->char('data_snapshot_hash', 64)->nullable();
            $table->string('error', 1000)->nullable();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'scope_type', 'scope_id', 'created_at']);
        });
        DB::statement("ALTER TABLE report_runs ADD CONSTRAINT report_runs_format_check CHECK (format IN ('pdf','xlsx','csv'))");
        DB::statement("ALTER TABLE report_runs ADD CONSTRAINT report_runs_status_check CHECK (status IN ('queued','running','done','failed'))");

        // Human-approved narrative text per report section (may start as an AI draft).
        Schema::create('report_narratives', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('scope_type', 20);
            $table->uuid('scope_id');
            $table->string('section', 40);
            $table->text('content');
            $table->string('origin', 10)->default('human');
            $table->uuid('ai_interaction_id')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'scope_type', 'scope_id', 'section']);
        });
        DB::statement("ALTER TABLE report_narratives ADD CONSTRAINT report_narratives_status_check CHECK (status IN ('draft','approved'))");
        DB::statement("ALTER TABLE report_narratives ADD CONSTRAINT report_narratives_section_check CHECK (section IN ('executive_summary','methodology','findings_narrative','conclusion'))");

        Schema::create('ai_interactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('capability', 40);
            $table->string('subject_type', 40)->nullable();
            $table->uuid('subject_id')->nullable();
            $table->string('provider', 40);
            $table->string('model', 80);
            $table->string('prompt_version', 20);
            $table->jsonb('context_refs');
            $table->char('input_hash', 64);
            $table->jsonb('output')->nullable();
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->decimal('cost_estimate', 10, 4)->nullable();
            $table->string('status', 30);
            $table->string('failure', 1000)->nullable();
            $table->string('review_decision', 20)->nullable();
            $table->foreignUuid('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 2000)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'capability', 'subject_id']);
        });
        DB::statement("ALTER TABLE ai_interactions ADD CONSTRAINT ai_interactions_status_check CHECK (status IN ('queued','succeeded','rejected_schema','rejected_grounding','failed'))");
        DB::statement("ALTER TABLE ai_interactions ADD CONSTRAINT ai_interactions_review_check CHECK (review_decision IS NULL OR review_decision IN ('accepted','edited','rejected','partially_accepted'))");
        // Append-only except for the review decision and the job's own completion.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION ai_interactions_protect() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'ai_interactions is append-only' USING ERRCODE = '42501';
                END IF;
                IF OLD.status <> 'queued' AND (NEW.capability, NEW.provider, NEW.model, NEW.prompt_version, NEW.context_refs, NEW.input_hash, NEW.output, NEW.status, NEW.user_id)
                    IS DISTINCT FROM (OLD.capability, OLD.provider, OLD.model, OLD.prompt_version, OLD.context_refs, OLD.input_hash, OLD.output, OLD.status, OLD.user_id) THEN
                    RAISE EXCEPTION 'ai_interactions records are immutable (only review fields may change)' USING ERRCODE = '42501';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER ai_interactions_immutable BEFORE UPDATE OR DELETE ON ai_interactions
                FOR EACH ROW EXECUTE FUNCTION ai_interactions_protect();
        SQL);

        foreach (['observation_classifications', 'findings', 'recommendations', 'study_patterns', 'report_narratives'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->foreign('ai_interaction_id')->references('id')->on('ai_interactions')->nullOnDelete());
        }

        foreach (['report_templates', 'report_runs', 'report_narratives', 'ai_interactions'] as $t) {
            Rls::enable($t);
        }
    }

    public function down(): void
    {
        foreach (['observation_classifications', 'findings', 'recommendations', 'study_patterns', 'report_narratives'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->dropForeign(['ai_interaction_id']));
        }
        DB::unprepared('DROP TRIGGER IF EXISTS ai_interactions_immutable ON ai_interactions; DROP FUNCTION IF EXISTS ai_interactions_protect();');
        foreach (['ai_interactions', 'report_narratives', 'report_runs', 'report_templates'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
