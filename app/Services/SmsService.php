<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sends one text message. Only the 'log' driver exists until the clinic's SMS provider (with a BAA)
 * is chosen: it records that a text went to a number ending in 1234, never the words or the number.
 */
class SmsService
{
    /** @return string the provider's message id */
    public function send(string $toE164, string $body): string
    {
        return match (config('services.sms.driver')) {
            'log' => $this->log($toE164),
            default => throw new RuntimeException('Unknown SMS driver: '.config('services.sms.driver')),
        };
    }

    private function log(string $toE164): string
    {
        $id = 'log-'.Str::lower(Str::ulid());
        Log::info('SMS not sent (log driver)', ['to' => '…'.substr($toE164, -4), 'id' => $id]);

        return $id;
    }
}
