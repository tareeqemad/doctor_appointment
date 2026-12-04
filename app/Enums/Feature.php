<?php

namespace App\Enums;

/**
 * The product's features, the same codes as the features table. A clinic has one when clinic_has() says so:
 * its own exception, else its plan (plan-gated features) and its specialties (specialty_features).
 */
enum Feature: string
{
    case VoiceAgent = 'voice_agent';
    case SmsAgent = 'sms_agent';
    case WebBooking = 'web_booking';
    case DataImport = 'data_import';
    case ApiAccess = 'api_access';
    case SeeingTogether = 'seeing_together';
    case ClientPortal = 'client_portal';

    /** Only a plan can include it (features.is_plan_gated); the others come with a specialty or for everyone. */
    public function isPlanGated(): bool
    {
        return ! in_array($this, [self::SeeingTogether, self::ClientPortal], true);
    }

    /** @return list<self> what the platform console offers when a plan is set up */
    public static function planGated(): array
    {
        return array_values(array_filter(self::cases(), fn (self $feature) => $feature->isPlanGated()));
    }

    public function label(): string
    {
        return match ($this) {
            self::VoiceAgent => 'AI phone agent',
            self::SmsAgent => 'AI text agent',
            self::WebBooking => 'Online booking',
            self::DataImport => 'Data import',
            self::ApiAccess => 'API access',
            self::SeeingTogether => 'Couples, families and groups',
            self::ClientPortal => 'Client portal',
        };
    }
}
