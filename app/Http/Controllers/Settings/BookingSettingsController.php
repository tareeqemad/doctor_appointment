<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SaveSettings;
use App\Enums\ApprovalPolicy;
use App\Enums\UnansweredRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\BookOnlineRequest;
use App\Http\Requests\Settings\UpdateBookingSettingsRequest;
use App\Models\AppointmentType;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

/** Settings → Booking & cancellations: when times start, the online booking link, visit requests, late cancellations. */
class BookingSettingsController extends Controller
{
    use RendersSettingsPage;

    private const LABELS = [
        'slot_step_minutes' => 'Booking times start every (min)',
        'approval_window_hours' => 'Requests wait up to (working hours)',
        'unanswered_request' => 'If no one answers',
        'returning_within_months' => 'Returning: seen within (months)',
        'returning_same_provider' => 'Returning: by the same provider',
        'crisis_pause_days' => 'No booking at once after a crisis (days)',
        'auto_approve_upcoming_limit' => 'Booked at once with fewer :visits ahead than',
        'online_request_limit' => 'Requests waiting per person (online)',
        'request_alert_phone' => 'Text when requests run out of time',
        'request_alert_minutes' => 'Raise requests before their deadline (min)',
        'late_cancel_hours' => 'Late within (hours)',
        'late_cancel_policy' => 'What applies',
        'follow_up_after_days' => 'Follow up after (days)',
        'follow_up_to_inbox' => 'Put them in the inbox each morning',
    ];

    public function show(): Response
    {
        return $this->settingsPage('settings/Booking', OrganizationSettings::current(), UpdateBookingSettingsRequest::FIELDS, self::LABELS, [
            'slotSteps' => OrganizationSettings::SLOT_STEPS,
            'approvalWindows' => OrganizationSettings::APPROVAL_WINDOWS,
            'unansweredChoices' => enum_options(UnansweredRequest::class),
            'returningWindows' => OrganizationSettings::RETURNING_WINDOWS,
            'crisisPauses' => OrganizationSettings::CRISIS_PAUSES,
            'followUpAfter' => OrganizationSettings::FOLLOW_UP_AFTER,
            'alertLeads' => OrganizationSettings::REQUEST_ALERT_LEADS,
            'peoplePerNumber' => BookOnlineRequest::PEOPLE_PER_NUMBER,
            'typesForNewPatients' => AppointmentType::where('is_active', true)->where('approval_policy', ApprovalPolicy::NewPatients)->orderBy('name')->pluck('name'),
            'typesWithApproval' => AppointmentType::where('is_active', true)->where('approval_policy', '<>', ApprovalPolicy::Never)->orderBy('name')->pluck('name'),
            'bookingUrl' => route('booking.show', Organization::current()->ulid),
            'onlineTypes' => AppointmentType::where('is_active', true)->where('can_patient_book', true)->orderBy('name')->pluck('name'),
        ]);
    }

    public function update(UpdateBookingSettingsRequest $request, SaveSettings $save): RedirectResponse
    {
        $save->handle(OrganizationSettings::current(), $request->values(), $request->input('version'));

        return back()->with('success', 'Booking settings saved. They apply from now on.');
    }
}
