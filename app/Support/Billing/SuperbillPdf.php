<?php

namespace App\Support\Billing;

use App\Enums\SuperbillStatus;
use App\Models\Superbill;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * Draws a superbill as a one-page US Letter PDF from its snapshot (never from the chart, which may have
 * changed since), in its layout and the version it was issued with. A voided one says so across the page.
 */
class SuperbillPdf
{
    public function download(Superbill $superbill): Response
    {
        return Pdf::loadView("superbills.{$superbill->layout}", [
            'superbill' => $superbill->snapshot,
            'number' => $superbill->number(),
            'issuedOn' => $superbill->created_at->setTimezone($superbill->organization->timezone)->format('m/d/Y'),
            'voided' => $superbill->status === SuperbillStatus::Voided,
            'version' => $superbill->layout_version,
        ])->setPaper('letter')->setOption('isFontSubsettingEnabled', true)->download("superbill-{$superbill->number()}.pdf");
    }
}
