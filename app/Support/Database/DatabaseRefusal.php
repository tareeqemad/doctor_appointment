<?php

namespace App\Support\Database;

use Illuminate\Database\QueryException;
use Throwable;

/**
 * The database said no: a rule it keeps (a check, a reference, an overlap, a locked row) refused a change
 * the code didn't stop first. A package function refuses with a sentence for a person and an ERRCODE
 * (docs/CONVENTIONS.md §3a-db); that sentence is shown as it is. Any other refusal gets a general
 * sentence, so no SQL ever reaches a screen. Turned into a 409 (API) or an error toast (screens) in
 * bootstrap/app.php.
 */
final class DatabaseRefusal
{
    /** SQLSTATE => the sentence when the refusal doesn't come from a package function. */
    private const GENERAL = [
        '23514' => 'That change breaks one of the clinic\'s rules.',
        '23503' => 'That points at something that isn\'t there, or isn\'t this clinic\'s.',
        '23505' => 'That already exists.',
        '23P01' => 'That time is already taken.',
        '23001' => 'That is in use, so it can\'t change.',
    ];

    private function __construct(public readonly string $sqlState, public readonly string $message) {}

    /** The refusal behind an error, or null when the error is not the database saying no. */
    public static function from(Throwable $error): ?self
    {
        if (! $error instanceof QueryException || ! array_key_exists((string) $error->getCode(), self::GENERAL)) {
            return null;
        }

        $sqlState = (string) $error->getCode();
        $text = (string) ($error->getPrevious()?->errorInfo[2] ?? '');
        $fromPackage = preg_match('/PL\/pgSQL function [a-z]+_pkg\./', $text) && preg_match('/ERROR:\s+(.+)/', $text, $sentence);

        return new self($sqlState, $fromPackage ? trim($sentence[1]) : self::GENERAL[$sqlState]);
    }
}
