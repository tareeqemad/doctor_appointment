<?php

namespace App\Actions\Agent;

use App\Models\ApiIdempotencyKey;

/**
 * Idempotency keys are kept a day (EnforceIdempotency): after that a retry is a new request, and the
 * stored answers (encrypted) of the current clinic are deleted.
 */
class PruneIdempotencyKeys
{
    /** @return int keys deleted */
    public function handle(): int
    {
        return ApiIdempotencyKey::where('expires_at', '<=', now())->delete();
    }
}
