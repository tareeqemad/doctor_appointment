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
        Schema::create('waitlist_offers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('waitlist_entry_id', 'waitlist_entries', 'cascade');
            $table->tenantForeignId('provider_id', 'providers');
            $table->timestampTz('starts_at');
            $table->string('channel', 10);
            $table->timestampTz('expires_at');
            $table->timestampTz('responded_at')->nullable();
            $table->string('response', 10)->nullable()->comment('accepted | declined | expired');
            $table->tenantForeignId('appointment_id', 'appointments')->nullable();
            $table->auditColumns();

            $table->unique(['waitlist_entry_id', 'starts_at']);

            $table->comment('A freed time offered to waiting patients, and their answers.');
        });
        Constraint::in('waitlist_offers', 'channel', ['voice', 'sms', 'email', 'web']);
        Constraint::in('waitlist_offers', 'response', ['accepted', 'declined', 'expired']);

        RowLevelSecurity::enable('waitlist_offers');
        Stamps::on('waitlist_offers');
    }

    public function down(): void
    {
        Schema::dropIfExists('waitlist_offers');
    }
};
