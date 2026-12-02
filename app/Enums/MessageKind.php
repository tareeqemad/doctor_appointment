<?php

namespace App\Enums;

/**
 * Each message a client gets about a session, with the words Vistora suggests for it. The platform can
 * suggest others and a clinic can write its own (MessageWords); the link, its label and "Reply STOP"
 * are never part of the words: they're added to every message the same way.
 */
enum MessageKind: string
{
    case Booked = 'booked';
    case FirstBooked = 'first_booked';
    case Requested = 'requested';
    case Moved = 'moved';
    case Reminder = 'reminder';
    case Join = 'join';
    case Declined = 'declined';
    case MoveDeclined = 'move_declined';
    case CalledOff = 'called_off';
    case Cancelled = 'cancelled';
    case SeriesCancelled = 'series_cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Booked => 'Booked',
            self::FirstBooked => 'First :visit booked',
            self::Requested => 'Request received',
            self::Moved => 'Moved',
            self::Reminder => 'Reminder',
            self::Join => 'Starting soon (video)',
            self::Declined => 'Request declined',
            self::MoveDeclined => 'Move declined',
            self::CalledOff => 'Called off by the other person',
            self::Cancelled => 'Cancelled by the clinic',
            self::SeriesCancelled => 'Series cancelled by the clinic',
        };
    }

    /** When it goes out, in the clinic's words (:visit, :person). */
    public function sentWhen(): string
    {
        return match ($this) {
            self::Booked => 'A :visit is booked for someone seen before.',
            self::FirstBooked => "A new :person's first :visit is booked.",
            self::Requested => 'Someone asks for a time that needs your approval.',
            self::Moved => 'A :visit moves to another time.',
            self::Reminder => 'Before each :visit, as set in :Person texts.',
            self::Join => 'Ten minutes before a video :visit.',
            self::Declined => 'You turn down a request.',
            self::MoveDeclined => "You turn down a :person's move.",
            self::CalledOff => 'The contact cancels a :visit they share with others: told to the others.',
            self::Cancelled => 'You cancel a :visit, or withdraw one that was booked.',
            self::SeriesCancelled => 'You cancel a :visit and the rest of its series.',
        };
    }

    /** @return list<array{key: string, title: string}> how the messages are grouped on the wording pages, in the clinic's words */
    public static function groups(): array
    {
        return [
            ['key' => 'booking', 'title' => 'When it’s booked'],
            ['key' => 'before', 'title' => clinic_words('Before the :visit')],
            ['key' => 'changes', 'title' => 'Changes and cancellations'],
        ];
    }

    /** @return array{kind: string, label: string, sent_when: string, group: string} what every wording page says about it */
    public function row(): array
    {
        return ['kind' => $this->value, 'label' => clinic_words($this->label()), 'sent_when' => clinic_words($this->sentWhen()), 'group' => $this->group()];
    }

    /** @return 'booking'|'before'|'changes' where the clinic finds it */
    public function group(): string
    {
        return match ($this) {
            self::Booked, self::FirstBooked, self::Requested, self::Moved => 'booking',
            self::Reminder, self::Join => 'before',
            default => 'changes',
        };
    }

    /** @return array{subject: string, body: string} Vistora's own words, until the platform suggests others */
    public function builtIn(): array
    {
        [$subject, $body] = match ($this) {
            self::Booked => ['{visit} booked', 'You have {a_visit} {when} {with_provider}.'],
            self::FirstBooked => ['Your first {visit}', 'You have your first {visit} {when} {with_provider}. Your link has what to expect.'],
            self::Requested => ['Your request', "We got your request for {when} {with_provider}. We'll confirm it soon."],
            self::Moved => ['{visit} changed', 'Your {visit} {with_provider} is now {when}.'],
            self::Reminder => ['Reminder: {when}', 'A reminder of your {visit} {when} {with_provider}.'],
            self::Join => ['Starting soon', "Your {visit} {with_provider} starts at {time}. Join from your link when you're ready."],
            self::Declined => ['About your request', "We couldn't confirm the time you asked for ({when}). Please {call_us} and we'll find another."],
            self::MoveDeclined => ['Your {visit} stays as it was', "We couldn't change your {visit}, so it stays {when} {with_provider}. If that doesn't work, {call_us}."],
            self::CalledOff => ['{visit} cancelled', 'Your {visit} {when} {with_provider} is cancelled. If you have questions, {call_us}.'],
            self::Cancelled => ['{visit} cancelled', "We're sorry, we need to cancel your {visit} {when} {with_provider}. Please {call_us} and we'll find a new time."],
            self::SeriesCancelled => ['{visits} cancelled', "We're sorry, we need to cancel your {visits} from {when} on {with_provider}. Please {call_us} and we'll plan what's next."],
        };

        return compact('subject', 'body');
    }

    /** The one fact its words can't do without. */
    public function requiredToken(): string
    {
        return $this === self::Join ? 'time' : 'when';
    }

    /** What the link is for, said before it (the contact may change it; anyone else with them, confirm); null: no link. */
    public function actionLabel(bool $isContact): ?string
    {
        return match ($this) {
            self::Booked, self::FirstBooked, self::Moved => $isContact ? 'Details or changes' : 'Confirm',
            self::Reminder => $isContact ? 'Confirm or change' : 'Confirm',
            self::Requested => 'See or withdraw it',
            self::Join => 'Join',
            default => null,
        };
    }

    /** A first message from the clinic: it says how to stop them. */
    public function saysHowToOptOut(): bool
    {
        return in_array($this, [self::Booked, self::FirstBooked, self::Moved, self::Requested], true);
    }

    /** The video room can follow it (for a client who chose Detailed). */
    public function carriesVideo(): bool
    {
        return in_array($this, [self::Booked, self::FirstBooked, self::Moved, self::Reminder, self::Join], true);
    }
}
