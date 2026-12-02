<?php

namespace App\Models\Concerns;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A visit (or a time offered for one) at a location: its times as the people there read them.
 * Always a new value: the model's own timestamps are never changed by showing them.
 *
 * @property CarbonInterface $starts_at
 */
trait HappensAtALocation
{
    /** When it starts, on the location's clock. */
    public function localStart(): CarbonImmutable
    {
        return $this->inLocalTime($this->starts_at);
    }

    /** Any moment about this visit (signed, added, …) on the location's clock. */
    public function inLocalTime(CarbonInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone($this->location->timezone);
    }
}
