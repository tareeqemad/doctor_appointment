<?php

namespace App\Enums;

/** People seen together: a couple, or a family (parents, children, siblings…). */
enum PatientGroupKind: string
{
    case Couple = 'couple';
    case Family = 'family';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** How many people besides the main contact: a couple is two people; a family up to eight. */
    public function mostOthers(): int
    {
        return $this === self::Couple ? 1 : 7;
    }

    /** What the person beside the main contact is called on screen. */
    public function othersLabel(): string
    {
        return $this === self::Couple ? 'Partner' : 'Family members';
    }

    /**
     * The kinds as the chart's form offers them.
     *
     * @return list<array{value: string, label: string, most: int, others: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $kind) => ['value' => $kind->value, 'label' => $kind->label(), 'most' => $kind->mostOthers(), 'others' => $kind->othersLabel()], self::cases());
    }
}
