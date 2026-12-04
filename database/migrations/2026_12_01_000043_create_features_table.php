<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The product's features, one row each (App\Enums\Feature names the same codes). Whether a clinic has one
 * is core_pkg.feature_enabled: its plan, its specialties and its own exceptions.
 */
return new class extends Migration
{
    /** code => [name, is_plan_gated] */
    private const FEATURES = [
        'voice_agent' => ['AI phone agent', true],
        'sms_agent' => ['AI text agent', true],
        'web_booking' => ['Online booking', true],
        'data_import' => ['Data import', true],
        'api_access' => ['API access', true],
        'seeing_together' => ['Couples, families and groups', false],
        'client_portal' => ['Client portal', false],
    ];

    public function up(): void
    {
        Schema::create('features', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique()->comment('Feature');
            $table->string('name', 60);
            $table->boolean('is_plan_gated')->default(false)->comment('a clinic has it only when its plan includes it (plan_features)');
            $table->auditColumns();

            $table->comment('What the product can do, one row per feature; plans, specialties and clinic exceptions refer to it.');
        });

        DB::table('features')->insert(collect(self::FEATURES)
            ->map(fn (array $feature, string $code) => ['code' => $code, 'name' => $feature[0], 'is_plan_gated' => $feature[1]])
            ->values()->all());

        DB::statement('REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON features FROM '.RowLevelSecurity::RUNTIME_ROLE);   // kept by the platform: clinics only read it
        Stamps::on('features');
    }

    public function down(): void
    {
        Schema::dropIfExists('features');
    }
};
