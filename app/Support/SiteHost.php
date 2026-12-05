<?php

namespace App\Support;

/**
 * The public website, on the bare domain (SITE_URL, e.g. https://vistorahealth.com): what Vistora is,
 * for clinics deciding. Its host serves the site's own pages only; the app and the client pages keep
 * theirs (ClientHost). Unset (or the app's own host), there is no site, as in local development.
 */
final class SiteHost
{
    /** The site's pages, as $request->path() gives them. */
    public const PATHS = ['/'];

    /** @return ?string the site's host when it has one of its own (vistorahealth.com) */
    public static function domain(): ?string
    {
        $site = self::host(config('app.site_url'));

        return $site !== null && $site !== self::host(config('app.url')) ? $site : null;
    }

    private static function host(?string $url): ?string
    {
        return $url ? (parse_url($url, PHP_URL_HOST) ?: null) : null;
    }
}
