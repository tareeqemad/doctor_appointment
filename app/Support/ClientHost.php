<?php

namespace App\Support;

/**
 * Where clients open what is theirs: the portal, the booking page and the private links in their texts
 * and emails. On its own host (CLIENT_URL, e.g. https://my.vistorahealth.com) a client's sign-in and the
 * staff app's never share a cookie, and nothing on a client page runs where a clinician is signed in.
 * Unset (or the app's own host), both live on the app's host, as in local development.
 */
final class ClientHost
{
    /** The first part of every client address: /portal, /book/{clinic}, /v/{token}, /f/{token}, /t/{token}. */
    public const PREFIXES = ['portal', 'book', 'v', 'f', 't'];

    /** @return ?string the client host when it is its own (my.vistorahealth.com); null when it is the app's */
    public static function domain(): ?string
    {
        $client = self::host(config('app.client_url'));

        return $client !== null && $client !== self::host(config('app.url')) ? $client : null;
    }

    /** Whether a path (as $request->path() gives it, without the leading slash) is a client's. */
    public static function isClientPath(string $path): bool
    {
        return in_array(explode('/', trim($path, '/'))[0], self::PREFIXES, true);
    }

    private static function host(?string $url): ?string
    {
        return $url ? (parse_url($url, PHP_URL_HOST) ?: null) : null;
    }
}
