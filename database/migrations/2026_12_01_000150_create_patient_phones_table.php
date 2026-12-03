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
        Schema::create('patient_phones', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->string('phone_type', 10)->comment('mobile | home | work');
            $table->text('number')->comment('encrypted, E.164');
            $table->char('number_hash', 64);
            $table->boolean('is_primary')->default(false);
            $table->boolean('can_receive_sms')->default(false);
            $table->auditColumns();

            $table->index(['organization_id', 'number_hash']);
            $table->unique(['patient_id', 'number_hash']);

            $table->comment('A patient\'s phone numbers; callers are recognised by the number\'s hash.');
        });

        Constraint::uniqueWhere('patient_phones', 'one_primary', 'patient_id', 'is_primary');

        RowLevelSecurity::enable('patient_phones');
        Stamps::on('patient_phones');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_phones');
    }
};
