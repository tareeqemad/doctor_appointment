<?php

namespace App\Enums;

/** What is metered each month per clinic (usage_records.metric). */
enum UsageMetric: string
{
    case AiMinutes = 'ai_minutes';
    case SmsSegments = 'sms_segments';

    /** What Vistora pays per unit, in cents (config services.usage_costs), or null when it isn't set. */
    public function costCents(): ?float
    {
        $cost = config("services.usage_costs.{$this->value}");

        return is_numeric($cost) ? (float) $cost : null;
    }

    public function label(): string
    {
        return match ($this) {
            self::AiMinutes => 'AI call minutes',
            self::SmsSegments => 'SMS messages',
        };
    }
}
