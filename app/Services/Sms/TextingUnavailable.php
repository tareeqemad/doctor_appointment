<?php

namespace App\Services\Sms;

use RuntimeException;

/** The clinic's texting isn't on (not connected yet, or paused): nothing was sent. */
final class TextingUnavailable extends RuntimeException
{
    public function __construct()
    {
        parent::__construct("The clinic's texting isn't on.");
    }
}
