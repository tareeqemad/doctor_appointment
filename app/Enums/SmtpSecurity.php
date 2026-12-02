<?php

namespace App\Enums;

/** How a mail server encrypts the connection: from the start (port 465), or after hello (STARTTLS, port 587). */
enum SmtpSecurity: string
{
    case Ssl = 'ssl';

    case Tls = 'tls';

    public function label(): string
    {
        return match ($this) {
            self::Ssl => 'SSL/TLS',
            self::Tls => 'STARTTLS',
        };
    }

    /** The port it usually goes with. */
    public function port(): int
    {
        return match ($this) {
            self::Ssl => 465,
            self::Tls => 587,
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $security) => ['value' => $security->value, 'label' => $security->label()], self::cases());
    }
}
