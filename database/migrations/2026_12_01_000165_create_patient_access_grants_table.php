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
        // How a portal account opens one clinic's chart: the clinic invites the address on the chart
        // (invited), the person accepts and their account is linked (active), the clinic can turn it off
        // (revoked, kept for the history). The clinic's row, so its RLS decides who sees it.
        Schema::create('patient_access_grants', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->foreignId('patient_account_id')->nullable()->constrained('patient_accounts')->restrictOnDelete()->comment('the account that accepted (NULL while invited)');
            $table->tenantForeignId('patient_id', 'patients', index: false);
            $table->tenantForeignId('patient_email_id', 'patient_emails')->comment('the address on the chart the invitation went to');
            $table->string('relationship', 15)->default('self')->comment('self | guardian (a parent signing in for a client under 18; later)');
            $table->string('status', 10)->default('invited')->comment('invited | active | revoked');
            $table->timestampTz('invited_at')->comment('the latest invitation sent (sent again: a new link, the same grant)');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->auditColumns();

            $table->index(['organization_id', 'patient_id', 'status']);
            $table->index('patient_account_id');

            $table->comment('A client portal account\'s access to one chart at one clinic: invited, active or turned off.');
        });
        Constraint::in('patient_access_grants', 'relationship', ['self', 'guardian']);
        Constraint::in('patient_access_grants', 'status', ['invited', 'active', 'revoked']);
        Constraint::check('patient_access_grants', 'active_has_account', "status <> 'active' OR (patient_account_id IS NOT NULL AND accepted_at IS NOT NULL)");
        Constraint::check('patient_access_grants', 'revoked_with_time', "(status = 'revoked') = (revoked_at IS NOT NULL)");
        // one way in per chart for the client themself (a turned-off one stays as history)
        Constraint::uniqueWhere('patient_access_grants', 'one_live_self', 'patient_id', "relationship = 'self' AND status <> 'revoked'");

        RowLevelSecurity::enable('patient_access_grants');
        Stamps::on('patient_access_grants');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_access_grants');
    }
};
