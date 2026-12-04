<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolvePortalClinic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A client of several clinics picks the one to open; a client none opens to (access turned off) is told so. */
class ClinicController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $clinics = $request->user('portal')->clinics();
        if ($clinics->isEmpty()) {
            return to_route('portal.none');
        }

        return Inertia::render('portal/Clinics', [
            'clinics' => $clinics->map(fn (object $clinic) => ['ulid' => $clinic->ulid, 'name' => $clinic->name])->values(),
        ]);
    }

    public function store(Request $request, string $clinic): RedirectResponse
    {
        $chosen = $request->user('portal')->clinics()->firstWhere('ulid', $clinic);
        abort_if($chosen === null, 404);
        $request->session()->put(ResolvePortalClinic::SESSION_KEY, $chosen->patient_access_grant_id);

        return to_route('portal.home');
    }

    /** Signed in, but no clinic opens to the account any more. */
    public function none(Request $request): Response|RedirectResponse
    {
        if ($request->user('portal')->clinics()->isNotEmpty()) {
            return to_route('portal.home');
        }

        return Inertia::render('portal/NoClinic');
    }
}
