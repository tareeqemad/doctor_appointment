<?php

namespace App\Http\Middleware;

use App\Enums\ConnectionStatus;
use App\Enums\Permission;
use App\Enums\PlatformAbility;
use App\Models\OrganizationEmailAccount;
use App\Models\OrganizationMessagingAccount;
use App\Support\Auth\ScreenLock;
use App\Support\Settings\SettingsMap;
use App\Support\WaitingWork;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /** Blade shell (header, sidebar, footer) that every Vue page renders inside. */
    protected $rootView = 'app';

    /** Pages before the app (sign-in) and those a patient opens from a text or the booking link have no shell: a bare page (resources/views/guest.blade.php). */
    public function rootView(Request $request): string
    {
        return $request->routeIs('login*', 'password.*', 'two-factor.*', 'clinics.choose', 'screen.locked', 'booking.*', 'visit-link.*', 'times-link.*', 'forms-link.*') ? 'guest' : $this->rootView;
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
            // the sidebar counts, refreshed on every visit (resources/js/shell.js puts them in the Blade menu)
            'waiting' => fn () => $request->user() && tenant_id() !== null && ! $request->routeIs('platform.*') ? app(WaitingWork::class)->badges() : null,
            // the clinic's word for the people it sees, and whether record numbers show (useWords.js)
            'display' => fn () => $request->user() && tenant_id() !== null && ! $request->routeIs('platform.*') ? app('clinic.display') : null,
            // the clinic's own accounts that paused (texting, email), why: its admins see them on every page until they're back on
            'connectionsPaused' => fn () => $request->user() && tenant_id() !== null && ! $request->routeIs('platform.*') && $request->user()->can(Permission::SettingsManage->value)
                ? $this->connectionsPaused($request)
                : [],
            // what platform staff may change, by their role (the routes check it too): buttons they can't use stay hidden
            'platformCan' => fn () => $request->routeIs('platform.*') && $request->user()
                ? collect(PlatformAbility::cases())->mapWithKeys(fn (PlatformAbility $ability) => [Str::after($ability->value, 'platform.') => Gate::allows($ability->value)])->all()
                : null,
            // inside the app: who is signed in and after how many idle minutes the screen locks (components/auth/ScreenLock.vue)
            'screenLock' => fn () => $request->user() && $this->rootView($request) === $this->rootView
                ? ['minutes' => ScreenLock::idleMinutes(), 'name' => $request->user()->name, 'email' => $request->user()->email]
                : null,
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
                'temporary_password' => $request->session()->get('temporary_password'),   // platform support: shown once
            ],
        ];
    }

    /**
     * Each of the clinic's own accounts that paused, with why and what clients get meanwhile; not on
     * its own settings page, which says it itself.
     *
     * @return list<array{what: string, icon: string, why: string, meanwhile: string, href: string}>
     */
    private function connectionsPaused(Request $request): array
    {
        $paused = [];
        if (! $request->routeIs('settings.texting*') && ($why = OrganizationMessagingAccount::where('status', ConnectionStatus::Paused)->value('paused_reason'))) {
            $paused[] = ['what' => 'Texting is paused.', 'icon' => 'ti-message-off', 'why' => $why, 'meanwhile' => clinic_words(':People get email or a call meanwhile.'), 'href' => route('settings.texting')];
        }
        if (! $request->routeIs('settings.email*') && ($why = OrganizationEmailAccount::where('status', ConnectionStatus::Paused)->value('paused_reason'))) {
            $paused[] = ['what' => 'Email is paused.', 'icon' => 'ti-mail-off', 'why' => $why, 'meanwhile' => clinic_words(':People get texts or a call meanwhile.'), 'href' => route('settings.email')];
        }

        return $paused;
    }
}
