<?php

namespace App\Enums;

/** What one part of a form is: text to read, or a question and the kind of answer it takes. */
enum FormFieldType: string
{
    case Text = 'text';
    case Short = 'short';
    case Long = 'long';
    case Choice = 'choice';
    case Choices = 'choices';
    case YesNo = 'yes_no';
    case Date = 'date';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Text to read',
            self::Short => 'Short answer',
            self::Long => 'Long answer',
            self::Choice => 'One choice',
            self::Choices => 'Any of several',
            self::YesNo => 'Yes or no',
            self::Date => 'Date',
        };
    }

    /** Text to read takes no answer. */
    public function isQuestion(): bool
    {
        return $this !== self::Text;
    }

    /** It offers a list to choose from. */
    public function hasOptions(): bool
    {
        return $this === self::Choice || $this === self::Choices;
    }
}
