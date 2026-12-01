<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SaveSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateBookingSettingsRequest;
use App\Models\AppointmentType;
use App\Models\ClinicSettings;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

/** Settings → Booking & cancellations: when times start, the online booking link, late cancellations. */
class BookingSettingsController extends Controller
{
    use RendersSettingsPage;

    private const LABELS = ['slot_step_minutes' => 'Booking times start every (min)', 'late_cancel_hours' => 'Late within (hours)', 'late_cancel_policy' => 'What applies'];

    public function show(): Response
    {
        return $this->settingsPage('settings/Booking', ClinicSettings::current(), UpdateBookingSettingsRequest::FIELDS, self::LABELS, [
            'slotSteps' => ClinicSettings::SLOT_STEPS,
            'bookingUrl' => route('booking.show', Organization::current()->ulid),
            'onlineTypes' => AppointmentType::where('is_active', true)->where('can_patient_book', true)->orderBy('name')->pluck('name'),
        ]);
    }

    public function update(UpdateBookingSettingsRequest $request, SaveSettings $save): RedirectResponse
    {
        $save->handle(ClinicSettings::current(), $request->values(), $request->input('version'));

        return back()->with('success', 'Booking settings saved. They apply from now on.');
    }
}
