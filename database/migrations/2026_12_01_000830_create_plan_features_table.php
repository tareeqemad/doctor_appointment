<?php

use App\Support\Database\Constraint;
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
        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 30);
            $table->auditColumns();

            $table->unique(['plan_id', 'feature']);

            $table->comment('The features each plan unlocks.');
        });
        Constraint::in('plan_features', 'feature', ['voice_agent', 'sms_agent', 'web_booking', 'data_import', 'api_access']);

        DB::statement('REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON plan_features FROM '.RowLevelSecurity::RUNTIME_ROLE);   // kept by the platform console: clinics only read it
        Stamps::on('plan_features');
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_features');
    }
};
