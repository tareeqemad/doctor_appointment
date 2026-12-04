<?php

namespace App\Actions\Billing;

use App\Enums\SuperbillStatus;
use App\Models\Superbill;

/**
 * Voids a superbill, with the reason: it stays in the chart's history (and in the client's portal, marked
 * voided, if it was shared), and its sessions are free for a new one.
 */
class VoidSuperbill
{
    public function handle(Superbill $superbill, string $reason): Superbill
    {
        if ($superbill->status === SuperbillStatus::Voided) {
            return $superbill;
        }

        $superbill->update([
            'status' => SuperbillStatus::Voided,
            'voided_at' => now(),
            'void_reason' => $reason,
            'voided_by_user_id' => auth()->id(),
        ]);

        return $superbill;
    }
}
