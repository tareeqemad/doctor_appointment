<?php

namespace App\Models;

use App\Enums\UsageMetric;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** How much of a metered item (AI minutes, SMS) a clinic used in one month. */
class UsageRecord extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'metric' => UsageMetric::class,
            'month_starts_on' => 'date',
        ];
    }

    /**
     * Add to this month's count (one row per clinic, metric and month).
     * Called by the agent when a call ends or a text is sent.
     */
    public static function add(UsageMetric $metric, int $quantity, ?int $organizationId = null): void
    {
        static::query()->upsert(
            [[
                'organization_id' => $organizationId ?? tenant_id(),
                'metric' => $metric->value,
                'month_starts_on' => now()->startOfMonth()->toDateString(),
                'quantity' => $quantity,
            ]],
            ['organization_id', 'metric', 'month_starts_on'],
            ['quantity' => DB::raw('usage_records.quantity + excluded.quantity')],
        );
    }
}
