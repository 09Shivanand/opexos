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
        // ---- Global, platform-owned template catalogue -------------------------------------
        Schema::create('industry_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->string('description', 1000)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
        });

        Schema::create('template_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('template_id')->constrained('industry_templates')->restrictOnDelete();
            $table->string('version', 20);
            $table->jsonb('definition');
            $table->char('checksum', 64);
            $table->string('status', 20)->default('draft');
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();

            $table->unique(['template_id', 'version']);
        });
        DB::statement("ALTER TABLE template_versions ADD CONSTRAINT template_versions_status_check CHECK (status IN ('draft','published','retired'))");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION template_versions_immutable() RETURNS trigger AS $$
            BEGIN
                IF OLD.status <> 'draft' AND (NEW.definition IS DISTINCT FROM OLD.definition OR NEW.version IS DISTINCT FROM OLD.version) THEN
                    RAISE EXCEPTION 'published template versions are immutable' USING ERRCODE = '42501';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER template_versions_no_edit BEFORE UPDATE ON template_versions
                FOR EACH ROW EXECUTE FUNCTION template_versions_immutable();
        SQL);

        // ---- Tenant configuration ----------------------------------------------------------
        Schema::create('tenant_template_applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('template_version_id')->constrained('template_versions')->restrictOnDelete();
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->foreignUuid('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('summary')->default('{}');
            $table->timestampTz('applied_at')->useCurrent();

            $table->index(['tenant_id', 'applied_at']);
        });

        Schema::create('classification_schemes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 60);
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->string('applies_to', 30);
            $table->boolean('is_multi')->default(false);
            $table->boolean('is_system')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->string('template_key', 40)->nullable();
            $table->foreignUuid('template_version_id')->nullable()->constrained('template_versions')->nullOnDelete();
            $table->boolean('is_customised')->default(false);
            $table->timestampsTz();

            $table->index(['tenant_id', 'applies_to']);
        });
        DB::statement("ALTER TABLE classification_schemes ADD CONSTRAINT classification_schemes_applies_check CHECK (applies_to IN ('observation','finding','equipment','operator','study','recommendation'))");
        DB::statement("CREATE UNIQUE INDEX classification_schemes_code_unique ON classification_schemes (tenant_id, COALESCE(template_key, ''), code)");

        Schema::create('classification_values', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('scheme_id')->constrained('classification_schemes')->cascadeOnDelete();
            $table->string('code', 60);
            $table->string('label', 120);
            $table->string('description', 500)->nullable();
            $table->string('semantic', 40)->nullable();
            $table->string('color', 20)->nullable();
            $table->string('icon', 40)->nullable();
            $table->jsonb('meta')->default('{}');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->string('template_key', 40)->nullable();
            $table->boolean('is_customised')->default(false);
            $table->timestampsTz();

            $table->unique(['scheme_id', 'code']);
            $table->index(['tenant_id', 'semantic']);
        });
        DB::statement("ALTER TABLE classification_values ADD CONSTRAINT classification_values_semantic_check CHECK (semantic IS NULL OR semantic IN ('value_added','business_value_added','non_value_added','work','waiting','walking','searching','transport','handling','inspection','setup','cleaning','delay','idle','rework','documentation','communication','other','low','medium','high','critical'))");

        Schema::create('terminology', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('key', 60);
            $table->string('locale', 10)->default('en');
            $table->string('singular', 80);
            $table->string('plural', 80);
            $table->string('template_key', 40)->nullable();
            $table->boolean('is_customised')->default(false);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'key', 'locale']);
        });

        Schema::create('custom_field_definitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('entity', 30);
            $table->string('key', 60);
            $table->string('label', 120);
            $table->string('help', 255)->nullable();
            $table->string('type', 20);
            $table->jsonb('options')->default('[]');
            $table->string('unit', 30)->nullable();
            $table->boolean('required')->default(false);
            $table->decimal('min', 18, 6)->nullable();
            $table->decimal('max', 18, 6)->nullable();
            $table->string('regex', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->string('template_key', 40)->nullable();
            $table->boolean('is_customised')->default(false);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'entity', 'key']);
        });
        DB::statement("ALTER TABLE custom_field_definitions ADD CONSTRAINT custom_field_entity_check CHECK (entity IN ('org_unit','equipment','batch','study','observation','operator'))");
        DB::statement("ALTER TABLE custom_field_definitions ADD CONSTRAINT custom_field_type_check CHECK (type IN ('text','long_text','number','decimal','integer','boolean','date','datetime','select','multi_select','unit_value'))");
        DB::statement("ALTER TABLE custom_field_definitions ADD CONSTRAINT custom_field_key_format CHECK (key ~ '^[a-z][a-z0-9_]{0,59}$')");

        Schema::table('org_level_types', function (Blueprint $table) {
            $table->string('template_key', 40)->nullable();
            $table->boolean('is_customised')->default(false);
        });

        foreach (['tenant_template_applications', 'classification_schemes', 'classification_values', 'terminology', 'custom_field_definitions'] as $t) {
            Rls::enable($t);
        }
    }

    public function down(): void
    {
        Schema::table('org_level_types', fn (Blueprint $table) => $table->dropColumn(['template_key', 'is_customised']));
        foreach (['custom_field_definitions', 'terminology', 'classification_values', 'classification_schemes', 'tenant_template_applications'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::unprepared('DROP TRIGGER IF EXISTS template_versions_no_edit ON template_versions; DROP FUNCTION IF EXISTS template_versions_immutable();');
        Schema::dropIfExists('template_versions');
        Schema::dropIfExists('industry_templates');
    }
};
