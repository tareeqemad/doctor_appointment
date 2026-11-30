<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        // TODO: replace with real queries once the Appointments module exists.
        // Sample data only, so the layout can be reviewed with realistic content.
        return Inertia::render('Dashboard', [
            'today' => now()->format('l, F j'),
            'stats' => [
                ['label' => "Today's appointments", 'value' => 18, 'icon' => 'ti ti-calendar-event', 'color' => 'primary', 'hint' => '6 remaining'],
                ['label' => 'Checked in', 'value' => 4, 'icon' => 'ti ti-user-check', 'color' => 'success', 'hint' => 'Waiting room'],
                ['label' => 'Booked by AI agent', 'value' => 7, 'icon' => 'ti ti-robot', 'color' => 'purple', 'hint' => 'This week'],
                ['label' => 'No-shows', 'value' => 1, 'icon' => 'ti ti-user-x', 'color' => 'danger', 'hint' => 'Today'],
            ],
            'appointments' => [
                ['time' => '09:00 AM', 'patient' => 'Sample Patient A', 'mrn' => 'MRN-000123', 'type' => 'New patient', 'provider' => 'Dr. Provider One', 'status' => badge(AppointmentStatus::Completed)],
                ['time' => '09:30 AM', 'patient' => 'Sample Patient B', 'mrn' => 'MRN-000124', 'type' => 'Follow-up', 'provider' => 'Dr. Provider One', 'status' => badge(AppointmentStatus::CheckedIn)],
                ['time' => '10:00 AM', 'patient' => 'Sample Patient C', 'mrn' => 'MRN-000125', 'type' => 'Annual physical', 'provider' => 'Dr. Provider Two', 'status' => badge(AppointmentStatus::Confirmed)],
                ['time' => '10:15 AM', 'patient' => 'Sample Patient D', 'mrn' => 'MRN-000126', 'type' => 'Telehealth', 'provider' => 'Dr. Provider Two', 'status' => badge(AppointmentStatus::Pending)],
                ['time' => '11:00 AM', 'patient' => 'Sample Patient E', 'mrn' => 'MRN-000127', 'type' => 'Follow-up', 'provider' => 'Dr. Provider One', 'status' => badge(AppointmentStatus::NoShow)],
            ],
        ]);
    }
}
