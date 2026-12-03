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
        Schema::create('patient_emails', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->text('email')->comment('encrypted');
            $table->char('email_hash', 64);
            $table->boolean('is_primary')->default(false);
            $table->boolean('can_receive_email')->default(false);
            $table->auditColumns();

            $table->index(['organization_id', 'email_hash']);

            $table->comment('A patient\'s email addresses.');
        });
        Constraint::uniqueWhere('patient_emails', 'one_primary', 'patient_id', 'is_primary');

        RowLevelSecurity::enable('patient_emails');
        Stamps::on('patient_emails');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_emails');
    }
};
