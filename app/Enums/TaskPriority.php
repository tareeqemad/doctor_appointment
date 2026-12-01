<?php

namespace App\Enums;

enum TaskPriority: string
{
    case Stat = 'stat';
    case High = 'high';
    case Normal = 'normal';
    case Low = 'low';

    public function label(): string
    {
        return match ($this) {
            self::Stat => 'Urgent now',
            self::High => 'Today',
            self::Normal => 'Normal',
            self::Low => 'Low',
        };
    }
}
