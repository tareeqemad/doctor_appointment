<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        // TODO: replace with real queries once the Appointments & Patients modules exist.
        // Sample data only, so the layout can be reviewed with realistic content.
        return view('dashboard.index', [
            'stats' => [
                ['label' => "Today's appointments", 'value' => 18, 'icon' => 'ti ti-calendar-event', 'color' => 'primary', 'hint' => '6 remaining'],
                ['label' => 'Checked in', 'value' => 4, 'icon' => 'ti ti-user-check', 'color' => 'success', 'hint' => 'Waiting room'],
                ['label' => 'Booked by AI agent', 'value' => 7, 'icon' => 'ti ti-robot', 'color' => 'purple', 'hint' => 'This week'],
                ['label' => 'No-shows', 'value' => 1, 'icon' => 'ti ti-user-x', 'color' => 'danger', 'hint' => 'Today'],
            ],
            'appointments' => [
                ['time' => '09:00 AM', 'patient' => 'Sample Patient A', 'mrn' => 'MRN-000123', 'type' => 'New patient', 'provider' => 'Dr. Provider One', 'status' => AppointmentStatus::Completed],
                ['time' => '09:30 AM', 'patient' => 'Sample Patient B', 'mrn' => 'MRN-000124', 'type' => 'Follow-up', 'provider' => 'Dr. Provider One', 'status' => AppointmentStatus::CheckedIn],
                ['time' => '10:00 AM', 'patient' => 'Sample Patient C', 'mrn' => 'MRN-000125', 'type' => 'Annual physical', 'provider' => 'Dr. Provider Two', 'status' => AppointmentStatus::Confirmed],
                ['time' => '10:15 AM', 'patient' => 'Sample Patient D', 'mrn' => 'MRN-000126', 'type' => 'Telehealth', 'provider' => 'Dr. Provider Two', 'status' => AppointmentStatus::Pending],
                ['time' => '11:00 AM', 'patient' => 'Sample Patient E', 'mrn' => 'MRN-000127', 'type' => 'Follow-up', 'provider' => 'Dr. Provider One', 'status' => AppointmentStatus::NoShow],
            ],
        ]);
    }
}
