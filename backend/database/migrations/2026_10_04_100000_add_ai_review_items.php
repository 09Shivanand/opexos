<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-item review decisions of an AI interaction (one call can yield several suggestions). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_interactions', fn (Blueprint $t) => $t->jsonb('review_items')->default('{}'));
    }

    public function down(): void
    {
        Schema::table('ai_interactions', fn (Blueprint $t) => $t->dropColumn('review_items'));
    }
};
