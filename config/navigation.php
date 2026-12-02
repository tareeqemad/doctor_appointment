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
| Labels may say :person / :people (capitalised :People): the clinic's word (clinic_words()).
| 'count' (optional) names a sidebar badge from App\Support\WaitingWork::badges() ('inbox', 'notes').
| 'can' (optional) is a permission (App\Enums\Permission value); the item is hidden without it.
|
| 'clinic' is the clinic workspace menu, 'platform' the platform console menu.
*/

return [
    'clinic' => [
        ['category' => 'Main'],
        ['label' => 'Dashboard', 'icon' => 'ti ti-layout-dashboard', 'route' => 'dashboard'],
        ['label' => 'Inbox', 'icon' => 'ti ti-inbox', 'route' => 'inbox', 'can' => 'tasks.work', 'count' => 'inbox'],

        ['category' => 'Clinical'],
        [
            'label' => ':Visits',
            'icon' => 'ti ti-calendar-event',
            'children' => [
                ['label' => 'Calendar', 'route' => 'appointments.calendar', 'active' => 'appointments.calendar'],
                ['label' => "Today's Queue", 'route' => 'appointments.queue'],
                ['label' => 'Waitlist', 'route' => 'appointments.waitlist'],
            ],
        ],
        [
            'label' => ':People',
            'icon' => 'ti ti-users',
            'can' => 'patients.view',
            'children' => [
                ['label' => 'All :people', 'route' => 'patients.index', 'active' => ['patients.index', 'patients.show', 'patients.duplicates.*']],
                ['label' => 'Journey', 'route' => 'patients.journey'],
            ],
        ],
        ['label' => 'Notes', 'icon' => 'ti ti-notes', 'route' => 'notes.index', 'active' => 'notes.*', 'can' => 'notes.write', 'count' => 'notes'],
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
        ['label' => 'Time off', 'icon' => 'ti ti-beach', 'route' => 'time-off.index', 'active' => 'time-off.*', 'can' => 'schedules.manage'],
        // one entry: Settings has its own menu, search and home (App\Support\Settings\SettingsMap)
        ['label' => 'Settings', 'icon' => 'ti ti-settings', 'route' => 'settings.home', 'active' => 'settings.*', 'can' => 'settings.manage'],
    ],

    'platform' => [
        ['category' => 'Platform'],
        ['label' => 'Overview', 'icon' => 'ti ti-chart-line', 'route' => 'platform.dashboard'],
        ['label' => 'Clinics', 'icon' => 'ti ti-building-hospital', 'route' => 'platform.clinics.index', 'active' => 'platform.clinics.*'],
        ['label' => 'Plans', 'icon' => 'ti ti-receipt-2', 'route' => 'platform.plans.index', 'active' => 'platform.plans.*', 'can' => 'platform.billing'],
        ['label' => 'System health', 'icon' => 'ti ti-heart-rate-monitor', 'route' => 'platform.system', 'can' => 'platform.support'],
        ['label' => 'Security', 'icon' => 'ti ti-shield-lock', 'route' => 'platform.security', 'can' => 'platform.security'],
        ['label' => 'Message wording', 'icon' => 'ti ti-message-2', 'route' => 'platform.messages.index', 'can' => 'platform.messages'],
    ],
];
