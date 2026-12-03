<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_addresses', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->string('address_type', 10)->comment('home | mailing');
            $table->text('address_line1')->nullable()->comment('encrypted');
            $table->text('address_line2')->nullable()->comment('encrypted');
            $table->string('city', 100)->nullable();
            $table->char('state', 2)->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->auditColumns();

            $table->comment('A patient\'s addresses.');
        });
        Constraint::uniqueWhere('patient_addresses', 'one_primary', 'patient_id', 'is_primary');
        Constraint::check('patient_addresses', 'dates_in_order', 'ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on');

        RowLevelSecurity::enable('patient_addresses');
        Stamps::on('patient_addresses');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_addresses');
    }
};
