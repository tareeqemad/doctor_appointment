<?php

namespace App\Support\Messaging;

use App\Enums\MessageKind;
use App\Enums\MessagePrivacy;
use App\Enums\VisitTerm;
use App\Enums\WordingStatus;
use App\Models\MessageWording;
use App\Models\PlatformMessageWording;
use Illuminate\Support\Collection;

/**
 * The words of each client message, and how a session's facts fill them in.
 *
 * Whose words: the clinic's own (MessageWording), else the platform's latest suggestion
 * (PlatformMessageWording), else Vistora's built-in ones (MessageKind::builtIn). A suggestion the platform
 * changes reaches every clinic that kept it at once; a clinic with its own words keeps them and is told.
 *
 * Privacy is never the words' to decide: a fact the client's MessagePrivacy keeps out fills in as
 * nothing ({with_provider} when discreet), "appointment" stands in for the clinic's {visit}, and the
 * greeting and the video room come only at Detailed, added here. Each fact fills in as a whole phrase
 * ({a_visit}: "an appointment"; {call_us}: "call us at …", or "call us" with no number), so one version
 * reads right at every level with no rewriting; the link and "Reply STOP" follow in PatientNotice.
 */
final class MessageWords
{
    /** What words can say, for the editor: {token} => [its name, what it fills in as]. */
    public const TOKENS = [
        'when' => ['Day and time', 'Tue, Mar 2 at 9:00 AM, in their own time zone'],
        'time' => ['Time', '9:00 AM'],
        'visit' => [':Visit', 'Your word for it; "appointment" when discreet'],
        'a_visit' => [':A_visit', 'The same with "a" or "an": "an appointment", "a session"'],
        'visits' => [':Visits', 'The same, plural'],
        'with_provider' => ['With whom', '"with Dana Hart"; left out when discreet'],
        'call_us' => ['Call us', '"call us at (801) 555-0100"; "call us" where the location has no number'],
        'clinic_phone' => ['Phone', "The location's number"],
    ];

    /** Made-up facts the examples and previews are filled in with. */
    public const SAMPLE = ['when' => 'Tue, Mar 2 at 9:00 AM', 'time' => '9:00 AM', 'provider' => 'Dana Hart', 'first_name' => 'Jordan', 'video' => 'https://zoom.us/j/123', 'phone' => '(801) 555-0100'];

    /** The name the platform's previews start with: no clinic yet. */
    public const SAMPLE_CLINIC = 'Your clinic';

    /**
     * The GSM-7 alphabet a text is sent in when it can be (160 characters a part); one character outside
     * it and the whole text goes as Unicode (70). The extension characters count twice.
     */
    private const GSM = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    private const GSM_EXTENSION = "^{}\\[~]|€\f";

    /**
     * Each kind's words for a clinic (null: the platform's, as a clinic that kept them would send them):
     * its own, if it wrote them, and the suggestion beside them. Two queries.
     *
     * @return Collection<string, array{kind: MessageKind, subject: string, body: string, own: ?MessageWording, suggested: array{subject: string, body: string, version: int, by: ?string, at: ?\DateTimeInterface}}>
     */
    public static function all(?int $organizationId): Collection
    {
        $own = $organizationId === null ? collect() : MessageWording::with('updatedBy:id,name')->where('organization_id', $organizationId)->get()->keyBy(fn (MessageWording $words) => $words->kind->value);
        $suggested = self::suggestions();

        return collect(MessageKind::cases())->mapWithKeys(function (MessageKind $kind) use ($own, $suggested) {
            $mine = $own->get($kind->value);
            $suggestion = $suggested[$kind->value];

            return [$kind->value => [
                'kind' => $kind,
                'subject' => $mine->subject ?? $suggestion['subject'],
                'body' => $mine->body ?? $suggestion['body'],
                'own' => $mine,
                'suggested' => $suggestion,
            ]];
        });
    }

    /** @param  array{own: ?MessageWording, suggested: array{version: int}}  $words  one of all() */
    public static function status(array $words): WordingStatus
    {
        return match (true) {
            $words['own'] === null => WordingStatus::Suggested,
            $words['own']->based_on_version < $words['suggested']['version'] => WordingStatus::SuggestionChanged,
            default => WordingStatus::Own,
        };
    }

