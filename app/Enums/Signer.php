<?php

namespace App\Enums;

/** Who signed a form of a client under 18: they did, or their guardian did for them. */
enum Signer: string
{
    case Client = 'client';
    case Guardian = 'guardian';

    public function label(): string
    {
        return match ($this) {
            self::Client => 'The client',
            self::Guardian => 'Their guardian',
        };
    }
}
