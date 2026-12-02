<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Enums\PlatformAbility;
use App\Enums\TextingStatus;
use App\Models\ClinicMessagingAccount;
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
        return $request->routeIs('login*', 'password.*', 'two-factor.*', 'clinics.choose', 'booking.*', 'visit-link.*', 'times-link.*', 'forms-link.*') ? 'guest' : $this->rootView;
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
            // the clinic's texting paused (why): its admins see it on every page until it's back on
            'textingPaused' => fn () => $request->user() && tenant_id() !== null && ! $request->routeIs('platform.*', 'settings.texting*') && $request->user()->can(Permission::SettingsManage->value)   // the Texting page says it itself
                ? ClinicMessagingAccount::where('status', TextingStatus::Paused)->value('paused_reason')
                : null,
            // what platform staff may change, by their role (the routes check it too): buttons they can't use stay hidden
            'platformCan' => fn () => $request->routeIs('platform.*') && $request->user()
                ? collect(PlatformAbility::cases())->mapWithKeys(fn (PlatformAbility $ability) => [Str::after($ability->value, 'platform.') => Gate::allows($ability->value)])->all()
                : null,
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
                'temporary_password' => $request->session()->get('temporary_password'),   // platform support: shown once
            ],
        ];
    }
}
