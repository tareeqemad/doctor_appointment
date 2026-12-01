<?php

namespace App\Enums;

/** Something about a call that says "check harder" (CallerRisk). None of them proves fraud on its own. */
enum RiskSignal: string
{
    case NumberNotOnChart = 'number_not_on_chart';
    case CallerIdUnverified = 'caller_id_unverified';
    case NumberUsedForOthers = 'number_used_for_others';
    case RecentWrongAnswers = 'recent_wrong_answers';

    public function label(): string
    {
        return match ($this) {
            self::NumberNotOnChart => 'Called from a number that is not on this chart',
            self::CallerIdUnverified => "The phone company couldn't confirm the caller's number",
            self::NumberUsedForOthers => 'The same number was verified as another patient today',
            self::RecentWrongAnswers => 'Wrong name or birth date from this number today',
        };
    }
}
