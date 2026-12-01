<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Phase 2 wave 1: SMED and Line Balancing & Takt become selectable study methodologies. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE studies DROP CONSTRAINT studies_method_check');
        DB::statement("ALTER TABLE studies ADD CONSTRAINT studies_method_check CHECK (method IN ('time','motion','time_motion','work_sampling','process','smed','line_balancing'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE studies DROP CONSTRAINT studies_method_check');
        DB::statement("ALTER TABLE studies ADD CONSTRAINT studies_method_check CHECK (method IN ('time','motion','time_motion','work_sampling','process'))");
    }
};
