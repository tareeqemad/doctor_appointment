<?php

namespace App\Http\Middleware;

use App\Support\ClientHost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * With a client host of its own (ClientHost), each host serves only its own pages: a client's address
 * opened on the app's host (an older link) moves to the client host, the staff app opened on the client
 * host moves back, and the client host's front door is the portal. Anything but a page view is refused.
 */
class KeepClientHostApart
{
    public function handle(Request $request, Closure $next): Response
    {
        $domain = ClientHost::domain();
        if ($domain === null) {
            return $next($request);
        }
        $onClientHost = $request->getHost() === $domain;
        $isClientPath = ClientHost::isClientPath($request->path());
        if ($onClientHost === $isClientPath) {
            return $next($request);
        }
        if (! $request->isMethodSafe()) {
            abort(404);
        }
        if ($onClientHost && $request->path() === '/') {
            return redirect()->route('portal.home');
        }
        $base = rtrim((string) config($onClientHost ? 'app.url' : 'app.client_url'), '/');

        return redirect()->to($base.$request->getRequestUri(), 301);
    }
}
