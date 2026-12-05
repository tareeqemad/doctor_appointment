<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a provider's week is built. Availability is computed from these tables on request;
 * slots are never stored (docs/DATABASE.md §5.3).
 */
return new class extends Migration
{
    public function up(): void
    {
        // A form the clinic sends its clients: an intake questionnaire, a consent or policy to sign. What it asks
        // is in its versions: a version once sent never changes, so each answer reads against what it answered.
        Schema::create('form_templates', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->string('name', 100);
            $table->boolean('is_for_new_patients')->default(false)->comment('sent by itself to each person of a new client\'s first session');
            $table->foreignId('measure_id')->nullable()->comment('a standard questionnaire (PHQ-9): its questions are the platform\'s, scored when completed, never edited here; one form per measure in a clinic')->constrained('measures')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->unique(['organization_id', 'name']);
            $table->unique(['organization_id', 'measure_id']);

            $table->comment('Forms a clinic sends: intake, consent, questionnaires.');
        });

        RowLevelSecurity::enable('form_templates');
        Stamps::on('form_templates');
    }

    public function down(): void
    {
        Schema::dropIfExists('form_templates');
    }
};
