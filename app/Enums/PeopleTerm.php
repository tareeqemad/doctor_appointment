<?php

namespace App\Enums;

/** What a clinic calls the people it sees: a therapy practice says client, a medical one patient. */
enum PeopleTerm: string
{
    case Patient = 'patient';
    case Client = 'client';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * The words for :person and :people in a screen's text (Laravel's replacements capitalise :Person / :People).
     *
     * @return array{person: string, people: string}
     */
    public function words(): array
    {
        return ['person' => $this->value, 'people' => $this->path()];
    }

    /** The first part of a clinic's addresses for its people: /clients/…, /patients/… (UseClinicPeopleWord). */
    public function path(): string
    {
        return "{$this->value}s";
    }

    /** @return list<string> every word a people address may start with */
    public static function paths(): array
    {
        return array_map(fn (self $term) => $term->path(), self::cases());
    }
}
