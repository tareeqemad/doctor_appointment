<?php

namespace App\Actions\Notes;

use App\Enums\NoteFormat;
use App\Models\Appointment;
use App\Services\Pulse\PulseModel;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A draft of a progress note, written by the model from the provider's own summary of the session,
 * laid out in the note's format. Only that summary goes (no chart, no recording), with the client's
 * name taken out first; the model rewrites, it adds nothing. The provider reviews and signs.
 * The account behind the key has a BAA with Anthropic, and its data isn't used for training.
 */
class DraftNote
{
    /** Longest summary sent. */
    public const SUMMARY_MAX = 4000;

    private const INSTRUCTIONS = <<<'TXT'
        You help a licensed therapist write a progress note. They give you their own brief notes from a session; you lay them out in the note format they chose.
        Rules:
        - Use only what is in their notes. Never add symptoms, diagnoses, quotes, history, interventions, scores or risk statements they didn't write.
        - If their notes say nothing for a section, write "Not addressed in this session." for it.
        - Safety: if their notes mention risk (suicidal or homicidal thoughts, self-harm, abuse), state it exactly as they wrote it, without softening or adding to it.
        - Clinical, concise, past tense, third person ("the client"). No names: write "the client".
        - Write plain sentences; no headings, no bullet symbols.
        TXT;

    public function __construct(private PulseModel $model) {}

    /**
     * @return array<string, string> section => text, for every section of the format
     *
     * @throws ValidationException when the model can't draft it
     */
    public function handle(Appointment $visit, NoteFormat $format, string $summary): array
    {
        $sections = $format->sections();
        $schema = [
            'type' => 'object',
            'properties' => collect($sections)->map(fn (array $section) => ['type' => 'string', 'description' => $section['hint']])->all(),
            'required' => array_keys($sections),
            'additionalProperties' => false,
        ];
        $guide = collect($sections)->map(fn (array $section, string $key) => "- {$key} ({$section['label']}): {$section['hint']}")->implode("\n");

        $draft = $this->model->decide(
            [['type' => 'text', 'text' => self::INSTRUCTIONS]],
            "Format: {$format->label()}\nSections:\n{$guide}\n\nThe therapist's notes from the session:\n".$this->withoutName($visit, $summary),
            $schema,
            maxTokens: 4000,
            effort: 'medium',
        );
        if ($draft === null) {
            throw ValidationException::withMessages(['summary' => "The draft couldn't be written. Write the note yourself, or try again."]);
        }

        return collect($sections)->map(fn (array $section, string $key) => trim((string) ($draft[$key] ?? '')))->all();
    }

    /** The client's names out of the text, whatever the provider typed. */
    private function withoutName(Appointment $visit, string $summary): string
    {
        $client = $visit->patient;
        $names = collect([$client->first_name, $client->last_name, $client->preferred_name, $client->middle_name])->filter(fn (?string $name) => mb_strlen((string) $name) > 1);

        return $names->reduce(fn (string $text, string $name) => preg_replace('/\b'.preg_quote($name, '/').'\b/iu', 'the client', $text), Str::limit($summary, self::SUMMARY_MAX, ''));
    }
}
