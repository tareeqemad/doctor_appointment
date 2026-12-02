<?php

namespace App\Http\Controllers\Platform;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform console → Security: sign-ins and two-step verification across every clinic, from the audit
 * trail. Who, when, from where and in which clinic; never what they opened.
 */
class SecurityController extends Controller
{
    private const DAYS = 7;

    private const EVENTS_SHOWN = 50;

    public function __invoke(): Response
    {
        $recent = AuditLog::whereIn('action', AuditAction::security())->where('occurred_at', '>=', now()->subDays(self::DAYS));
        $counts = (clone $recent)->groupBy('action')->selectRaw('action, count(*) AS n')->pluck('n', 'action');

        return Inertia::render('platform/Security', [
            'days' => self::DAYS,
            'totals' => collect(AuditAction::security())->map(fn (AuditAction $action) => ['label' => $action->label(), 'value' => (int) ($counts[$action->value] ?? 0), 'tone' => $action->color()])->values(),
            // a plain sign-in is common and fine: the list is what deserves a look
            'events' => (clone $recent)->where('action', '<>', AuditAction::Login)->with('user:id,email', 'organization:id,ulid,name')
                ->latest('occurred_at')->limit(self::EVENTS_SHOWN)->get()
                ->map(fn (AuditLog $event) => [
                    'id' => $event->id,
                    'what' => badge($event->action),
                    // the account, or the email typed at the sign-in (a wrong password or a lockout is no one's yet; it may be no account at all)
                    'who' => $event->user?->email ?? $event->changes['email'] ?? 'Unknown account',
                    'clinic' => $event->organization?->only('ulid', 'name'),
                    'from' => $event->ip_address,
                    'when' => $event->occurred_at->diffForHumans(),
                ]),
        ]);
    }
}
