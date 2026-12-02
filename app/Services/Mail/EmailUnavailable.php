<?php

namespace App\Services\Mail;

use RuntimeException;

/** The clinic's own mailbox is paused: nothing was sent (and nothing goes from Vistora in its place). */
final class EmailUnavailable extends RuntimeException
{
    public function __construct(?string $why = null)
    {
        parent::__construct("The clinic's email is paused".($why ? ": {$why}" : '.'));
    }
}
