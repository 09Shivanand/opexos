<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A realised benefit can be evidenced by a follow-up study instead of an attachment. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('benefits', function (Blueprint $table) {
            $table->foreignUuid('follow_up_study_id')->nullable()->after('evidence_file_id')->constrained('studies')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('benefits', fn (Blueprint $table) => $table->dropConstrainedForeignId('follow_up_study_id'));
    }
};
