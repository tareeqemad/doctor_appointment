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
        Schema::create('payment_customers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('external_customer_id', 255)->comment('cus_…');
            $table->tenantForeignId('patient_id', 'patients')->nullable()->comment('the client it is; NULL: not matched yet');
            $table->boolean('is_ignored')->default(false)->comment('the clinic said it\'s no client of theirs');
            $table->text('name')->nullable()->comment('encrypted, as Stripe has it: for matching by hand');
            $table->text('email')->nullable()->comment('encrypted');
            $table->string('external_payment_method_id', 255)->nullable()->comment('pm_… / card_…: the saved card; NULL: none');
            $table->string('card_brand', 20)->nullable();
            $table->char('card_last4', 4)->nullable();
            $table->smallInteger('card_exp_month')->nullable();
            $table->smallInteger('card_exp_year')->nullable();
            $table->timestampTz('synced_at');
            $table->auditColumns();

            $table->unique(['organization_id', 'external_customer_id']);

            $table->comment('A patient as the card provider knows them, and their saved card.');
        });
        Constraint::check('payment_customers', 'valid_card_last4', "card_last4 IS NULL OR card_last4 ~ '^[0-9]{4}$'");

        RowLevelSecurity::enable('payment_customers');
        Stamps::on('payment_customers');
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_customers');
    }
};
