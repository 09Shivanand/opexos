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
        Schema::create('process_level_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 80);
            $table->string('plural_name', 80);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('allows_root')->default(false);
            $table->jsonb('allowed_parent_codes')->default('[]');
            // Observations may attach to nodes of capturable levels (activity, task, step ...).
            $table->boolean('capturable')->default(false);
            $table->string('template_key', 40)->nullable();
            $table->boolean('is_customised')->default(false);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
        });
        DB::statement("ALTER TABLE process_level_types ADD CONSTRAINT process_level_types_code_format CHECK (code ~ '^[a-z][a-z0-9_]{0,39}$')");

        Schema::create('process_nodes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            // null = workspace process library (not yet tied to a customer)
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->uuid('parent_id')->nullable();
            $table->foreignUuid('level_type_id')->constrained('process_level_types')->restrictOnDelete();
            $table->foreignUuid('org_unit_id')->nullable()->constrained('org_units')->nullOnDelete();
            $table->string('code', 60);
            $table->string('name', 200);
            $table->string('description', 2000)->nullable();
            $table->foreignUuid('default_value_class_value_id')->nullable()->constrained('classification_values')->nullOnDelete();
            $table->foreignUuid('default_observation_type_value_id')->nullable()->constrained('classification_values')->nullOnDelete();
            $table->bigInteger('standard_time_ms')->nullable();
            $table->string('status', 20)->default('active');
            $table->text('path');
            $table->unsignedSmallInteger('depth');
            $table->unsignedInteger('sort_order')->default(0);
            $table->jsonb('custom_fields')->default('{}');
            $table->string('template_node_key', 120)->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'organization_id', 'parent_id']);
            $table->index('level_type_id');
        });
        Schema::table('process_nodes', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('process_nodes')->restrictOnDelete();
            $table->index('parent_id');
        });
        DB::statement("ALTER TABLE process_nodes ADD CONSTRAINT process_nodes_status_check CHECK (status IN ('active','inactive'))");
        DB::statement('ALTER TABLE process_nodes ADD CONSTRAINT process_nodes_std_time_positive CHECK (standard_time_ms IS NULL OR standard_time_ms > 0)');
        DB::statement("CREATE UNIQUE INDEX process_nodes_code_unique ON process_nodes (tenant_id, COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid), lower(code)) WHERE deleted_at IS NULL");
        DB::statement('CREATE INDEX process_nodes_path_idx ON process_nodes (tenant_id, path text_pattern_ops)');

        Schema::create('standard_time_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('process_node_id')->constrained('process_nodes')->cascadeOnDelete();
            $table->bigInteger('standard_time_ms');
            $table->uuid('study_id')->nullable(); // FK added with studies
            $table->string('method', 40);
            $table->jsonb('inputs');
            $table->string('note', 1000)->nullable();
            $table->foreignUuid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at')->useCurrent();

            $table->index(['tenant_id', 'process_node_id', 'published_at']);
        });

        foreach (['process_level_types', 'process_nodes', 'standard_time_versions'] as $t) {
            Rls::enable($t);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('standard_time_versions');
        Schema::dropIfExists('process_nodes');
        Schema::dropIfExists('process_level_types');
    }
};
