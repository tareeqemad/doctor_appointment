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
        // Where a provider may practise. A telehealth visit needs a license in the patient's state.
        Schema::create('provider_licenses', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('provider_id', 'providers', 'cascade');
            $table->char('state', 2);
            $table->string('license_number', 50)->nullable();
            $table->date('expires_on')->nullable();
            $table->auditColumns();

            $table->unique(['provider_id', 'state']);

            $table->comment('Where a provider may practise; a telehealth visit needs a license in the patient\'s state.');
        });
        Constraint::check('provider_licenses', 'valid_state', "state ~ '^[A-Z]{2}$'");

        RowLevelSecurity::enable('provider_licenses');
        Stamps::on('provider_licenses');
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_licenses');
    }
};
