<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The diagnosis codes a chart can carry: ICD-10-CM, as CMS publishes it each October. Shared by every
 * clinic and kept by the platform. It holds the billable codes of the chapters behavioral health uses
 * (mental and behavioral disorders, F; the emotional-state symptoms, R45; the social and relationship
 * problems therapists diagnose, Z55-Z65, Z69-Z73, Z91.4-Z91.5), read from data/icd10cm_2027_behavioral.csv,
 * which is made from CMS's "code descriptions in tabular order" for fiscal year 2027 (in effect from
 * October 1, 2026). A specialty that needs other chapters loads them the same way; a code CMS retires is
 * set inactive, never deleted, so the charts that carry it still read.
 */
return new class extends Migration
{
    private const SOURCE = __DIR__.'/data/icd10cm_2027_behavioral.csv';

    public function up(): void
    {
        Schema::create('diagnosis_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8)->unique()->comment('ICD-10-CM with its dot, as clinicians write it (F41.1); a claim drops the dot');
            $table->string('description', 255)->comment('the CMS long description');
            $table->boolean('is_active')->default(true)->comment('false once CMS retires the code: charts that carry it keep it, new diagnoses cannot pick it');
            $table->auditColumns();

            $table->comment('ICD-10-CM diagnosis codes (CMS, fiscal year 2027): the behavioral-health chapters. Shared by every clinic.');
        });

        $rows = array_map('str_getcsv', array_slice(file(self::SOURCE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), 1));
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('diagnosis_codes')->insert(array_map(fn (array $row) => ['code' => $row[0], 'description' => $row[1]], $chunk));
        }

        DB::statement('REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON diagnosis_codes FROM '.RowLevelSecurity::RUNTIME_ROLE);   // kept by the platform: clinics only read it
        Stamps::on('diagnosis_codes');
    }

    public function down(): void
    {
        Schema::dropIfExists('diagnosis_codes');
    }
};
