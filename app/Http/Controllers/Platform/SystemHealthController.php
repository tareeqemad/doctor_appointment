<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Support\Platform\SystemHealth;
use Inertia\Inertia;
use Inertia\Response;

/** Platform console → System health: whether the background parts work, and what failed. */
class SystemHealthController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('platform/System', SystemHealth::report());
    }
}
