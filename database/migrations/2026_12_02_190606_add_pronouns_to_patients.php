<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The pronouns a client goes by (she/her, they/them…), in their own words: shown with their name. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', fn (Blueprint $table) => $table->string('pronouns', 40)->nullable());
    }

    public function down(): void
    {
        Schema::table('patients', fn (Blueprint $table) => $table->dropColumn('pronouns'));
    }
};
