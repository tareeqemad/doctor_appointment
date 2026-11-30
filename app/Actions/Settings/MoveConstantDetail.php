<?php

namespace App\Actions\Settings;

use App\Models\ConstantDetail;
use Illuminate\Support\Facades\DB;

/** Moves a value one place up or down in its list, then renumbers the list 10, 20, 30 … */
class MoveConstantDetail
{
    public function handle(ConstantDetail $detail, string $direction): void
    {
        DB::transaction(function () use ($detail, $direction) {
            $values = ConstantDetail::of($detail->constant->code)->lockForUpdate()->get()->values();
            $from = $values->search(fn (ConstantDetail $value) => $value->is($detail));
            $to = $direction === 'up' ? $from - 1 : $from + 1;

            if ($to < 0 || $to >= $values->count()) {
                return;
            }

            [$values[$from], $values[$to]] = [$values[$to], $values[$from]];

            $values->each(fn (ConstantDetail $value, int $index) => $value->update(['sort_order' => ($index + 1) * 10]));
        });
    }
}
