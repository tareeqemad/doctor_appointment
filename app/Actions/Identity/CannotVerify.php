<?php

namespace App\Actions\Identity;

use RuntimeException;

/** A code couldn't be sent or checked; `reason` is a stable code (no_phone, too_many_codes, no_code, code_locked). */
class CannotVerify extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
