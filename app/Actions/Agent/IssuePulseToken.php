<?php

namespace App\Actions\Agent;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\ApiClient;
use Illuminate\Support\Str;

/**
 * A token for Pulse to call the API as the current clinic (Settings → Pulse, or `php artisan
 * pulse:token`). Returned once in plain text; only its hash is kept, so a lost token is replaced,
 * never shown again.
 */
class IssuePulseToken
{
    public const PREFIX = 'vst_';

    public function __construct(private RecordAuditEvent $recordAuditEvent) {}

    /** @return array{client: ApiClient, token: string} */
    public function handle(string $name): array
    {
        $token = self::PREFIX.Str::random(48);
        $client = ApiClient::create(['name' => $name, 'token_hash' => hash('sha256', $token), 'scopes' => ['agent']]);
        $this->recordAuditEvent->handle(AuditAction::Create, $client, ['fields' => ['name', 'scopes']]);

        return ['client' => $client, 'token' => $token];
    }
}
