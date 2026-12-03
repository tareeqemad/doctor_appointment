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
        Schema::create('usage_records', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('metric', 20);
            $table->date('month_starts_on');
            $table->integer('quantity')->default(0);
            $table->auditColumns();

            $table->unique(['organization_id', 'metric', 'month_starts_on']);

            $table->comment('Metered use per clinic and month (agent minutes, texts).');
        });
        Constraint::in('usage_records', 'metric', ['ai_minutes', 'sms_segments']);
        Constraint::check('usage_records', 'valid_month', 'EXTRACT(DAY FROM month_starts_on) = 1');
        Constraint::check('usage_records', 'valid_quantity', 'quantity >= 0');

        RowLevelSecurity::enable('usage_records');
        Stamps::on('usage_records');
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_records');
    }
};
