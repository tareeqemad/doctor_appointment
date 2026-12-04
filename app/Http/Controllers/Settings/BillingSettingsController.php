<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SaveSettings;
use App\Enums\SuperbillPayTo;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateBillingSettingsRequest;
use App\Models\Location;
use App\Models\OrganizationSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

/**
 * Settings → Billing: what every superbill prints (billing address and email, who is paid, a footer, the
 * signature), the place of service for video sessions, and when monthly superbills are made and shared.
 */
class BillingSettingsController extends Controller
{
    use RendersSettingsPage;

    private const LABELS = [
        'billing_email' => 'Billing email',
        'billing_address_line1' => 'Billing address',
        'billing_address_line2' => 'Billing address (line 2)',
        'billing_city' => 'Billing city',
        'billing_state' => 'Billing state',
        'billing_postal_code' => 'Billing ZIP',
        'superbill_pay_to' => 'Make payments to',
        'superbill_footer' => 'Superbill footer',
        'superbill_signature' => 'Provider signature',
        'telehealth_place_of_service' => 'Video sessions billed as',
        'superbill_monthly_day' => 'Monthly superbills made on',
        'superbill_share_after_hours' => 'Monthly superbills shared after (hours)',
    ];

    public function show(): Response
    {
        $location = Location::query()->where('is_active', true)->whereNotNull('address_line1')->orderBy('id')->first();

        return $this->settingsPage('settings/Billing', OrganizationSettings::current(), UpdateBillingSettingsRequest::FIELDS, self::LABELS, [
            'payTo' => enum_options(SuperbillPayTo::class),
            'states' => collect(config('ui.us_states'))->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            // a video session is billed as one of these two (the database allows no other)
            'places' => collect(constants('places_of_service'))->whereIn('value', ['10', '02'])->map(fn (array $place) => ['value' => $place['value'], 'label' => "{$place['value']} · {$place['label']}"])->values(),
            'shareChoices' => [
                ['value' => null, 'label' => 'Staff share each one by hand'],
                ['value' => 0, 'label' => 'At once'],
                ['value' => 24, 'label' => 'After a day (time to check them)'],
                ['value' => 72, 'label' => 'After 3 days'],
            ],
            // printed when the clinic gives no billing address of its own
            'locationAddress' => $location === null ? null : implode(', ', array_filter([$location->address_line1, $location->address_line2, $location->city, "{$location->state} {$location->postal_code}"])),
        ]);
    }

    public function update(UpdateBillingSettingsRequest $request, SaveSettings $save): RedirectResponse
    {
        $save->handle(OrganizationSettings::current(), $request->values(), $request->input('version'));

        return back()->with('success', 'Billing settings saved.');
    }
}
