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
| 'can' (optional) is a permission/ability checked with @can.
*/

return [
    ['category' => 'Main'],
    ['label' => 'Dashboard', 'icon' => 'ti ti-layout-dashboard', 'route' => 'dashboard'],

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
    ['label' => 'Patients', 'icon' => 'ti ti-users', 'route' => 'patients.index', 'active' => 'patients.*'],
    ['label' => 'Encounters', 'icon' => 'ti ti-stethoscope', 'route' => 'encounters.index', 'active' => 'encounters.*'],

    ['category' => 'Billing'],
    ['label' => 'Claims', 'icon' => 'ti ti-file-invoice', 'route' => 'claims.index', 'active' => 'claims.*'],
    ['label' => 'Payments', 'icon' => 'ti ti-credit-card', 'route' => 'payments.index', 'active' => 'payments.*'],

    ['category' => 'Communication'],
    ['label' => 'AI Agent', 'icon' => 'ti ti-robot', 'route' => 'agent.conversations', 'active' => 'agent.*'],
    ['label' => 'Messages', 'icon' => 'ti ti-message-circle', 'route' => 'messages.index', 'active' => 'messages.*'],

    ['category' => 'Administration'],
    ['label' => 'Providers & Staff', 'icon' => 'ti ti-id-badge-2', 'route' => 'staff.index', 'active' => 'staff.*'],
    ['label' => 'Schedules', 'icon' => 'ti ti-clock', 'route' => 'schedules.index', 'active' => 'schedules.*'],
    [
        'label' => 'Settings',
        'icon' => 'ti ti-settings',
        'children' => [
            ['label' => 'Lookup lists', 'route' => 'settings.constants.index', 'active' => 'settings.constants.*'],
        ],
    ],
];
