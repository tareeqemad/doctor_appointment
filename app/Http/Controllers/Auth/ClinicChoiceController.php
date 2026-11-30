<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** For staff of more than one clinic: choose the clinic to work in (also the clinic switcher). */
class ClinicChoiceController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('auth/ChooseClinic', [
            'clinics' => $request->user()->clinics()->map(fn (object $clinic) => [
                'ulid' => $clinic->ulid,
                'name' => $clinic->name,
            ]),
        ]);
    }

    /** A full page load: the app has a different root view (the Blade shell) than this page. */
    public function store(Request $request, string $ulid): HttpResponse
    {
        $clinic = $request->user()->clinics()->firstWhere('ulid', $ulid);
        abort_if($clinic === null, 404);

        $request->session()->put('organization_id', $clinic->organization_id);

        return Inertia::location(route('dashboard'));
    }
}
