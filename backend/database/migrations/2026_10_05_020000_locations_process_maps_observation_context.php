<?php

use App\Support\Database\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Locations (workstations, rooms, zones), process maps with swimlanes for the Process Study
 * methodology (reusable later for VSM and process mining), and the extra observation context
 * the Study Engine records: location, distance, material, process-map step and case.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('org_unit_id')->nullable()->constrained('org_units')->nullOnDelete();
            $table->uuid('parent_id')->nullable();
            $table->string('code', 40);
            $table->string('name', 160);
            $table->string('kind', 30)->default('workstation');
            $table->string('description', 500)->nullable();
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'organization_id']);
        });
        Schema::table('locations', fn (Blueprint $t) => $t->foreign('parent_id')->references('id')->on('locations')->nullOnDelete());
        DB::statement("ALTER TABLE locations ADD CONSTRAINT locations_kind_check CHECK (kind IN ('workstation','area','room','zone','line','storage','office','outdoor','other'))");
        DB::statement('CREATE UNIQUE INDEX locations_code_unique ON locations (tenant_id, organization_id, lower(code)) WHERE deleted_at IS NULL');

        Schema::create('process_maps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('study_id')->nullable()->constrained('studies')->cascadeOnDelete();
            $table->foreignUuid('process_node_id')->nullable()->constrained('process_nodes')->nullOnDelete();
            $table->string('name', 200);
            $table->string('description', 2000)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 20)->default('draft');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'study_id']);
        });
        DB::statement("ALTER TABLE process_maps ADD CONSTRAINT process_maps_status_check CHECK (status IN ('draft','published'))");
        DB::statement('CREATE UNIQUE INDEX process_maps_one_per_study ON process_maps (study_id) WHERE study_id IS NOT NULL');

        Schema::create('process_map_lanes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('process_map_id')->constrained('process_maps')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('kind', 20)->default('department');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampsTz();

            $table->index(['tenant_id', 'process_map_id']);
        });
        DB::statement("ALTER TABLE process_map_lanes ADD CONSTRAINT process_map_lanes_kind_check CHECK (kind IN ('department','role','system','external','customer'))");

        Schema::create('process_map_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('process_map_id')->constrained('process_maps')->cascadeOnDelete();
            $table->foreignUuid('lane_id')->nullable()->constrained('process_map_lanes')->nullOnDelete();
            $table->string('type', 20);
            $table->string('code', 40)->nullable();
            $table->string('name', 200);
            $table->string('description', 1000)->nullable();
            $table->foreignUuid('process_node_id')->nullable()->constrained('process_nodes')->nullOnDelete();
            $table->foreignUuid('value_class_value_id')->nullable()->constrained('classification_values')->nullOnDelete();
            $table->decimal('planned_duration_s', 12, 2)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->decimal('x', 8, 2)->default(0);
            $table->decimal('y', 8, 2)->default(0);
            $table->timestampsTz();

            $table->index(['tenant_id', 'process_map_id']);
        });
        DB::statement("ALTER TABLE process_map_steps ADD CONSTRAINT process_map_steps_type_check CHECK (type IN ('start','end','activity','decision','handoff','wait','approval','rework','loop'))");

        Schema::create('process_map_flows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('process_map_id')->constrained('process_maps')->cascadeOnDelete();
            $table->foreignUuid('from_step_id')->constrained('process_map_steps')->cascadeOnDelete();
            $table->foreignUuid('to_step_id')->constrained('process_map_steps')->cascadeOnDelete();
            $table->string('label', 80)->nullable();
            $table->string('kind', 20)->default('normal');
            $table->timestampsTz();

            $table->unique(['from_step_id', 'to_step_id', 'label']);
        });
        DB::statement("ALTER TABLE process_map_flows ADD CONSTRAINT process_map_flows_kind_check CHECK (kind IN ('normal','rework','loop','exception'))");
        DB::statement('ALTER TABLE process_map_flows ADD CONSTRAINT process_map_flows_no_self CHECK (from_step_id <> to_step_id)');

        Schema::table('observations', function (Blueprint $table) {
            $table->foreignUuid('location_id')->nullable()->after('equipment_id')->constrained('locations')->restrictOnDelete();
            $table->decimal('distance_m', 10, 2)->nullable()->after('quantity');
            $table->string('material', 160)->nullable()->after('distance_m');
            $table->foreignUuid('process_map_step_id')->nullable()->after('study_element_id')->constrained('process_map_steps')->restrictOnDelete();
            $table->string('case_ref', 80)->nullable()->after('cycle_no');
            $table->index(['tenant_id', 'study_id', 'case_ref']);
        });
        DB::statement('ALTER TABLE observations DROP CONSTRAINT observations_element_check');
        DB::statement('ALTER TABLE observations ADD CONSTRAINT observations_element_check CHECK (
            ((process_node_id IS NOT NULL) <> (study_element_id IS NOT NULL) AND process_map_step_id IS NULL)
            OR (process_map_step_id IS NOT NULL AND process_node_id IS NULL AND study_element_id IS NULL))');
        DB::statement('ALTER TABLE observations ADD CONSTRAINT observations_distance_check CHECK (distance_m IS NULL OR distance_m >= 0)');

        DB::unprepared(file_get_contents(__DIR__.'/sql/observations_protect_raw_v2.sql'));

        foreach (['locations', 'process_maps', 'process_map_lanes', 'process_map_steps', 'process_map_flows'] as $t) {
            Rls::enable($t);
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE observations DROP CONSTRAINT IF EXISTS observations_distance_check');
        DB::statement('ALTER TABLE observations DROP CONSTRAINT observations_element_check');
        Schema::table('observations', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'study_id', 'case_ref']);
            $table->dropConstrainedForeignId('process_map_step_id');
            $table->dropConstrainedForeignId('location_id');
            $table->dropColumn(['distance_m', 'material', 'case_ref']);
        });
        DB::statement('ALTER TABLE observations ADD CONSTRAINT observations_element_check CHECK ((process_node_id IS NOT NULL) <> (study_element_id IS NOT NULL))');
        foreach (['process_map_flows', 'process_map_steps', 'process_map_lanes', 'process_maps', 'locations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
