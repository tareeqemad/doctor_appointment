<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Words written before {a_visit} and {call_us} existed said "a {visit}" and "call us at {clinic_phone}",
 * which the messages used to patch as they were sent; they now say what they mean.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['platform_message_wordings', 'message_wordings'] as $table) {
            foreach (['subject', 'body'] as $column) {
                DB::table($table)->update([$column => DB::raw("replace(replace(replace({$column}, 'an {visit}', '{a_visit}'), 'a {visit}', '{a_visit}'), 'call us at {clinic_phone}', '{call_us}')")]);
            }
        }
    }

    public function down(): void
    {
        foreach (['platform_message_wordings', 'message_wordings'] as $table) {
            foreach (['subject', 'body'] as $column) {
                DB::table($table)->update([$column => DB::raw("replace(replace({$column}, '{a_visit}', 'a {visit}'), '{call_us}', 'call us at {clinic_phone}')")]);
            }
        }
    }
};
