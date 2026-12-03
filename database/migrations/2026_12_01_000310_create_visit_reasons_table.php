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
        // What the patient says ("Back pain"); the agent maps it to a reason, the reason picks the type.
        Schema::create('visit_reasons', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name', 150);
            $table->tenantForeignId('appointment_type_id', 'appointment_types');
            $table->string('urgency', 10)->default('routine')->comment('routine | soon | same_day');
            $table->tenantForeignId('intake_form_template_id', 'form_templates')->nullable();
            $table->boolean('is_staff_review_required')->default(false);
            $table->boolean('can_agent_book')->default(true);
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->unique(['organization_id', 'name']);
            // lets rows check reason and type agree
            $table->unique(['organization_id', 'id', 'appointment_type_id']);

            $table->comment('Why a patient comes, as they would say it; each reason leads to an appointment type.');
        });
        Constraint::in('visit_reasons', 'urgency', ['routine', 'soon', 'same_day']);

        RowLevelSecurity::enable('visit_reasons');
        Stamps::on('visit_reasons');
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_reasons');
    }
};