    /** @param  array{subject: string, body: string}  $words  the words someone started from, to tell whether they changed meanwhile */
    public static function fingerprint(array $words): string
    {
        return hash('sha256', "{$words['subject']}\n{$words['body']}");
    }

    /** @return list<array{token: string, label: string, hint: string}> the facts the editor offers, in the clinic's words */
    public static function tokens(): array
    {
        return collect(self::TOKENS)->map(fn (array $about, string $token) => ['token' => "{{$token}}", 'label' => clinic_words($about[0]), 'hint' => clinic_words($about[1])])->values()->all();
    }

    /** @return array{subject: string, body: string} what a clinic sends for this kind */
    public static function for(MessageKind $kind, int $organizationId): array
    {
        $own = MessageWording::where('organization_id', $organizationId)->where('kind', $kind)->first(['subject', 'body']);

        return $own?->only('subject', 'body') ?? array_intersect_key(self::suggestions()[$kind->value], array_flip(['subject', 'body']));
    }

    /**
     * What the platform suggests for each kind: its latest version, or the built-in words (version 0).
     *
     * @return array<string, array{subject: string, body: string, version: int, by: ?string, at: ?\DateTimeInterface}>
     */
    public static function suggestions(): array
    {
        $latest = PlatformMessageWording::latestVersions()->with('createdBy:id,name')->get()->keyBy(fn (PlatformMessageWording $words) => $words->kind->value);

        return collect(MessageKind::cases())->mapWithKeys(fn (MessageKind $kind) => [$kind->value => ($words = $latest->get($kind->value))
            ? ['subject' => $words->subject, 'body' => $words->body, 'version' => $words->version, 'by' => $words->createdBy?->name, 'at' => $words->created_at]
            : [...$kind->builtIn(), 'version' => 0, 'by' => null, 'at' => null],
        ])->all();
    }

    /**
     * The message's subject and words for one person, at their privacy level.
     *
     * @param  array{subject: string, body: string}  $words
     * @param  array{when: string, time: string, provider: string, first_name: string, video: ?string, phone: ?string, visit: string, a_visit: string, visits: string}  $facts
     * @return array{subject: string, body: string}
     */
    public static function compose(MessageKind $kind, array $words, MessagePrivacy $privacy, array $facts): array
    {
        $body = self::fill($words['body'], $privacy, $facts);
        if ($privacy === MessagePrivacy::Detailed) {   // a greeting of its own: the words stay as written
            $body = "Hi {$facts['first_name']}. {$body}".($kind->carriesVideo() && $facts['video'] ? " Video: {$facts['video']}" : '');
        }

        return ['subject' => self::fill($words['subject'], $privacy, $facts), 'body' => $body];
    }

    /** Words with the facts filled in; a fact left out ({with_provider} when discreet) leaves no gap behind. */
    private static function fill(string $words, MessagePrivacy $privacy, array $facts): string
    {
        $visit = $privacy === MessagePrivacy::Discreet ? VisitTerm::Appointment->words() : ['visit' => $facts['visit'], 'a_visit' => $facts['a_visit'], 'visits' => $facts['visits']];
        $values = collect([
            'when' => $facts['when'],
            'time' => $facts['time'],
            'visit' => $visit['visit'],
            'a_visit' => $visit['a_visit'],
            'visits' => $visit['visits'],
            'with_provider' => $privacy->namesProvider() ? "with {$facts['provider']}" : '',
            'call_us' => $facts['phone'] ? "call us at {$facts['phone']}" : 'call us',
            'clinic_phone' => $facts['phone'] ?: 'the clinic',
        ]);
        // {call_us} as written, {Call_us} to start a sentence: as the app's own words do (:visit, :Visit)
        $text = strtr($words, $values->mapWithKeys(fn (string $value, string $token) => ["{{$token}}" => $value, '{'.ucfirst($token).'}' => ucfirst($value)])->all());

        return ucfirst(trim(preg_replace(['/\s+/', '/\s+([.,!?;:)])/'], [' ', '$1'], $text)));
    }

