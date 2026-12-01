<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Auth\CompleteSignIn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\TwoFactorChallengeRequest;
use App\Services\TwoFactorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** After a right password, for accounts with two-step verification: ask for the code. */
class TwoFactorChallengeController extends Controller
{
    public function create(Request $request, TwoFactorService $twoFactor): HttpResponse
    {
        if ($twoFactor->pending($request) === null) {
            return to_route('login');
        }

        return Inertia::render('auth/TwoFactorChallenge', ['trustDays' => TwoFactorService::TRUST_DAYS])->toResponse($request);
    }

    public function store(TwoFactorChallengeRequest $request, TwoFactorService $twoFactor, CompleteSignIn $completeSignIn, RecordAuditEvent $recordAuditEvent): HttpResponse
    {
        $pending = $twoFactor->pending($request);

        if ($pending === null) {
            return to_route('login')->with('error', 'That took too long. Please sign in again.');
        }

        $user = $request->verifiedUser($pending['user'], $twoFactor, $recordAuditEvent);
        $twoFactor->forgetPending($request);

        if ($request->boolean('trust')) {
            Cookie::queue($twoFactor->trustCookie($user));
        }

        return $completeSignIn->handle($request, $user, $pending['remember']);
    }
}
