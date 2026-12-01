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
        // ---- Analysis cache (derived, always recomputable) ---------------------------------
        Schema::create('metric_snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('study_id')->constrained('studies')->cascadeOnDelete();
            $table->string('scope_key', 200);
            $table->jsonb('metric');
            $table->char('input_hash', 64);
            $table->boolean('stale')->default(false);
            $table->timestampTz('computed_at');

            $table->unique(['study_id', 'scope_key']);
            $table->index(['tenant_id', 'study_id']);
        });

        Schema::create('study_patterns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('study_id')->constrained('studies')->cascadeOnDelete();
            $table->string('detector', 40);
            $table->string('fingerprint', 120);
            $table->string('title', 255);
            $table->text('statement');
            $table->jsonb('figures');
            $table->jsonb('evidence_refs');
            $table->decimal('score', 8, 4)->default(0);
            $table->text('explanation')->nullable();
            $table->jsonb('hypotheses')->default('[]');
            $table->uuid('ai_interaction_id')->nullable();
            $table->string('status', 20)->default('open');
            $table->uuid('finding_id')->nullable();
            $table->timestampTz('detected_at');
            $table->timestampsTz();

            $table->unique(['study_id', 'fingerprint']);
        });
        DB::statement("ALTER TABLE study_patterns ADD CONSTRAINT study_patterns_status_check CHECK (status IN ('open','dismissed','converted'))");

        // ---- KPIs ---------------------------------------------------------------------------
        Schema::create('kpi_definitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 60);
            $table->string('name', 160);
            $table->string('description', 1000)->nullable();
            $table->string('unit', 30)->nullable();
            $table->string('formula', 1000);
            $table->string('aggregation', 20)->default('study');
            $table->string('frequency', 20)->default('on_change');
            $table->string('direction', 20)->default('lower_is_better');
            $table->decimal('target', 18, 6)->nullable();
            $table->decimal('warning', 18, 6)->nullable();
            $table->decimal('critical', 18, 6)->nullable();
            $table->string('display_format', 30)->default('number:1');
            $table->jsonb('filters')->default('{}');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('template_key', 40)->nullable();
            $table->boolean('is_customised')->default(false);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
        });
        DB::statement("ALTER TABLE kpi_definitions ADD CONSTRAINT kpi_definitions_aggregation_check CHECK (aggregation IN ('study','project','org_unit'))");
        DB::statement("ALTER TABLE kpi_definitions ADD CONSTRAINT kpi_definitions_frequency_check CHECK (frequency IN ('on_change','daily','weekly'))");
        DB::statement("ALTER TABLE kpi_definitions ADD CONSTRAINT kpi_definitions_direction_check CHECK (direction IN ('lower_is_better','higher_is_better','target_band'))");

        Schema::create('kpi_values', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('kpi_definition_id')->constrained('kpi_definitions')->cascadeOnDelete();
            $table->string('scope_type', 20);
            $table->uuid('scope_id');
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->decimal('value', 18, 6)->nullable();
            $table->string('status', 20);
            $table->jsonb('inputs')->default('{}');
            $table->char('inputs_hash', 64);
            $table->timestampTz('computed_at');

            $table->index(['tenant_id', 'scope_type', 'scope_id']);
            $table->index(['kpi_definition_id', 'scope_id', 'computed_at']);
        });
        DB::statement("ALTER TABLE kpi_values ADD CONSTRAINT kpi_values_status_check CHECK (status IN ('ok','warning','critical','no_data'))");

        // ---- Improvement loop ---------------------------------------------------------------
        Schema::create('findings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignUuid('study_id')->constrained('studies')->restrictOnDelete();
            $table->string('title', 255);
            $table->text('description');
            $table->foreignUuid('category_value_id')->nullable()->constrained('classification_values')->nullOnDelete();
            $table->foreignUuid('severity_value_id')->nullable()->constrained('classification_values')->nullOnDelete();
            $table->text('root_cause')->nullable();
            $table->text('kpi_impact')->nullable();
            $table->foreignUuid('kpi_definition_id')->nullable()->constrained('kpi_definitions')->nullOnDelete();
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('draft');
            $table->string('origin', 10)->default('human');
            $table->uuid('ai_interaction_id')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 2000)->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'study_id', 'status']);
            $table->index(['tenant_id', 'organization_id', 'status']);
        });
        DB::statement("ALTER TABLE findings ADD CONSTRAINT findings_status_check CHECK (status IN ('draft','in_review','approved','rejected','closed'))");
        DB::statement("ALTER TABLE findings ADD CONSTRAINT findings_origin_check CHECK (origin IN ('human','ai'))");
        DB::statement("ALTER TABLE findings ADD COLUMN search tsvector GENERATED ALWAYS AS (to_tsvector('simple', coalesce(title,'') || ' ' || coalesce(description,'') || ' ' || coalesce(root_cause,''))) STORED");
        DB::statement('CREATE INDEX findings_search_idx ON findings USING GIN (search)');

        Schema::create('finding_evidence', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('finding_id')->constrained('findings')->cascadeOnDelete();
            $table->string('type', 20);
            $table->uuid('reference_id')->nullable();
            $table->string('metric_key', 200)->nullable();
            // Frozen copy of what the evidence showed when it was linked.
            $table->jsonb('snapshot');
            $table->string('note', 1000)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['tenant_id', 'finding_id']);
            $table->index(['tenant_id', 'type', 'reference_id']);
        });
        DB::statement("ALTER TABLE finding_evidence ADD CONSTRAINT finding_evidence_type_check CHECK (type IN ('observation','metric','attachment','kpi_value','pattern'))");

        Schema::create('recommendations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('finding_id')->constrained('findings')->restrictOnDelete();
            $table->string('title', 255);
            $table->text('rationale');
            $table->text('expected_impact')->nullable();
            $table->decimal('impact_value', 18, 2)->nullable();
            $table->string('impact_unit', 30)->nullable();
            $table->char('impact_currency', 3)->nullable();
            $table->char('effort', 1)->nullable();
            $table->unsignedSmallInteger('priority')->default(3);
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20);
            $table->string('origin', 10)->default('human');
            $table->uuid('ai_interaction_id')->nullable();
            $table->string('confidence', 10)->nullable();
            $table->jsonb('assumptions')->default('[]');
            $table->jsonb('evidence_refs')->default('[]');
            $table->string('review_note', 2000)->nullable();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'finding_id', 'status']);
        });
        DB::statement("ALTER TABLE recommendations ADD CONSTRAINT recommendations_status_check CHECK (status IN ('proposed','accepted','rejected','approved','implemented'))");
        DB::statement("ALTER TABLE recommendations ADD CONSTRAINT recommendations_effort_check CHECK (effort IS NULL OR effort IN ('S','M','L'))");
        DB::statement('ALTER TABLE recommendations ADD CONSTRAINT recommendations_priority_check CHECK (priority BETWEEN 1 AND 4)');
        DB::statement("ALTER TABLE recommendations ADD CONSTRAINT recommendations_origin_check CHECK (origin IN ('human','ai'))");

        Schema::create('actions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('recommendation_id')->constrained('recommendations')->restrictOnDelete();
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('owner_name', 160)->nullable();
            $table->date('due_on')->nullable();
            $table->string('status', 20)->default('open');
            $table->text('validation_note')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->foreignUuid('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('verified_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'organization_id', 'status', 'due_on']);
            $table->index(['tenant_id', 'owner_id', 'status']);
        });
        DB::statement("ALTER TABLE actions ADD CONSTRAINT actions_status_check CHECK (status IN ('open','in_progress','done','verified','cancelled'))");
        DB::statement('ALTER TABLE actions ADD CONSTRAINT actions_owner_check CHECK (owner_id IS NOT NULL OR owner_name IS NOT NULL)');

        Schema::create('benefits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('action_id')->constrained('actions')->cascadeOnDelete();
            $table->foreignUuid('kpi_definition_id')->nullable()->constrained('kpi_definitions')->nullOnDelete();
            $table->string('description', 500);
            $table->decimal('baseline', 18, 4)->nullable();
            $table->decimal('target', 18, 4)->nullable();
            $table->decimal('realised', 18, 4)->nullable();
            $table->string('unit', 30)->nullable();
            $table->char('currency', 3)->nullable();
            $table->decimal('annual_value', 18, 2)->nullable();
            $table->string('period', 60)->nullable();
            $table->text('evidence_note')->nullable();
            $table->foreignUuid('evidence_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->foreignUuid('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('verified_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'organization_id']);
        });

        Schema::table('study_patterns', fn (Blueprint $table) => $table->foreign('finding_id')->references('id')->on('findings')->nullOnDelete());

        foreach (['metric_snapshots', 'study_patterns', 'kpi_definitions', 'kpi_values', 'findings', 'finding_evidence', 'recommendations', 'actions', 'benefits'] as $t) {
            Rls::enable($t);
        }
    }

    public function down(): void
    {
        Schema::table('study_patterns', fn (Blueprint $table) => $table->dropForeign(['finding_id']));
        foreach (['benefits', 'actions', 'recommendations', 'finding_evidence', 'findings', 'kpi_values', 'kpi_definitions', 'study_patterns', 'metric_snapshots'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
