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
        Schema::create('form_template_versions', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            // the unique index below covers it
            $table->tenantForeignId('form_template_id', 'form_templates', index: false);
            $table->smallInteger('version');
            $table->jsonb('fields')->comment('what it asks, in order: [{key, type, label, help, required, options}] (FormFieldType)');
            $table->boolean('needs_signature')->default(false)->comment('signed with their typed name and a drawn signature');
            $table->auditColumns();

            $table->unique(['organization_id', 'form_template_id', 'version']);
            // lets a sent form check its version is its form's
            $table->unique(['organization_id', 'id', 'form_template_id']);

            $table->comment('Each published version of a form template; a filled form keeps the version it answered.');
        });

        Constraint::check('form_template_versions', 'valid_version', 'version >= 1');
        Constraint::check('form_template_versions', 'fields_are_a_list', "jsonb_typeof(fields) = 'array' AND jsonb_array_length(fields) > 0");

        RowLevelSecurity::enable('form_template_versions');
        Stamps::on('form_template_versions');
    }

    public function down(): void
    {
        Schema::dropIfExists('form_template_versions');
    }
};
