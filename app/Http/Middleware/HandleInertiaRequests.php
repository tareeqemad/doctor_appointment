<?php

namespace App\Http\Middleware;

use App\Support\Settings\SettingsMap;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /** Blade shell (header, sidebar, footer) that every Vue page renders inside. */
    protected $rootView = 'app';

    /** Sign-in pages have no shell: a bare page (resources/views/guest.blade.php). */
    public function rootView(Request $request): string
    {
        return $request->routeIs('login*', 'password.*', 'two-factor.*', 'clinics.choose', 'booking.*', 'visit-link.*') ? 'guest' : $this->rootView;
    }

    /**
     * Props every page receives. Keep this small: it is sent with every response.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            // the Settings menu and search, on Settings pages only (what this person may open)
            'settingsNav' => fn () => $request->routeIs('settings.*') && $request->user() ? SettingsMap::forUser($request->user()) : null,
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
            ],
        ];
    }
}
