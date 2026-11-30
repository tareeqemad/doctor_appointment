<?php

namespace App\Enums;

/** What a patient agreed to. The agent checks these before it calls or texts. */
enum ConsentType: string
{
    case Sms = 'sms';
    case VoiceCalls = 'voice_calls';
    case CallRecording = 'call_recording';
    case AiCommunication = 'ai_communication';
    case PrivacyNotice = 'privacy_notice';
}
