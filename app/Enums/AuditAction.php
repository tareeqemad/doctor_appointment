<?php

namespace App\Enums;

enum AuditAction: string
{
    case View = 'view';
    case Search = 'search';
    case Create = 'create';
    case Update = 'update';
    case Delete = 'delete';
    case Export = 'export';
    case Login = 'login';
    case LoginFailed = 'login_failed';
    case Lockout = 'lockout';
}
