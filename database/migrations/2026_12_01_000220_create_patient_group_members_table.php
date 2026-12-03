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
        Schema::create('patient_group_members', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            // the unique index below covers it
            $table->tenantForeignId('patient_group_id', 'patient_groups', 'cascade', index: false);
            $table->tenantForeignId('patient_id', 'patients');
            $table->auditColumns();

            // each person once; and what visits point at (below)
            $table->unique(['organization_id', 'patient_group_id', 'patient_id']);

            $table->comment('Who is in a patient group, and since when.');
        });

        // The main contact is one of the group (checked at commit: a group is made, then its people).
        Schema::table('patient_groups', function (Blueprint $table) {
            $table->foreign(['organization_id', 'id', 'primary_patient_id'], 'patient_groups_primary_is_member')
                ->references(['organization_id', 'patient_group_id', 'patient_id'])->on('patient_group_members')
                ->deferrable()->initiallyImmediate(false);   // initially deferred
        });

        RowLevelSecurity::enable('patient_group_members');
        Stamps::on('patient_group_members');
    }

    public function down(): void
    {
        Schema::table('patient_groups', function (Blueprint $table) {
            $table->dropForeign('patient_groups_primary_is_member');
        });
        Schema::dropIfExists('patient_group_members');
    }
};
