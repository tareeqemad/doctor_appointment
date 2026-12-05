<?php

namespace App\Http\Middleware;

use App\Support\ClientHost;
use App\Support\SiteHost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Each host serves only its own pages. The website's host (SiteHost) shows the site; anything else
 * opened there moves to the app. With a client host of its own (ClientHost), a client's address
 * opened on the app's host (an older link) moves to the client host, the staff app opened on the
 * client host moves back, and the client host's front door is the portal. Only page views move:
 * anything else on the wrong host is refused. Runs before routing, which knows only its own host's.
 */
class KeepHostsApart
{
    public function handle(Request $request, Closure $next): Response
    {
        if (SiteHost::domain() !== null && $request->getHost() === SiteHost::domain()) {
            return in_array($request->path(), SiteHost::PATHS, true) ? $next($request) : $this->moveTo('app.url', $request);
        }

        $domain = ClientHost::domain();
        if ($domain === null) {
            return $next($request);
        }
        $onClientHost = $request->getHost() === $domain;
        if ($onClientHost === ClientHost::isClientPath($request->path())) {
            return $next($request);
        }
        if ($onClientHost && $request->path() === '/' && $request->isMethodSafe()) {
            return redirect()->route('portal.home');
        }

        return $this->moveTo($onClientHost ? 'app.url' : 'app.client_url', $request);
    }

    /** The same address on the host that serves it (a page view), else refused. */
    private function moveTo(string $hostConfig, Request $request): Response
    {
        abort_unless($request->isMethodSafe(), 404);

        return redirect()->to(rtrim((string) config($hostConfig), '/').$request->getRequestUri(), 301);
    }
}
