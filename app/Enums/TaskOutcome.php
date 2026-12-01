<?php

namespace App\Enums;

/** How one try at reaching the person went (task_attempts). */
enum TaskOutcome: string
{
    case Booked = 'booked';
    case Resolved = 'resolved';
    case NoAnswer = 'no_answer';
    case LeftVoicemail = 'left_voicemail';

    public function label(): string
    {
        return match ($this) {
            self::Booked => 'Booked',
            self::Resolved => 'Sorted out',
            self::NoAnswer => 'No answer',
            self::LeftVoicemail => 'Left a voicemail',
        };
    }

    /** The person was reached and it's settled: the task closes. */
    public function closesTask(): bool
    {
        return in_array($this, [self::Booked, self::Resolved], true);
    }
}
