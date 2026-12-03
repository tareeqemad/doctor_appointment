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
        // A couple or a family seen together. Each person keeps their own chart (their own sessions stay
        // theirs alone); the sessions they have together, and the notes of those, belong to the group.
        Schema::create('patient_groups', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->string('kind', 10)->comment('PatientGroupKind: couple | family');
            $table->tenantForeignId('primary_patient_id', 'patients')->comment('the main contact: texted and billed for every session together');
            $table->date('ended_on')->nullable()->comment('no longer seen together (their charts and notes stay)');
            $table->auditColumns();

            // what a session together points at: its contact is this one
            $table->unique(['organization_id', 'id', 'primary_patient_id']);

            $table->comment('People seen together: a couple, a family or a therapy group.');
        });
        Constraint::in('patient_groups', 'kind', ['couple', 'family']);

        RowLevelSecurity::enable('patient_groups');
        Stamps::on('patient_groups');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_groups');
    }
};
