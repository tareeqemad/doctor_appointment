<?php

namespace App\Enums;

/** What a clinic calls a booked time: a medical clinic says visit, a therapy practice session. */
enum VisitTerm: string
{
    case Visit = 'visit';
    case Session = 'session';
    case Appointment = 'appointment';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * The words for :visit, :visits and :a_visit in a screen's text (capitalised as :Visit, :A_visit…):
     * "an appointment", "a session".
     *
     * @return array{visit: string, visits: string, a_visit: string}
     */
    public function words(): array
    {
        return ['visit' => $this->value, 'visits' => "{$this->value}s", 'a_visit' => ($this === self::Appointment ? 'an ' : 'a ').$this->value];
    }
}
