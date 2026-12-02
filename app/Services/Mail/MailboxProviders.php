<?php

namespace App\Services\Mail;

use Illuminate\Support\Str;

/**
 * Which provider an email address is at (config/mailboxes.php), so connecting it asks for little
 * more than its password: an address at the provider's own domain is a free account (no BAA); one
 * at the clinic's domain is told by the domain's mail servers (MX). One we don't know gets a guess
 * at its server, to change as needed.
 *
 * @phpstan-type Provider array{key: ?string, name: string, free: bool, smtp: ?array{host: string, port: int, security: string}, sign_in: ?string, app_password: ?string, baa: string, baa_how: ?string}
 */
class MailboxProviders
{
    /** @return Provider */
    public function forAddress(string $address): array
    {
        $domain = Str::lower(Str::afterLast($address, '@'));
        $providers = config('mailboxes.providers');

        foreach ($providers as $key => $provider) {
            if (in_array($domain, $provider['domains'] ?? [], true)) {
                return $this->described($key, $provider, free: true);
            }
        }

        $servers = $this->mailServers($domain);
        foreach ($providers as $key => $provider) {
            foreach ($servers as $server) {
                foreach ($provider['mx'] as $ending) {
                    if ($server === $ending || str_ends_with($server, ".{$ending}")) {
                        return $this->described($key, $provider, free: false);
                    }
                }
            }
        }

        return $this->unknown($domain);
    }

    /**
     * A provider as kept with the mailbox (its key), or one we don't know (null).
     *
     * @return Provider
     */
    public function byKey(?string $key, string $address): array
    {
        $provider = $key === null ? null : config("mailboxes.providers.{$key}");
        $isFree = $provider !== null && in_array(Str::lower(Str::afterLast($address, '@')), $provider['domains'] ?? [], true);

        return $provider === null ? $this->unknown(Str::afterLast($address, '@')) : $this->described($key, $provider, free: $isFree);
    }

    /**
     * The domain's mail servers, lowercase, without the final dot; none when it has no MX records
     * or DNS doesn't answer.
     *
     * @return list<string>
     */
    protected function mailServers(string $domain): array
    {
        $records = @dns_get_record($domain, DNS_MX) ?: [];

        return array_values(array_map(fn (array $record) => rtrim(Str::lower($record['target']), '.'), $records));
    }

    /** @return Provider a guess at its server: most hosting (cPanel and the like) sends from mail.{domain} */
    private function unknown(string $domain): array
    {
        return [
            'key' => null,
            'name' => 'your email provider',
            'free' => false,
            'smtp' => ['host' => "mail.{$domain}", 'port' => 465, 'security' => 'ssl'],
            'sign_in' => null,
            'app_password' => null,
            'baa' => 'ask',
            'baa_how' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $provider
     * @return Provider
     */
    private function described(string $key, array $provider, bool $free): array
    {
        return [
            'key' => $key,
            'name' => $free ? $provider['free_name'] : $provider['name'],
            'free' => $free,
            'smtp' => $provider['smtp'],
            'sign_in' => $provider['sign_in'] ?? null,
            'app_password' => $provider['app_password'] ?? null,
            'baa' => $free ? 'none' : $provider['baa'],
            'baa_how' => $free ? null : ($provider['baa_how'] ?? null),
        ];
    }
}
