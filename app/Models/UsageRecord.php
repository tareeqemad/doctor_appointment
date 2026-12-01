<?php

namespace App\Models;

use App\Enums\UsageMetric;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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
     * Totals per month and metric for the last $months months (oldest first, this month last), for one
     * clinic or all of them. Months without usage are 0.
     *
     * @return Collection<int, array{month: Carbon, values: array<string, int>}>
     */
    public static function monthlyTotals(int $months, ?int $organizationId = null): Collection
    {
        $firstMonth = now()->startOfMonth()->subMonths($months - 1);

        $totals = static::query()
            ->when($organizationId, fn ($query) => $query->where('organization_id', $organizationId))
            ->where('month_starts_on', '>=', $firstMonth->toDateString())
            ->selectRaw('metric, month_starts_on, SUM(quantity) AS quantity')
            ->groupBy('metric', 'month_starts_on')
            ->toBase()
            ->get();

        return collect(range(0, $months - 1))->map(function (int $offset) use ($firstMonth, $totals) {
            $month = $firstMonth->copy()->addMonths($offset);

            return [
                'month' => $month,
                'values' => collect(UsageMetric::cases())->mapWithKeys(fn (UsageMetric $metric) => [
                    $metric->value => (int) $totals->first(fn (object $row) => $row->metric === $metric->value && $row->month_starts_on === $month->toDateString())?->quantity,
                ])->all(),
            ];
        });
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
