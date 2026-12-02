<?php

namespace App\Http\Controllers\Patients;

use App\Actions\Payments\ChargeClient;
use App\Enums\ClientPaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\ChargeClientRequest;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/** Charges a client's saved card from their chart (billing.charge), in the clinic's own Stripe account. */
class ClientPaymentController extends Controller
{
    public function store(ChargeClientRequest $request, Patient $patient, ChargeClient $charge): RedirectResponse
    {
        $customer = $patient->chargeableCustomer();
        if ($customer === null) {
            throw ValidationException::withMessages(['amount' => 'No card is saved for them in your Stripe account.']);
        }

        $payment = $charge->handle($patient, $customer, $request->amountCents(), $request->session());
        $amount = '$'.number_format($payment->amount_cents / 100, 2);

        return match ($payment->status) {
            ClientPaymentStatus::Succeeded => back()->with('success', "Charged {$amount} to {$customer->card()}."),
            ClientPaymentStatus::Processing => back()->with('success', "{$amount} is processing: Stripe will settle it shortly."),
            default => back()->with('warning', "{$amount} didn't go through. {$payment->failure_reason}"),
        };
    }
}
