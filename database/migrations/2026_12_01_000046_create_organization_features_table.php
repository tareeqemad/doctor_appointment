<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_features', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('feature', 30);
            $table->boolean('is_enabled')->comment('on whatever the plan says (a trial, a deal), or off');
            $table->string('reason', 255)->nullable()->comment('why this clinic is an exception');
            $table->auditColumns();

            $table->foreign('feature')->references('code')->on('features')->cascadeOnUpdate()->restrictOnDelete();
            $table->unique(['organization_id', 'feature']);

            $table->comment('A clinic\'s exceptions to its plan: a feature turned on or off for it alone. Never per-clinic code.');
        });

        RowLevelSecurity::enable('organization_features');
        DB::statement('REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON organization_features FROM '.RowLevelSecurity::RUNTIME_ROLE);   // set by the platform console: clinics only read it
        Stamps::on('organization_features');
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_features');
    }
};
