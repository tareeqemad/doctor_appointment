<?php

namespace App\Contracts;

/**
 * An enum that can be shown as a coloured status badge: badge($enum) on the server, <StatusBadge> in Vue.
 */
interface HasBadge
{
    /** Human-readable label. */
    public function label(): string;

    /** Tone used for the badge colour: primary | success | info | warning | danger | secondary | purple. */
    public function color(): string;
}
