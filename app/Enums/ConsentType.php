<?php

namespace App\Enums;

/** What a patient agreed to. The agent checks these before it calls or texts. */
enum ConsentType: string
{
    case Sms = 'sms';
    case Email = 'email';
    case VoiceCalls = 'voice_calls';
    case CallRecording = 'call_recording';
    case AiCommunication = 'ai_communication';
    case PrivacyNotice = 'privacy_notice';

    public function label(): string
    {
        return match ($this) {
            self::Sms => 'Texts',
            self::Email => 'Emails',
            self::VoiceCalls => 'Calls',
            self::CallRecording => 'Call recording',
            self::AiCommunication => 'Talking with Pulse',
            self::PrivacyNotice => 'Privacy notice',
        };
    }
}
