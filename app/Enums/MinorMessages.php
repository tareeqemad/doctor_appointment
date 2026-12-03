<?php

namespace App\Enums;

/**
 * Who the clinic's messages about a client under 18 go to: their guardian, both, or the client alone
 * (a teen who consents to their own care, as some states allow). Each clinic sets a default for a
 * child and one for a teen (Settings → Client texts); a client's own choice comes first.
 */
enum MinorMessages: string
{
    case Guardian = 'guardian';
    case Both = 'both';
    case Client = 'client';

    public function label(): string
    {
        return match ($this) {
            self::Guardian => 'Their guardian',
            self::Both => 'Their guardian and them',
            self::Client => 'Them only',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Guardian => 'Reminders, changes and forms go to the guardian; the client gets none.',
            self::Both => 'Each message goes to the guardian and to the client.',
            self::Client => 'For a teen who consents to their own care: the guardian gets none.',
        };
    }

    public function reachesGuardian(): bool
    {
        return $this !== self::Client;
    }

    public function reachesClient(): bool
    {
        return $this !== self::Guardian;
    }

    /** @return list<array{value: string, label: string, description: string}> */
    public static function options(): array
    {
        return array_map(fn (self $who) => ['value' => $who->value, 'label' => $who->label(), 'description' => $who->description()], self::cases());
    }
}
