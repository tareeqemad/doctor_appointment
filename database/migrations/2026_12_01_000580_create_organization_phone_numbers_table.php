<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The in-house AI booking agent. Everything it says and does is stored, so
 * "why did the agent do this?" can always be answered.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Clinic phone numbers. The number a patient dialled or texted tells us which clinic (and site) it is,
        // before any clinic is known: see core_pkg.tenant_for_inbound_number() (CorePkg).
        Schema::create('organization_phone_numbers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('location_id', 'locations')->nullable()->comment('NULL = the whole clinic');
            $table->string('number', 16)->unique()->comment('E.164, e.g. +15550101234');
            $table->boolean('can_receive_calls')->default(true);
            $table->boolean('can_receive_sms')->default(true);
            $table->boolean('is_active')->default(true);
            $table->string('registration', 15)->nullable()->comment('NumberRegistration: registered for business texting (A2P 10DLC), as Twilio last said');
            $table->string('provider_sid', 34)->nullable()->comment('the number\'s id at the clinic\'s own Twilio account');
            $table->auditColumns();

            $table->comment('A clinic\'s phone numbers; a call or text to one tells which clinic (and location) it is for.');
        });
        Constraint::check('organization_phone_numbers', 'valid_number', "number ~ '^\\+[1-9][0-9]{7,14}$'");
        Constraint::in('organization_phone_numbers', 'registration', ['registered', 'pending', 'not_registered', 'failed', 'toll_free']);

        RowLevelSecurity::enable('organization_phone_numbers');
        Stamps::on('organization_phone_numbers');
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_phone_numbers');
    }
};
