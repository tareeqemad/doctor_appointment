<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/** The public website's home (SiteHost): one page of HTML, no app, no sign-in. */
class SiteController extends Controller
{
    public function __invoke(): View
    {
        return view('site.home', [
            'signInUrl' => rtrim((string) config('app.url'), '/').'/login',
            'clientSignInUrl' => rtrim((string) (config('app.client_url') ?: config('app.url')), '/').'/portal/login',
            'demoUrl' => config('app.site_demo_url'),
        ]);
    }
}
