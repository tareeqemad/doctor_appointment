<?php

namespace Tests\Unit;

use App\Enums\AppointmentStatus;
use PHPUnit\Framework\TestCase;

class AppointmentStatusTest extends TestCase
{
    public function test_every_status_has_a_label_and_color(): void
    {
        foreach (AppointmentStatus::cases() as $status) {
            $this->assertNotEmpty($status->label());
            $this->assertNotEmpty($status->color());
        }
    }

    public function test_only_active_statuses_block_a_time_slot(): void
    {
        $this->assertSame(
            [AppointmentStatus::Requested, AppointmentStatus::Pending, AppointmentStatus::Confirmed, AppointmentStatus::CheckedIn],
            AppointmentStatus::blocking(),
        );
    }
}
