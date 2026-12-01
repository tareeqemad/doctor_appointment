<?php

namespace App\Services\Pulse;

use RuntimeException;

/** A tool call Pulse may not make, or one that can't be done; Pulse gets the code and says the message its own way. */
class ToolDenied extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