    /**
     * What's wrong with words someone wrote, in plain language (none: they can be saved).
     *
     * @return list<string>
     */
    public static function problems(MessageKind $kind, string $subject, string $body): array
    {
        $problems = [];
        preg_match_all('/\{([^{}]*)\}/', "{$subject} {$body}", $tokens);
        foreach (array_unique(array_diff(array_map('lcfirst', $tokens[1]), array_keys(self::TOKENS))) as $unknown) {
            $problems[] = "{{$unknown}} isn't something a message can fill in.";
        }
        if (preg_match('/[{}]/', preg_replace('/\{[^{}]*\}/', '', "{$subject} {$body}"))) {
            $problems[] = 'A { or } is left over: a fact is written {like_this}.';
        }
        if (str_contains("{$subject} {$body}", '}{')) {
            $problems[] = 'Put a space between two facts: {when} {with_provider}.';
        }
        if (! str_contains($body, "{{$kind->requiredToken()}}")) {
            $problems[] = "The message needs {{$kind->requiredToken()}}: it's what the message is about.";
        }
        if (preg_match('#https?://|www\.#i', "{$subject} {$body}")) {
            $problems[] = 'Leave links out: every message ends with its own private link.';
        }

        return $problems;
    }

    /**
     * How a text is billed: its parts (160 characters each, 153 once split; with any character outside
     * the GSM alphabet, 70 and 67) and the characters that made it Unicode.
     *
     * @return array{characters: int, parts: int, unicode: list<string>}
     */
    public static function segments(string $text): array
    {
        $characters = mb_str_split($text);
        $unicode = array_values(array_unique(array_filter($characters, fn (string $c) => ! str_contains(self::GSM.self::GSM_EXTENSION, $c))));

        if ($unicode !== []) {
            $length = intdiv(strlen(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')), 2);
            [$single, $multi] = [70, 67];
        } else {
            $length = count($characters) + count(array_filter($characters, fn (string $c) => str_contains(self::GSM_EXTENSION, $c)));
            [$single, $multi] = [160, 153];
        }

        return ['characters' => $length, 'parts' => $length <= $single ? 1 : (int) ceil($length / $multi), 'unicode' => $unicode];
    }

    /**
     * The words as a client at each level would get them, from made-up facts: the editor's preview and
     * the examples in Settings.
     *
     * @param  array{subject: string, body: string}  $words
     * @return list<array{level: string, label: string, text: string, subject: string, segments: array{characters: int, parts: int, unicode: list<string>}}>
     */
    public static function preview(MessageKind $kind, array $words, string $clinicName): array
    {
        $realLink = route('visit-link.show', str_repeat('x', 40));

        return collect(MessagePrivacy::cases())->map(function (MessagePrivacy $privacy) use ($kind, $words, $clinicName, $realLink) {
            $composed = self::compose($kind, $words, $privacy, self::sampleFacts());

            return [
                'level' => $privacy->value,
                'label' => $privacy->label(),
                'text' => self::asText($kind, $composed, $clinicName, '[link]'),
                'subject' => "{$clinicName}: {$composed['subject']}",
                'segments' => self::segments(self::asText($kind, $composed, $clinicName, $realLink)),   // counted with a link as long as a real one
            ];
        })->all();
    }

    /** One text as a client at this level would get it, from made-up facts. */
    public static function sample(MessageKind $kind, MessagePrivacy $privacy, array $words, string $clinicName): string
    {
        return self::asText($kind, self::compose($kind, $words, $privacy, self::sampleFacts()), $clinicName, '[link]');
    }

    /** @param  array{subject: string, body: string}  $composed */
    private static function asText(MessageKind $kind, array $composed, string $clinicName, string $link): string
    {
        $action = $kind->actionLabel(isContact: true);

        return (new PatientNotice(clinic: $clinicName, subject: $composed['subject'], body: $composed['body'], actionLabel: $action, actionUrl: $action ? $link : null, withOptOut: $kind->saysHowToOptOut()))->text();
    }

    /** @return array{when: string, time: string, provider: string, first_name: string, video: ?string, phone: ?string, visit: string, a_visit: string, visits: string} */
    private static function sampleFacts(): array
    {
        return [...self::SAMPLE, 'visit' => clinic_words(':visit'), 'a_visit' => clinic_words(':a_visit'), 'visits' => clinic_words(':visits')];
    }
}
