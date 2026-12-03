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
        // Two charts someone looked at and said are different people: not suggested as duplicates again.
        Schema::create('patient_duplicate_dismissals', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients', 'cascade', index: false)->comment('the lower id of the two');
            $table->tenantForeignId('other_patient_id', 'patients', 'cascade');
            $table->auditColumns();

            $table->unique(['patient_id', 'other_patient_id']);

            $table->comment('Pairs of charts staff confirmed are different people, so they stop being suggested as duplicates.');
        });
        Constraint::check('patient_duplicate_dismissals', 'pair_in_order', 'patient_id < other_patient_id');

        RowLevelSecurity::enable('patient_duplicate_dismissals');
        Stamps::on('patient_duplicate_dismissals');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_duplicate_dismissals');
    }
};
