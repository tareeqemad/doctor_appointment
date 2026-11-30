<?php

namespace App\Enums;

/** What is metered each month per clinic (usage_records.metric). */
enum UsageMetric: string
{
    case AiMinutes = 'ai_minutes';
    case SmsSegments = 'sms_segments';

    public function label(): string
    {
        return match ($this) {
            self::AiMinutes => 'AI call minutes',
            self::SmsSegments => 'SMS messages',
        };
    }
}
