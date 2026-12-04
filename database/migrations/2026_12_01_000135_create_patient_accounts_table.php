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
        // A client's sign-in to the client portal. Not a clinic's row, like users: one person may be a
        // client of several clinics with one account; each clinic opens to it through its own grant
        // (patient_access_grants), so nothing here says who the clinic is or what care they get.
        Schema::create('patient_accounts', function (Blueprint $table) {
            $table->id();
            $table->text('email')->comment('encrypted: the address they sign in with');
            $table->char('email_hash', 64)->unique()->comment('blind index of the email (BlindIndex::accountEmail, a key of its own): how sign-in finds the account');
            $table->string('password')->nullable()->comment('bcrypt; NULL until they choose one (they can still sign in with a code by email)');
            $table->timestampTz('email_verified_at')->nullable()->comment('when they first proved the address is theirs (an invitation opened, or a code)');
            $table->rememberToken();
            $table->timestampTz('last_login_at')->nullable();
            $table->auditColumns();

            $table->comment('Client portal sign-ins: one per person, whichever clinics invited them. A clinic opens to it only through patient_access_grants.');
        });

        // An account is never deleted: its grants and the audit trail keep pointing at it.
        DB::statement('REVOKE DELETE, TRUNCATE ON patient_accounts FROM '.RowLevelSecurity::RUNTIME_ROLE);
        Stamps::on('patient_accounts');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_accounts');
    }
};
