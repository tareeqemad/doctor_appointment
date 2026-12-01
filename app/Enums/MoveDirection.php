<?php

namespace App\Enums;

/** Which way a value moves in an ordered list. */
enum MoveDirection: string
{
    case Up = 'up';
    case Down = 'down';

    /** -1 for up, +1 for down: the change in position. */
    public function step(): int
    {
        return $this === self::Up ? -1 : 1;
    }
}
