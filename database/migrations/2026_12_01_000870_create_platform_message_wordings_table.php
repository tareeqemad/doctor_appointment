<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The words the platform suggests for each kind of client message, versioned: a clinic that words its own
 * (message_wordings) is told when a newer suggestion than the one it started from exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_message_wordings', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30)->comment('MessageKind');
            $table->smallInteger('version');
            $table->string('subject', 80);
            $table->string('body', 320);
            $table->auditColumns();

            $table->unique(['kind', 'version']);

            $table->comment('The words every clinic\'s messages say until it writes its own.');
        });
        Constraint::in('platform_message_wordings', 'kind', ['booked', 'first_booked', 'requested', 'moved', 'reminder', 'join', 'declined', 'move_declined', 'called_off', 'cancelled', 'series_cancelled']);
        Constraint::check('platform_message_wordings', 'valid_version', 'version > 0');

        DB::statement('REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON platform_message_wordings FROM '.RowLevelSecurity::RUNTIME_ROLE);   // the platform's: clinics read it
        Stamps::on('platform_message_wordings');
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_message_wordings');
    }
};
