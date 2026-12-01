<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Hardening §12.4 — indexes found with EXPLAIN on a 200,000-observation workspace.
 * - Submitted-observation counts per study (study lists, progress) become index-only scans.
 * - The next cycle number for an observer and element is read from the index tail.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE INDEX IF NOT EXISTS observations_submitted_per_study_idx ON observations (tenant_id, study_id) WHERE status = 'submitted'");
        // Capture progress per study (consultant dashboard): count, today's count and last capture from the index alone.
        DB::statement("CREATE INDEX IF NOT EXISTS observations_capture_progress_idx ON observations (tenant_id, study_id, captured_at) WHERE status IN ('draft', 'submitted')");
        DB::statement('CREATE INDEX IF NOT EXISTS observations_cycle_lookup_idx ON observations (study_id, observer_id, process_node_id, cycle_no)');
        DB::statement('CREATE INDEX IF NOT EXISTS observations_step_cycle_lookup_idx ON observations (study_id, observer_id, process_map_step_id, cycle_no) WHERE process_map_step_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS observations_submitted_per_study_idx');
        DB::statement('DROP INDEX IF EXISTS observations_capture_progress_idx');
        DB::statement('DROP INDEX IF EXISTS observations_cycle_lookup_idx');
        DB::statement('DROP INDEX IF EXISTS observations_step_cycle_lookup_idx');
    }
};
