<?php

namespace App\Support\Patients;

use App\Actions\Payments\CheckPayments;
use App\Enums\StripeChargeState;
use App\Enums\StripePermission;
use App\Models\Organization;
use App\Models\OrganizationPaymentAccount;
use App\Models\Patient;
use App\Models\PatientPayment;
use App\Models\PaymentCustomer;
use App\Services\Payments\StripeClient;
use App\Services\Payments\StripeError;
use Carbon\CarbonImmutable;

/**
 * A client's whole payment history in the clinic's own Stripe account, read from Stripe when the chart
 * asks for it: every charge on every Stripe customer linked to them, however it was made (from
 * Vistora, an invoice, a payment link, by hand in Stripe), what was refunded, what is disputed. A
 * charge made from Vistora also says which session it paid for and who charged it. Nothing of it is
 * stored: Stripe is where it lives. While the clinic's key may not read charges, Stripe isn't asked
 * (`needs_permission`); a refusal for that reason is kept on the account (CheckPayments).
 */
final class StripeHistory
{
    /** Charges read per customer, at most (five pages). */
    public const MOST = 500;

    /**
     * @return array{error: ?string, needs_permission: bool, summary: ?array{paid_cents: int, refunded_cents: int, payments: int, since: ?string, disputed: int, is_partial: bool}, payments: list<array<string, mixed>>}
     */
    public static function for(Patient $patient, OrganizationPaymentAccount $account): array
    {
        if ($account->lacks(StripePermission::Charges)) {
            return self::nothing(needsPermission: true);
        }
        $customerIds = PaymentCustomer::where('patient_id', $patient->id)->pluck('external_customer_id');
        if ($customerIds->isEmpty()) {
            return self::nothing();
        }

        try {
            $stripe = StripeClient::for($account);
            $perCustomer = $customerIds->map(fn (string $id) => $stripe->charges($id, self::MOST));
        } catch (StripeError $error) {
            if ($error->httpStatus !== 403) {
                return [...self::nothing(), 'error' => $error->getMessage()];
            }
            app(CheckPayments::class)->lacking($account, StripePermission::Charges);   // the key lost it since the last check

            return self::nothing(needsPermission: true);
        }

        $charges = $perCustomer->flatten(1)->sortByDesc('created')->values();
        $fromVistora = PatientPayment::with('appointment.location', 'createdBy:id,name')
            ->where('patient_id', $patient->id)
            ->whereIn('external_payment_id', $charges->pluck('payment_intent')->filter()->unique()->values())
            ->get()->keyBy('external_payment_id');
        $timezone = Organization::current()->timezone;
        $date = fn (int $timestamp) => CarbonImmutable::createFromTimestamp($timestamp, $timezone)->format('M j, Y');
        $paid = $charges->where('status', 'succeeded');

        return [
            'error' => null,
            'needs_permission' => false,
            'summary' => [
                'paid_cents' => (int) $paid->sum('amount_cents') - (int) $paid->sum('refunded_cents'),
                'refunded_cents' => (int) $paid->sum('refunded_cents'),
                'payments' => $paid->count(),
                'since' => $paid->isEmpty() ? null : $date($paid->min('created')),
                'disputed' => $charges->where('disputed', true)->count(),
                'is_partial' => $perCustomer->contains(fn (array $list) => count($list) >= self::MOST),   // the oldest left out
            ],
            'payments' => $charges->map(function (array $charge) use ($fromVistora, $date) {
                $ours = $charge['payment_intent'] ? $fromVistora->get($charge['payment_intent']) : null;

                return [
                    'id' => $charge['id'],
                    'amount_cents' => $charge['amount_cents'],
                    'refunded_cents' => $charge['refunded_cents'],
                    'state' => badge(StripeChargeState::of($charge)),
                    'date' => $date($charge['created']),
                    'what' => $ours?->appointment ? 'For the '.$ours->appointment->localStart()->format('M j').' '.clinic_words(':visit') : $charge['description'],
                    'card' => $charge['card'] ? PaymentCustomer::cardLabel($charge['card']['brand'], $charge['card']['last4']) : null,
                    'by' => $ours ? 'Charged in Vistora'.($ours->createdBy ? ' by '.$ours->createdBy->name : '') : 'In Stripe',
                    'failure' => $charge['failure'],
                    'receipt_url' => $charge['receipt_url'],
                ];
            })->all(),
        ];
    }

    /** @return array{error: null, needs_permission: bool, summary: null, payments: list<never>} */
    private static function nothing(bool $needsPermission = false): array
    {
        return ['error' => null, 'needs_permission' => $needsPermission, 'summary' => null, 'payments' => []];
    }
}
