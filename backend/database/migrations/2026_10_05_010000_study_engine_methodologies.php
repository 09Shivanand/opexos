<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 1 Study Engine: studies reference the methodology registry (adds Process Study),
 * follow the full study lifecycle, and carry the full study-team role set.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE studies DROP CONSTRAINT studies_method_check');
        DB::statement("ALTER TABLE studies ADD CONSTRAINT studies_method_check CHECK (method IN ('time','motion','time_motion','work_sampling','process'))");
        DB::statement('ALTER TABLE studies ALTER COLUMN status TYPE varchar(30)');
        DB::statement('ALTER TABLE studies DROP CONSTRAINT studies_status_check');
        DB::statement("ALTER TABLE studies ADD CONSTRAINT studies_status_check CHECK (status IN ('draft','planned','scheduled','in_progress','data_collection_complete','analysis','review','report_generation','completed','archived','cancelled'))");
        DB::statement("ALTER TABLE studies ALTER COLUMN status SET DEFAULT 'draft'");
        DB::statement('ALTER TABLE studies ADD COLUMN IF NOT EXISTS archived_at timestamptz NULL');

        DB::statement('ALTER TABLE study_members ALTER COLUMN role TYPE varchar(30)');
        DB::statement('ALTER TABLE study_members DROP CONSTRAINT study_members_role_check');
        DB::statement("ALTER TABLE study_members ADD CONSTRAINT study_members_role_check CHECK (role IN ('project_manager','lead','industrial_engineer','observer','analyst','sme','customer_representative','reviewer','approver'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE study_members DROP CONSTRAINT study_members_role_check');
        DB::statement("ALTER TABLE study_members ADD CONSTRAINT study_members_role_check CHECK (role IN ('lead','observer','reviewer'))");
        DB::statement('ALTER TABLE studies DROP COLUMN IF EXISTS archived_at');
        DB::statement('ALTER TABLE studies DROP CONSTRAINT studies_status_check');
        DB::statement("ALTER TABLE studies ADD CONSTRAINT studies_status_check CHECK (status IN ('planned','in_progress','review','completed','cancelled'))");
        DB::statement("ALTER TABLE studies ALTER COLUMN status SET DEFAULT 'planned'");
        DB::statement('ALTER TABLE studies DROP CONSTRAINT studies_method_check');
        DB::statement("ALTER TABLE studies ADD CONSTRAINT studies_method_check CHECK (method IN ('time','motion','time_motion','work_sampling'))");
    }
};
