<?php

/*
| General helpers, loaded by Composer ("autoload.files").
|
| Add a function here only when two or more places need it and Laravel has nothing
| for it already (str(), Arr::, data_get(), now(), Number::currency() ...).
*/

use App\Contracts\HasBadge;
use App\Enums\Feature;
use App\Models\ConstantDetail;
use App\Models\Patient;
use App\Support\Database\CorePkg;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Number;

if (! function_exists('badge')) {
    /**
     * A status enum as the props of <StatusBadge>.
     *
     * @return array{value: string, label: string, color: string}
     */
    function badge(HasBadge&BackedEnum $status): array
    {
        return ['value' => $status->value, 'label' => $status->label(), 'color' => $status->color()];
    }
}

if (! function_exists('enum_options')) {
    /**
     * Every case of an enum as <select> options.
     *
     * @param  class-string<BackedEnum>  $enum
     * @return list<array{value: string|int, label: string}>
     */
    function enum_options(string $enum): array
    {
        return array_map(
            fn (BackedEnum $case) => ['value' => $case->value, 'label' => method_exists($case, 'label') ? $case->label() : $case->name],
            $enum::cases(),
        );
    }
}

if (! function_exists('phone_format')) {
    /** "+15550101234" → "(555) 010-1234". Other numbers are returned as they are. */
    function phone_format(?string $number): ?string
    {
        if ($number && preg_match('/^\+1(\d{3})(\d{3})(\d{4})$/', $number, $parts)) {
            return "({$parts[1]}) {$parts[2]}-{$parts[3]}";
        }

        return $number;
    }
}

if (! function_exists('phone_hint')) {
    /** A number shown without giving it away: "+15550101234" → "ending in 1234". */
    function phone_hint(string $number): string
    {
        return 'ending in '.substr($number, -4);
    }
}

if (! function_exists('clinic_words')) {
    /**
     * Text in the clinic's own words (Settings → Words & display): ":People" → "Clients", ":visits" →
     * "sessions". :person, :people, :visit, :visits and their capitalised forms, as Laravel's replacements work.
     */
    function clinic_words(string $text): string
    {
        return __($text, app('clinic.display')['words']);
    }
}

if (! function_exists('money')) {
    /** Cents as dollars, the way screens and messages show them: "$1,250.00". */
    function money(int $cents): string
    {
        return Number::currency($cents / 100, 'USD');
    }
}

if (! function_exists('to_cents')) {
    /** Dollars as typed or as a provider sends them ("150", "42.18") in whole cents. */
    function to_cents(string|int|float $dollars): int
    {
        return (int) round(((float) $dollars) * 100);
    }
}

if (! function_exists('patient_id_line')) {
    /** What tells two people of the same name apart on a screen: "DOB 03/12/1990 · MRN-123", the MRN only when the clinic shows it. */
    function patient_id_line(Patient $patient): string
    {
        $born = $patient->date_of_birth?->format('m/d/Y') ?? 'not given yet';

        return "DOB {$born}".(app('clinic.display')['showMrn'] ? " · MRN {$patient->mrn}" : '');
    }
}

if (! function_exists('clinic_has')) {
    /**
     * Whether the current clinic has a feature (CorePkg::featureEnabled). The one way the code asks what a
     * clinic gets: never by its id, name or specialty, so every difference between clinics is data.
     */
    function clinic_has(Feature $feature): bool
    {
        return tenant_id() !== null && CorePkg::featureEnabled($feature);
    }
}

if (! function_exists('tenant_id')) {
    /** The current organization's id (App\Support\Tenancy\TenantContext), or null outside a request. */
    function tenant_id(): ?int
    {
        return app(TenantContext::class)->organizationId;
    }
}

/*
| Lookup lists (constants / constant_details), gfc's get_list() with names instead of numbers.
| Always limited to the current organization (and by Row Level Security in the database).
*/

if (! function_exists('constants')) {
    /**
     * Active values of a list as <select> options: constants('cancellation_reasons')
     *
     * @return list<array{value: string, label: string}>
     */
    function constants(string $list): array
    {
        return ConstantDetail::of($list)
            ->where('is_active', true)
            ->get(['code', 'name'])
            ->map(fn (ConstantDetail $detail) => ['value' => $detail->code, 'label' => $detail->name])
            ->all();
    }
}

if (! function_exists('constant_codes')) {
    /**
     * Active codes of a list, for validation: Rule::in(constant_codes('cancellation_reasons'))
     *
     * @return list<string>
     */
    function constant_codes(string $list): array
    {
        return ConstantDetail::of($list)->where('is_active', true)->pluck('code')->all();
    }
}

if (! function_exists('constant_name')) {
    /** The label of a stored code, retired values included: constant_name('languages', 'es') → "Spanish" */
    function constant_name(string $list, ?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        return ConstantDetail::of($list)->where('code', $code)->value('name') ?? $code;
    }
}
