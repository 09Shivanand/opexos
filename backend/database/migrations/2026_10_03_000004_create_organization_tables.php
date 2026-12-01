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
        Schema::create('organizations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 160);
            // Free industry code for now; becomes a template reference in Phase 5.
            $table->string('industry_code', 40)->nullable();
            $table->string('description', 1000)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'status', 'name']);
        });
        DB::statement("ALTER TABLE organizations ADD CONSTRAINT organizations_status_check CHECK (status IN ('active','archived'))");
        DB::statement('CREATE UNIQUE INDEX organizations_tenant_code_unique ON organizations (tenant_id, lower(code)) WHERE deleted_at IS NULL');

        Schema::table('user_roles', function (Blueprint $table) {
            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->index('organization_id');
        });

        Schema::create('org_level_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 80);
            $table->string('plural_name', 80);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('allows_root')->default(false);
            // Codes of level types this level may be placed under (configuration list).
            $table->jsonb('allowed_parent_codes')->default('[]');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
        });
        DB::statement("ALTER TABLE org_level_types ADD CONSTRAINT org_level_types_code_format CHECK (code ~ '^[a-z][a-z0-9_]{0,39}$')");
        DB::statement("ALTER TABLE org_level_types ADD CONSTRAINT org_level_types_parents_array CHECK (jsonb_typeof(allowed_parent_codes) = 'array')");

        Schema::create('org_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->uuid('parent_id')->nullable();
            $table->foreignUuid('level_type_id')->constrained('org_level_types')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 160);
            $table->string('description', 1000)->nullable();
            $table->string('status', 20)->default('active');
            // Materialised path of ancestor ids incl. self: "/<root>/<child>/<self>/"
            $table->text('path');
            $table->unsignedSmallInteger('depth');
            $table->unsignedInteger('sort_order')->default(0);
            $table->jsonb('custom_fields')->default('{}');
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'organization_id', 'parent_id']);
            $table->index('level_type_id');
        });
        Schema::table('org_units', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('org_units')->restrictOnDelete();
            $table->index('parent_id');
        });
        DB::statement("ALTER TABLE org_units ADD CONSTRAINT org_units_status_check CHECK (status IN ('active','inactive'))");
        DB::statement("ALTER TABLE org_units ADD CONSTRAINT org_units_custom_fields_object CHECK (jsonb_typeof(custom_fields) = 'object')");
        DB::statement('CREATE UNIQUE INDEX org_units_org_code_unique ON org_units (organization_id, lower(code)) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX org_units_path_idx ON org_units (tenant_id, path text_pattern_ops)');

        Rls::enable('organizations');
        Rls::enable('org_level_types');
        Rls::enable('org_units');
    }

    public function down(): void
    {
        Schema::dropIfExists('org_units');
        Schema::dropIfExists('org_level_types');
        Schema::table('user_roles', fn (Blueprint $table) => $table->dropForeign(['organization_id']));
        Schema::dropIfExists('organizations');
    }
};
