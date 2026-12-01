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
        Schema::create('equipment', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('org_unit_id')->nullable()->constrained('org_units')->nullOnDelete();
            $table->string('code', 40);
            $table->string('name', 160);
            $table->foreignUuid('type_value_id')->nullable()->constrained('classification_values')->nullOnDelete();
            $table->string('manufacturer', 120)->nullable();
            $table->string('model', 120)->nullable();
            $table->string('serial_number', 120)->nullable();
            $table->boolean('active')->default(true);
            $table->jsonb('custom_fields')->default('{}');
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'organization_id', 'org_unit_id']);
        });
        DB::statement('CREATE UNIQUE INDEX equipment_org_code_unique ON equipment (organization_id, lower(code)) WHERE deleted_at IS NULL');

        Schema::create('teams', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('org_unit_id')->nullable()->constrained('org_units')->nullOnDelete();
            $table->string('code', 40);
            $table->string('name', 160);
            $table->foreignUuid('lead_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'organization_id']);
        });
        DB::statement('CREATE UNIQUE INDEX teams_org_code_unique ON teams (organization_id, lower(code)) WHERE deleted_at IS NULL');

        Schema::create('shifts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->time('start_time');
            $table->time('end_time');
            $table->string('time_zone', 64);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'organization_id']);
        });
        DB::statement('CREATE UNIQUE INDEX shifts_org_code_unique ON shifts (organization_id, lower(code)) WHERE deleted_at IS NULL');
        DB::statement('ALTER TABLE shifts ADD CONSTRAINT shifts_not_zero_length CHECK (start_time <> end_time)');

        Schema::create('operators', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->string('code', 40);
            $table->string('display_name', 160)->nullable();
            $table->foreignUuid('skill_level_value_id')->nullable()->constrained('classification_values')->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->jsonb('custom_fields')->default('{}');
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'organization_id', 'team_id']);
        });
        DB::statement('CREATE UNIQUE INDEX operators_org_code_unique ON operators (organization_id, lower(code)) WHERE deleted_at IS NULL');

        Schema::create('batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('org_unit_id')->nullable()->constrained('org_units')->nullOnDelete();
            $table->string('batch_no', 60);
            $table->string('product', 160)->nullable();
            $table->string('campaign', 120)->nullable();
            $table->string('stage', 120)->nullable();
            $table->timestampTz('planned_start')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->string('status', 20)->default('planned');
            $table->jsonb('custom_fields')->default('{}');
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'organization_id', 'status']);
        });
        DB::statement("ALTER TABLE batches ADD CONSTRAINT batches_status_check CHECK (status IN ('planned','in_progress','completed','cancelled'))");
        DB::statement('ALTER TABLE batches ADD CONSTRAINT batches_time_order CHECK (ended_at IS NULL OR started_at IS NULL OR ended_at >= started_at)');
        DB::statement('CREATE UNIQUE INDEX batches_org_no_unique ON batches (organization_id, lower(batch_no)) WHERE deleted_at IS NULL');

        Schema::create('data_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('entity', 20);
            $table->foreignUuid('file_id')->constrained('files')->restrictOnDelete();
            $table->string('status', 20)->default('queued');
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_valid')->default(0);
            $table->unsignedInteger('rows_created')->default(0);
            $table->unsignedInteger('rows_updated')->default(0);
            $table->jsonb('errors')->default('[]');
            $table->jsonb('preview')->default('[]');
            $table->string('failure', 500)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('committed_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'created_at']);
        });
        DB::statement("ALTER TABLE data_imports ADD CONSTRAINT data_imports_entity_check CHECK (entity IN ('equipment','operators','batches'))");
        DB::statement("ALTER TABLE data_imports ADD CONSTRAINT data_imports_status_check CHECK (status IN ('queued','validating','validated','committing','completed','failed'))");

        foreach (['equipment', 'teams', 'shifts', 'operators', 'batches', 'data_imports'] as $t) {
            Rls::enable($t);
        }
    }

    public function down(): void
    {
        foreach (['data_imports', 'batches', 'operators', 'shifts', 'teams', 'equipment'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
