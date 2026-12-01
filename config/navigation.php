<?php

/*
|--------------------------------------------------------------------------
| Sidebar navigation
|--------------------------------------------------------------------------
| Single source of truth for the admin sidebar. Each entry is either:
|   ['category' => 'Label']                         section heading
|   ['label', 'icon', 'route']                      link
|   ['label', 'icon', 'children' => [...]]          dropdown
|
| 'route' is a route name. Items whose route does not exist yet render as
| disabled placeholders, so the menu can list planned modules early.
| 'active' is an optional route pattern for highlighting (defaults to route).
| 'can' (optional) is a permission (App\Enums\Permission value); the item is hidden without it.
|
| 'clinic' is the clinic workspace menu, 'platform' the platform console menu.
*/

return [
    'clinic' => [
        ['category' => 'Main'],
        ['label' => 'Dashboard', 'icon' => 'ti ti-layout-dashboard', 'route' => 'dashboard'],
        ['label' => 'Inbox', 'icon' => 'ti ti-inbox', 'route' => 'inbox', 'can' => 'tasks.work'],

        ['category' => 'Clinical'],
        [
            'label' => 'Appointments',
            'icon' => 'ti ti-calendar-event',
            'children' => [
                ['label' => 'Calendar', 'route' => 'appointments.calendar', 'active' => 'appointments.calendar'],
                ['label' => "Today's Queue", 'route' => 'appointments.queue'],
                ['label' => 'Waitlist', 'route' => 'appointments.waitlist'],
            ],
        ],
        ['label' => 'Patients', 'icon' => 'ti ti-users', 'route' => 'patients.index', 'active' => 'patients.*', 'can' => 'patients.view'],
        ['label' => 'Encounters', 'icon' => 'ti ti-stethoscope', 'route' => 'encounters.index', 'active' => 'encounters.*'],

        ['category' => 'Billing'],
        ['label' => 'Claims', 'icon' => 'ti ti-file-invoice', 'route' => 'claims.index', 'active' => 'claims.*', 'can' => 'billing.view'],
        ['label' => 'Payments', 'icon' => 'ti ti-credit-card', 'route' => 'payments.index', 'active' => 'payments.*', 'can' => 'billing.view'],

        ['category' => 'Communication'],
        ['label' => 'AI Agent', 'icon' => 'ti ti-robot', 'route' => 'agent.conversations', 'active' => 'agent.*'],
        ['label' => 'Messages', 'icon' => 'ti ti-message-circle', 'route' => 'messages.index', 'active' => 'messages.*'],

        ['category' => 'Administration'],
        ['label' => 'Providers', 'icon' => 'ti ti-nurse', 'route' => 'providers.index', 'active' => 'providers.*', 'can' => 'staff.manage'],
        ['label' => 'Staff', 'icon' => 'ti ti-id-badge-2', 'route' => 'staff.index', 'active' => 'staff.*', 'can' => 'staff.manage'],
        ['label' => 'Schedules', 'icon' => 'ti ti-clock', 'route' => 'schedules.index', 'active' => 'schedules.*', 'can' => 'schedules.manage'],
        [
            'label' => 'Settings',
            'icon' => 'ti ti-settings',
            'can' => 'settings.manage',
            'children' => [
                ['label' => 'Clinic', 'route' => 'settings.clinic.edit', 'active' => 'settings.clinic.*'],
                ['label' => 'Locations', 'route' => 'settings.locations.index', 'active' => 'settings.locations.*'],
                ['label' => 'Visit types', 'route' => 'settings.visit-types.index', 'active' => 'settings.visit-types.*'],
                ['label' => 'Pulse safety', 'route' => 'settings.pulse-safety.index', 'active' => 'settings.pulse-safety.*'],
                ['label' => 'Lookup lists', 'route' => 'settings.constants.index', 'active' => 'settings.constants.*'],
            ],
        ],
    ],

    'platform' => [
        ['category' => 'Platform'],
        ['label' => 'Overview', 'icon' => 'ti ti-chart-line', 'route' => 'platform.dashboard'],
        ['label' => 'Clinics', 'icon' => 'ti ti-building-hospital', 'route' => 'platform.clinics.index', 'active' => 'platform.clinics.*'],
        ['label' => 'Plans', 'icon' => 'ti ti-receipt-2', 'route' => 'platform.plans.index', 'active' => 'platform.plans.*'],
    ],
];
