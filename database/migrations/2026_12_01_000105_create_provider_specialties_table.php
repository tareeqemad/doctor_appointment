<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_specialties', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            // the unique index below covers it
            $table->tenantForeignId('provider_id', 'providers', 'cascade', index: false);
            $table->unsignedBigInteger('specialty_id')->comment('one of the clinic\'s specialties (organization_specialties)');
            $table->auditColumns();

            $table->foreign(['organization_id', 'specialty_id'])->references(['organization_id', 'specialty_id'])->on('organization_specialties')->restrictOnDelete();
            $table->unique(['organization_id', 'provider_id', 'specialty_id']);
            $table->index(['organization_id', 'specialty_id']);

            $table->comment('The specialties a provider practises, from those the clinic offers; sensitive records follow them.');
        });

        // In a clinic with one specialty, every provider practises it: nobody has to say so. A clinic with
        // several says which (the providers screen).
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION core_pkg.providers_take_the_specialty() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            BEGIN
                INSERT INTO provider_specialties (organization_id, provider_id, specialty_id, created_by_user_id)
                SELECT NEW.organization_id, NEW.id, min(offered.specialty_id), NEW.created_by_user_id FROM organization_specialties offered
                WHERE offered.organization_id = NEW.organization_id HAVING count(*) = 1;
                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION core_pkg.providers_take_the_specialty IS 'Trigger: a new provider of a one-specialty clinic practises that specialty.'");
        DB::statement('CREATE TRIGGER providers_take_the_specialty AFTER INSERT ON providers FOR EACH ROW EXECUTE FUNCTION core_pkg.providers_take_the_specialty()');

        RowLevelSecurity::enable('provider_specialties');
        Stamps::on('provider_specialties');
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_specialties');
        DB::statement('DROP FUNCTION IF EXISTS core_pkg.providers_take_the_specialty() CASCADE');
    }
};
