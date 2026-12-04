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
        Schema::create('providers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('credential_suffix', 30)->nullable()->comment('MD, DO, NP, PA (code from constants: provider_credentials)');
            $table->string('discipline', 100)->nullable()->comment('their field within a specialty, e.g. marriage and family therapy (code from constants: disciplines); the specialties themselves are provider_specialties');
            $table->string('npi', 10)->nullable();
            $table->char('taxonomy_code', 10)->nullable()->comment('NUCC taxonomy of their practice, e.g. 106H00000X marriage and family therapist (superbills, claims)');
            $table->unsignedBigInteger('supervising_provider_id')->nullable()->comment('a pre-licensed clinician\'s supervisor');
            $table->string('superbill_shows', 12)->default('self')->comment('SuperbillShows: whose details a superbill for their sessions prints (self | supervisor | both)');
            $table->char('color', 7)->nullable();
            $table->boolean('is_bookable')->default(true);
            $table->string('new_patient_policy', 20)->default('anyone')->comment('anyone | referral_only | existing_family | closed');
            $table->integer('target_panel_size')->nullable();
            $table->string('telehealth_url', 255)->nullable()->comment('the provider\'s own video room (Doxy.me, Zoom …)');
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->comment('A clinician who sees patients, with how they are booked.');
        });

        Constraint::in('providers', 'new_patient_policy', ['anyone', 'referral_only', 'existing_family', 'closed']);
        Constraint::check('providers', 'valid_npi', "npi IS NULL OR npi ~ '^[0-9]{10}$'");
        Constraint::check('providers', 'valid_color', "color IS NULL OR color ~ '^#[0-9A-Fa-f]{6}$'");
        Constraint::check('providers', 'valid_telehealth_url', "telehealth_url IS NULL OR telehealth_url ~ '^https://'");
        Constraint::uniqueWhere('providers', 'one_per_user', 'organization_id, user_id', 'user_id IS NOT NULL');
        Constraint::check('providers', 'valid_taxonomy', "taxonomy_code IS NULL OR taxonomy_code ~ '^[0-9]{3}[0-9A-Z]{6}X$'");
        Constraint::in('providers', 'superbill_shows', ['self', 'supervisor', 'both']);
        Constraint::check('providers', 'supervisor_shown_when_named', "superbill_shows = 'self' OR supervising_provider_id IS NOT NULL");
        Constraint::check('providers', 'not_own_supervisor', 'supervising_provider_id IS NULL OR supervising_provider_id <> id');
        Schema::table('providers', function (Blueprint $table) {
            $table->foreign(['organization_id', 'supervising_provider_id'])->references(['organization_id', 'id'])->on('providers')->restrictOnDelete();
            $table->index(['organization_id', 'supervising_provider_id']);
        });

        RowLevelSecurity::enable('providers');
        Stamps::on('providers');
    }

    public function down(): void
    {
        Schema::dropIfExists('providers');
    }
};
