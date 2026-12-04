<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Enums\SuperbillStatus;
use App\Http\Controllers\Controller;
use App\Models\OrganizationSettings;
use App\Models\PatientAccessGrant;
use App\Models\Superbill;
use App\Support\Billing\SuperbillPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/**
 * The documents a clinic put in a client's portal: their superbills, once staff (or the monthly run)
 * shared them. Their own chart only (the grant the 'portal' middleware found); a superbill not shared
 * yet is not there.
 */
class DocumentController extends Controller
{
    /** A client has a few a year: enough to cover several years without a page to turn. */
    private const SHOWN = 60;

    public function index(Request $request): Response
    {
        $grant = self::grant($request);

        return Inertia::render('portal/Documents', [
            'clinic' => OrganizationSettings::current()->messageName(),
            'documents' => self::shared($grant)->latest('id')->limit(self::SHOWN)->get()->map(fn (Superbill $superbill) => [
                'ulid' => $superbill->ulid,
                'name' => "Superbill {$superbill->number()}",
                'period' => $superbill->starts_on->format('M j').' – '.$superbill->ends_on->format('M j, Y'),
                'total_cents' => $superbill->total_fee_cents,
                'is_voided' => $superbill->status === SuperbillStatus::Voided,
            ]),
        ]);
    }

    /** The same PDF staff download, from what it froze when issued. */
    public function pdf(Request $request, string $superbill, SuperbillPdf $pdf, RecordAuditEvent $recordAuditEvent): FileResponse
    {
        $document = self::shared(self::grant($request))->where('ulid', $superbill)->firstOrFail();
        $recordAuditEvent->handle(AuditAction::Export, $document);

        return $pdf->download($document);
    }

    private static function grant(Request $request): PatientAccessGrant
    {
        return $request->attributes->get('portal_grant');
    }

    /** @return Builder<Superbill> */
    private static function shared(PatientAccessGrant $grant): Builder
    {
        return Superbill::query()->where('patient_id', $grant->patient_id)->whereNotNull('shared_at');
    }
}
