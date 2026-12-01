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
        Schema::create('projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 200);
            $table->text('objective')->nullable();
            $table->text('scope')->nullable();
            $table->foreignUuid('primary_org_unit_id')->nullable()->constrained('org_units')->nullOnDelete();
            $table->foreignUuid('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('draft');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->decimal('budget_amount', 18, 2)->nullable();
            $table->char('budget_currency', 3)->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'organization_id', 'status']);
            $table->index(['tenant_id', 'manager_id']);
        });
        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_status_check CHECK (status IN ('draft','active','on_hold','completed','cancelled'))");
        DB::statement('ALTER TABLE projects ADD CONSTRAINT projects_dates_check CHECK (ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on)');
        DB::statement('CREATE UNIQUE INDEX projects_org_code_unique ON projects (organization_id, lower(code)) WHERE deleted_at IS NULL');

        Schema::create('project_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 30);
            $table->timestampsTz();

            $table->unique(['project_id', 'user_id']);
            $table->index(['tenant_id', 'user_id']);
        });
        DB::statement("ALTER TABLE project_members ADD CONSTRAINT project_members_role_check CHECK (role IN ('manager','consultant','observer','sme','customer_contact'))");

        Schema::create('project_milestones', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('name', 200);
            $table->date('due_on');
            $table->timestampTz('completed_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampsTz();

            $table->index(['tenant_id', 'project_id', 'due_on']);
        });

        Schema::create('studies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('project_id')->constrained('projects')->restrictOnDelete();
            // Denormalised from the project for scoping and indexing (kept in sync by the model).
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 200);
            $table->string('method', 20);
            $table->foreignUuid('study_type_value_id')->nullable()->constrained('classification_values')->nullOnDelete();
            $table->foreignUuid('org_unit_id')->constrained('org_units')->restrictOnDelete();
            $table->foreignUuid('process_node_id')->nullable()->constrained('process_nodes')->restrictOnDelete();
            $table->text('objective')->nullable();
            $table->text('scope')->nullable();
            $table->text('methodology')->nullable();
            $table->unsignedInteger('planned_observation_count')->default(0);
            $table->string('status', 20)->default('planned');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->jsonb('settings')->default('{}');
            $table->jsonb('custom_fields')->default('{}');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'project_id', 'status']);
            $table->index(['tenant_id', 'organization_id', 'status']);
        });
        DB::statement("ALTER TABLE studies ADD CONSTRAINT studies_method_check CHECK (method IN ('time','motion','time_motion','work_sampling'))");
        DB::statement("ALTER TABLE studies ADD CONSTRAINT studies_status_check CHECK (status IN ('planned','in_progress','review','completed','cancelled'))");
        DB::statement('ALTER TABLE studies ADD CONSTRAINT studies_dates_check CHECK (ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on)');
        DB::statement('CREATE UNIQUE INDEX studies_project_code_unique ON studies (project_id, lower(code)) WHERE deleted_at IS NULL');

        Schema::create('study_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('study_id')->constrained('studies')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 20);
            $table->timestampsTz();

            $table->unique(['study_id', 'user_id']);
            $table->index(['tenant_id', 'user_id']);
        });
        DB::statement("ALTER TABLE study_members ADD CONSTRAINT study_members_role_check CHECK (role IN ('lead','observer','reviewer'))");

        Schema::create('study_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('study_id')->constrained('studies')->cascadeOnDelete();
            $table->foreignUuid('batch_id')->constrained('batches')->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['study_id', 'batch_id']);
            $table->index('batch_id');
        });

        // Elements observers discover in the field that are not (yet) in the shared process map.
        Schema::create('study_elements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('study_id')->constrained('studies')->cascadeOnDelete();
            $table->string('name', 200);
            $table->foreignUuid('process_node_id')->nullable()->constrained('process_nodes')->nullOnDelete();
            $table->foreignUuid('promoted_node_id')->nullable()->constrained('process_nodes')->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'study_id']);
        });

        Schema::table('standard_time_versions', fn (Blueprint $table) => $table->foreign('study_id')->references('id')->on('studies')->nullOnDelete());

        foreach (['projects', 'project_members', 'project_milestones', 'studies', 'study_members', 'study_batches', 'study_elements'] as $t) {
            Rls::enable($t);
        }
    }

    public function down(): void
    {
        Schema::table('standard_time_versions', fn (Blueprint $table) => $table->dropForeign(['study_id']));
        foreach (['study_elements', 'study_batches', 'study_members', 'studies', 'project_milestones', 'project_members', 'projects'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
