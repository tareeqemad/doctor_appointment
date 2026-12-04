<?php

use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Requests that arrive before we know the clinic: an API call (its token), a patient link,
 * a call or text to a clinic number, and a user choosing a clinic after signing in.
 * Each function returns only what identifies the organization (the clinic chooser also needs
 * its public id and name), and only for an exact match. SECURITY DEFINER: RLS hides every
 * clinic's rows until one is chosen.
 */
return new class extends Migration
{
    /** Signature => [query, what it answers (COMMENT ON FUNCTION)]. */
    private const FUNCTIONS = [
        'core_pkg.tenant_for_api_token(p_token_hash char) RETURNS bigint' => ['SELECT organization_id FROM api_clients WHERE token_hash = p_token_hash AND is_active', 'The clinic of an API call, from its token hash (an active API client).'],
        'core_pkg.tenant_for_access_token(p_token_hash char) RETURNS bigint' => ['SELECT organization_id FROM patient_access_tokens WHERE token_hash = p_token_hash AND revoked_at IS NULL AND expires_at > now()', 'The clinic of a patient link, from its token hash (not revoked, not expired).'],
        'core_pkg.tenant_for_inbound_number(p_number varchar) RETURNS TABLE (organization_id bigint, location_id bigint)' => ['SELECT organization_id, location_id FROM organization_phone_numbers WHERE number = p_number AND is_active', 'The clinic and location a call or text to one of its numbers is for.'],
        'core_pkg.tenant_for_sent_text(p_external_id varchar) RETURNS bigint' => ["SELECT organization_id FROM patient_messages WHERE external_message_id = p_external_id AND direction = 'outbound' LIMIT 1", 'The clinic that sent a text, from the texting provider id (for delivery reports).'],
        'core_pkg.tenant_for_booking_page(p_ulid char) RETURNS bigint' => ['SELECT id FROM organizations WHERE ulid = p_ulid AND is_active', 'The clinic of a public booking page, from its public id.'],
        'core_pkg.organizations_for_user(p_user_id bigint) RETURNS TABLE (organization_id bigint, ulid char(26), name varchar)' => ['SELECT o.id, o.ulid, o.name FROM organization_user m JOIN organizations o ON o.id = m.organization_id WHERE m.user_id = p_user_id AND m.is_active AND o.is_active ORDER BY o.name', 'The active clinics a user may choose after signing in.'],
        'core_pkg.grants_for_patient_account(p_patient_account_id bigint) RETURNS TABLE (patient_access_grant_id bigint, organization_id bigint, ulid char(26), name varchar, patient_id bigint)' => ["SELECT g.id, o.id, o.ulid, o.name, g.patient_id FROM patient_access_grants g JOIN organizations o ON o.id = g.organization_id JOIN patients p ON p.id = g.patient_id WHERE g.patient_account_id = p_patient_account_id AND g.status = 'active' AND o.is_active AND p.deleted_at IS NULL ORDER BY o.name, g.id", 'The clinics (and the chart at each) a client portal account may open: its active grants at active clinics.'],
    ];

    public function up(): void
    {
        foreach (self::FUNCTIONS as $signature => [$query, $description]) {
            $types = $this->types($signature);

            // Dropped first: migrate:fresh keeps functions, and a changed return type can't be replaced.
            DB::statement("DROP FUNCTION IF EXISTS {$types}");
            DB::statement("CREATE FUNCTION {$signature} LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS \$\$ {$query} \$\$");
            DB::statement("REVOKE ALL ON FUNCTION {$types} FROM PUBLIC");
            DB::statement("GRANT EXECUTE ON FUNCTION {$types} TO ".RowLevelSecurity::RUNTIME_ROLE);
            DB::statement("COMMENT ON FUNCTION {$types} IS '{$description}'");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::FUNCTIONS) as $signature) {
            DB::statement('DROP FUNCTION IF EXISTS '.$this->types($signature));
        }
    }

    /** "core_pkg.tenant_for_api_token(p_token_hash char) RETURNS bigint" → "core_pkg.tenant_for_api_token(char)" */
    private function types(string $signature): string
    {
        return preg_replace('/p_\w+ /', '', strstr($signature, ' RETURNS', true));
    }
};
