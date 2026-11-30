<?php

/*
| General helpers, loaded by Composer ("autoload.files").
|
| Add a function here only when two or more places need it and Laravel has nothing
| for it already (str(), Arr::, data_get(), now(), Number::currency() ...).
*/

use App\Contracts\HasBadge;

if (! function_exists('badge')) {
    /**
     * A status enum as the props of <StatusBadge>.
     *
     * @return array{value: string, label: string, color: string}
     */
    function badge(HasBadge&BackedEnum $status): array
    {
        return ['value' => $status->value, 'label' => $status->label(), 'color' => $status->color()];
    }
}

if (! function_exists('enum_options')) {
    /**
     * Every case of an enum as <select> options.
     *
     * @param  class-string<BackedEnum>  $enum
     * @return list<array{value: string|int, label: string}>
     */
    function enum_options(string $enum): array
    {
        return array_map(
            fn (BackedEnum $case) => ['value' => $case->value, 'label' => method_exists($case, 'label') ? $case->label() : $case->name],
            $enum::cases(),
        );
    }
}

if (! function_exists('phone_format')) {
    /** "+15550101234" → "(555) 010-1234". Other numbers are returned as they are. */
    function phone_format(?string $number): ?string
    {
        if ($number && preg_match('/^\+1(\d{3})(\d{3})(\d{4})$/', $number, $parts)) {
            return "({$parts[1]}) {$parts[2]}-{$parts[3]}";
        }

        return $number;
    }
}
