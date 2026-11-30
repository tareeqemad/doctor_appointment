<?php

namespace App\Enums;

enum TaskPriority: string
{
    case Stat = 'stat';
    case High = 'high';
    case Normal = 'normal';
    case Low = 'low';
}
