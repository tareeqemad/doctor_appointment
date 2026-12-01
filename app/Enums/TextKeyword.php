<?php

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * The words a patient texts to stop, restart or ask about the clinic's texts (US carrier rules,
 * CTIA). Only a text that is just the word counts: "Stop." yes, "can't stop by Monday" no.
 */
enum TextKeyword: string
{
    case Stop = 'stop';
    case Start = 'start';
    case Help = 'help';

    /** @return list<string> every word that means this, the first one the one to tell patients */
    public function words(): array
    {
        return match ($this) {
            self::Stop => ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'REVOKE', 'OPTOUT'],
            self::Start => ['START', 'UNSTOP'],
            self::Help => ['HELP', 'INFO'],
        };
    }

    /** The keyword a text is, if it is just one (two words at most: "opt out"); else null. */
    public static function in(string $text): ?self
    {
        $letters = preg_replace('/[^A-Z]/', '', Str::upper($text)) ?? '';
        if ($letters === '' || count(preg_split('/\s+/', trim($text)) ?: []) > 2) {
            return null;
        }

        return collect(self::cases())->first(fn (self $keyword) => in_array($letters, $keyword->words(), true));
    }
}
