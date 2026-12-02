<?php

namespace App\Enums;

/** How a progress note is laid out: the sections a therapist fills in. */
enum NoteFormat: string
{
    case Soap = 'soap';
    case Dap = 'dap';
    case Birp = 'birp';
    case Narrative = 'narrative';

    public function label(): string
    {
        return match ($this) {
            self::Soap => 'SOAP',
            self::Dap => 'DAP',
            self::Birp => 'BIRP',
            self::Narrative => 'Narrative',
        };
    }

    /**
     * Its sections, in order, each with a hint of what goes in it.
     *
     * @return array<string, array{label: string, hint: string}>
     */
    public function sections(): array
    {
        return match ($this) {
            self::Soap => [
                'subjective' => ['label' => 'Subjective', 'hint' => 'What the client reported: mood, concerns, events since last session, in their words.'],
                'objective' => ['label' => 'Objective', 'hint' => 'What you observed: affect, appearance, behavior, engagement; scores of any measures.'],
                'assessment' => ['label' => 'Assessment', 'hint' => 'Your clinical impression: progress toward goals, risk, what changed.'],
                'plan' => ['label' => 'Plan', 'hint' => 'Next steps: interventions, homework, next session, referrals.'],
            ],
            self::Dap => [
                'data' => ['label' => 'Data', 'hint' => 'What the client said and what you observed in session.'],
                'assessment' => ['label' => 'Assessment', 'hint' => 'Your interpretation: progress, risk, response to treatment.'],
                'plan' => ['label' => 'Plan', 'hint' => 'Next steps: interventions, homework, next session.'],
            ],
            self::Birp => [
                'behavior' => ['label' => 'Behavior', 'hint' => "The client's presentation and what they reported."],
                'intervention' => ['label' => 'Intervention', 'hint' => 'What you did: techniques, modalities, topics.'],
                'response' => ['label' => 'Response', 'hint' => 'How the client responded to the interventions.'],
                'plan' => ['label' => 'Plan', 'hint' => 'Next steps: homework, next session, referrals.'],
            ],
            self::Narrative => [
                'note' => ['label' => 'Note', 'hint' => 'The session in your own words.'],
            ],
        };
    }

    /** @return list<string> every section key of every format (a draft keeps them all until signed) */
    public static function allSectionKeys(): array
    {
        return array_values(array_unique(array_merge(...array_map(fn (self $format) => array_keys($format->sections()), self::cases()))));
    }

    /** @return list<array{value: string, label: string, sections: list<array{key: string, label: string, hint: string}>}> for the editor */
    public static function forEditor(): array
    {
        return array_map(fn (self $format) => [
            'value' => $format->value,
            'label' => $format->label(),
            'sections' => array_map(fn (string $key, array $section) => ['key' => $key, ...$section], array_keys($format->sections()), $format->sections()),
        ], self::cases());
    }
}
