<?php

namespace App\View\Composers;

use App\Models\Organization;
use App\Models\User;
use App\Support\WaitingWork;
use Illuminate\View\View;

/**
 * What the app shell (header and sidebar) needs to know, worked out once per request:
 * who is signed in, where they are working (a clinic or the platform console) and as what.
 */
class ShellComposer
{
    /** @var array<int, array<string, mixed>> per request (keyed by the request object), so it's built once */
    private array $shellByRequest = [];

    public function compose(View $view): void
    {
        $view->with($this->shellByRequest[spl_object_id(request())] ??= $this->build());
    }

    /**
     * The sidebar's counts (Inbox, Notes) in a clinic; none in the platform console.
     *
     * @return array<string, array{count: int, urgent: bool}>
     */
    private static function badges(?User $user, ?Organization $clinic): array
    {
        return $user && $clinic ? app(WaitingWork::class)->badges() : [];
    }

    /** @return array<string, mixed> */
    private function build(): array
    {
        $user = auth()->user();
        $inPlatform = request()->routeIs('platform.*');
        $clinic = $inPlatform || tenant_id() === null ? null : Organization::find(tenant_id());

        return [
            'user' => $user,
            'inPlatform' => $inPlatform,
            'clinic' => $clinic,
            'homeRoute' => $inPlatform ? 'platform.dashboard' : 'dashboard',
            'workspaceName' => $inPlatform ? config('app.name') : $clinic?->name,
            'badges' => self::badges($user, $clinic),
            'canSwitchClinic' => ! $inPlatform && $user !== null && $user->clinics()->count() > 1,
            'roleLabel' => match (true) {
                $user === null => null,
                $inPlatform => $user->platformStaff?->role->label(),
                $clinic !== null => implode(', ', $user->roleNamesIn($clinic->id)),
                default => null,
            },
        ];
    }
}
