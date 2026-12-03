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
        // A clinic's own words for a kind of client message (none: the platform's suggestion).
        Schema::create('message_wordings', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('kind', 30)->comment('MessageKind');
            $table->string('subject', 80);
            $table->string('body', 320);
            $table->smallInteger('based_on_version')->default(0)->comment('the platform_message_wordings version it started from');
            $table->auditColumns();

            $table->unique(['organization_id', 'kind']);

            $table->comment('A clinic\'s own words for a kind of message to patients.');
        });
        Constraint::in('message_wordings', 'kind', ['booked', 'first_booked', 'requested', 'moved', 'reminder', 'join', 'declined', 'move_declined', 'called_off', 'cancelled', 'series_cancelled']);
        Constraint::check('message_wordings', 'valid_based_on_version', 'based_on_version >= 0');

        RowLevelSecurity::enable('message_wordings');
        Stamps::on('message_wordings');
    }

    public function down(): void
    {
        Schema::dropIfExists('message_wordings');
    }
};
