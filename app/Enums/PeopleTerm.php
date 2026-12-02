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
        return ['person' => $this->value, 'people' => "{$this->value}s"];
    }
}
