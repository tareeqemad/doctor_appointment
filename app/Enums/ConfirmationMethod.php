<?php

namespace App\Enums;

enum ConfirmationMethod: string
{
    case Staff = 'staff';
    case SmsReply = 'sms_reply';
    case Link = 'link';
    case AgentCall = 'agent_call';
}
