<?php

namespace App\Enums;

/** People seen together: a couple, or a family (parents, children, siblings…). */
enum ClientGroupKind: string
{
    case Couple = 'couple';
    case Family = 'family';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
