<?php

namespace App\Actions\Payments;

use App\Enums\ClientPaymentStatus;
use App\Models\Appointment;
use App\Models\ClientPayment;
use App\Models\ClinicPaymentAccount;
use App\Models\Patient;
use App\Models\PaymentCustomer;
use App\Services\Payments\StripeClient;
use App\Services\Payments\StripeError;
use Illuminate\Validation\ValidationException;

/**
 * Charges a client's saved card in the clinic's Stripe account, now, the client not present, and keeps
 * what Stripe answered. The payment is written first and its id is Stripe's idempotency key, so a
 * retry is never a second charge. What Stripe sees says "Session" and ids only: nothing clinical.
 */
class ChargeClient
{
    public function handle(Patient $client, PaymentCustomer $customer, int $amountCents, ?Appointment $session = null): ClientPayment
    {
        $account = ClinicPaymentAccount::first() ?? throw ValidationException::withMessages(['amount' => "Stripe isn't connected (Settings → Payments)."]);
        $payment = ClientPayment::create([
            'patient_id' => $client->id,
            'appointment_id' => $session?->id,
            'payment_customer_id' => $customer->id,
            'amount_cents' => $amountCents,
            'status' => ClientPaymentStatus::Processing,
            'card_brand' => $customer->card_brand,
            'card_last4' => $customer->card_last4,
        ]);

        try {
            $intent = StripeClient::for($account)->charge(
                $customer->provider_customer_id,
                $customer->payment_method_id,
                $amountCents,
                $session ? 'Session '.$session->localStart()->format('M j, Y') : 'Session',
                ['vistora_payment' => $payment->ulid],
                "vistora-{$payment->ulid}",
            );
            $payment->update(['provider_payment_id' => $intent['id'], 'status' => $intent['status'] === 'succeeded' ? ClientPaymentStatus::Succeeded : ClientPaymentStatus::Processing]);
        } catch (StripeError $error) {
            $payment->update([
                'provider_payment_id' => $error->paymentIntentId,
                'status' => $error->needsTheClient() ? ClientPaymentStatus::NeedsClient : ClientPaymentStatus::Failed,
                'failure_reason' => mb_substr($error->httpStatus === 0 ? "{$error->getMessage()} Check Stripe before charging again: it may have gone through." : $error->getMessage(), 0, 300),
            ]);
        }

        return $payment;
    }
}
