<?php

namespace App\Enums;

enum ToolCallStatus: string
{
    case Ok = 'ok';
    case Error = 'error';
    case Denied = 'denied';
}
