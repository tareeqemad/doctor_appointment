<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SaveSettings;
use App\Enums\ApprovalPolicy;
use App\Enums\UnansweredRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateBookingSettingsRequest;
use App\Models\AppointmentType;
use App\Models\ClinicSettings;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

/** Settings → Booking & cancellations: when times start, the online booking link, visit requests, late cancellations. */
class BookingSettingsController extends Controller
{
    use RendersSettingsPage;

    private const LABELS = ['slot_step_minutes' => 'Booking times start every (min)', 'approval_window_hours' => 'Requests wait up to (working hours)', 'unanswered_request' => 'If no one answers', 'late_cancel_hours' => 'Late within (hours)', 'late_cancel_policy' => 'What applies'];

    public function show(): Response
    {
        return $this->settingsPage('settings/Booking', ClinicSettings::current(), UpdateBookingSettingsRequest::FIELDS, self::LABELS, [
            'slotSteps' => ClinicSettings::SLOT_STEPS,
            'approvalWindows' => ClinicSettings::APPROVAL_WINDOWS,
            'unansweredChoices' => enum_options(UnansweredRequest::class),
            'typesWithApproval' => AppointmentType::where('is_active', true)->where('approval_policy', '<>', ApprovalPolicy::Never)->orderBy('name')->pluck('name'),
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
