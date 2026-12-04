<?php

namespace App\Support\Database;

use App\Enums\Feature;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The PHP side of core_pkg, the Postgres schema that holds the general database functions: one
 * method per function, so code never writes their SQL itself. The functions themselves are created by
 * the prepare_postgres migration (current_organization_id, current_user_id, set_updated_at, set_authors,
 * guard_same_organization), the constant_details migration (lookup_name) and the core_pkg tenant lookups
 * migration (the rest).
 *
 * The tenant lookups find the clinic of a request that arrives before any clinic is chosen, when RLS
 * still hides every clinic's rows. Each answers only an exact match, with only what identifies the clinic.
 */
class CorePkg
{
    /** Session setting core_pkg.current_organization_id() reads: the clinic this connection works for. */
    public const ORGANIZATION_SETTING = 'app.organization_id';

    /** Session setting core_pkg.current_user_id() reads: the user acting on this connection. */
    public const USER_SETTING = 'app.user_id';

    /** SQL for the current organization (RLS policies); NULL, so no tenant row matches, when none. */
    public const CURRENT_ORGANIZATION = 'core_pkg.current_organization_id()';

    /**
     * Tell the database which clinic this connection works for (null: none). The only place that sets it:
     * ResolveOrganization / TenantContext per request, a job or test for one transaction ($untilTransactionEnds).
     */
    public static function enterOrganization(?int $organizationId, bool $untilTransactionEnds = false): void
    {
        self::set(self::ORGANIZATION_SETTING, $organizationId, $untilTransactionEnds);
    }

    /**
     * Tell the database who is acting on this connection (null: no one, e.g. a job). Set when a user signs in
     * or is resolved from the session, cleared when the request ends; procedures and triggers read it.
     */
    public static function actAs(?int $userId, bool $untilTransactionEnds = false): void
    {
        self::set(self::USER_SETTING, $userId, $untilTransactionEnds);
    }

    /** The user acting on this connection, as the database sees it. */
    public static function currentUserId(): ?int
    {
        return DB::selectOne('SELECT core_pkg.current_user_id() AS id')?->id;
    }

    /** The name a lookup list shows for a code (constants.code + constant_details.code), or null. */
    public static function lookupName(string $list, ?string $code): ?string
    {
        return $code === null ? null : DB::selectOne('SELECT core_pkg.lookup_name(?, ?) AS name', [$list, $code])?->name;
    }

    /** Whether the current clinic has a feature: its own exception, else its plan and its specialties. */
    public static function featureEnabled(Feature $feature): bool
    {
        return (bool) DB::selectOne('SELECT core_pkg.feature_enabled(?) AS enabled', [$feature->value])?->enabled;
    }

    /** Whether the current clinic offers a specialty (by code). The app asks for features instead; this is for setup and reports. */
    public static function specialtyOffered(string $code): bool
    {
        return (bool) DB::selectOne('SELECT core_pkg.specialty_offered(?) AS offered', [$code])?->offered;
    }

    /** The clinic of an active API token (by its SHA-256), or null. */
    public static function tenantForApiToken(string $tokenHash): ?int
    {
        return DB::selectOne('SELECT core_pkg.tenant_for_api_token(?) AS id', [$tokenHash])?->id;
    }

    /** The clinic of a patient link that is neither revoked nor expired (by its SHA-256), or null. */
    public static function tenantForAccessToken(string $tokenHash): ?int
    {
        return DB::selectOne('SELECT core_pkg.tenant_for_access_token(?) AS id', [$tokenHash])?->id;
    }

    /**
     * The clinic (and location, if the number is one location's) of an active clinic number, or null.
     *
     * @return object{organization_id: int, location_id: int|null}|null
     */
    public static function tenantForInboundNumber(string $number): ?object
    {
        return DB::selectOne('SELECT * FROM core_pkg.tenant_for_inbound_number(?)', [$number]);
    }

    /** The clinic that sent a text, by the provider's id for it (a delivery report), or null. */
    public static function tenantForSentText(string $externalMessageId): ?int
    {
        return DB::selectOne('SELECT core_pkg.tenant_for_sent_text(?) AS id', [$externalMessageId])?->id;
    }

    /** The active clinic whose public booking page this is (its ulid), or null. */
    public static function tenantForBookingPage(string $organizationUlid): ?int
    {
        return DB::selectOne('SELECT core_pkg.tenant_for_booking_page(?) AS id', [$organizationUlid])?->id;
    }

    /**
     * Clinics a user may enter: an active membership in an active clinic, by name.
     *
     * @return Collection<int, object{organization_id: int, ulid: string, name: string}>
     */
    public static function organizationsForUser(int $userId): Collection
    {
        return collect(DB::select('SELECT * FROM core_pkg.organizations_for_user(?)', [$userId]));
    }

    /**
     * The clinics a client portal account may open, and its chart at each (its active grants), before
     * any clinic is entered.
     *
     * @return Collection<int, object{patient_access_grant_id: int, organization_id: int, ulid: string, name: string, patient_id: int}>
     */
    public static function grantsForPatientAccount(int $patientAccountId): Collection
    {
        return collect(DB::select('SELECT * FROM core_pkg.grants_for_patient_account(?)', [$patientAccountId]));
    }

    private static function set(string $setting, ?int $value, bool $untilTransactionEnds): void
    {
        DB::select('SELECT set_config(?, ?, ?)', [$setting, (string) $value, $untilTransactionEnds]);
    }
}
