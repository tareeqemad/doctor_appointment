<?php

namespace App\Enums;

/** Product features a plan can include (plan_features.feature). */
enum Feature: string
{
    case VoiceAgent = 'voice_agent';
    case SmsAgent = 'sms_agent';
    case WebBooking = 'web_booking';
    case DataImport = 'data_import';
    case ApiAccess = 'api_access';

    public function label(): string
    {
        return match ($this) {
            self::VoiceAgent => 'AI phone agent',
            self::SmsAgent => 'AI text agent',
            self::WebBooking => 'Online booking',
            self::DataImport => 'Data import',
            self::ApiAccess => 'API access',
        };
    }
}
