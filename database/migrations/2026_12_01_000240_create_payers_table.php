<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name', 150);
            $table->string('payer_code', 30)->nullable()->comment('clearinghouse payer id');
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->unique(['organization_id', 'name']);

            $table->comment('Insurance companies and other payers.');
        });

        RowLevelSecurity::enable('payers');
        Stamps::on('payers');
    }

    public function down(): void
    {
        Schema::dropIfExists('payers');
    }
};
