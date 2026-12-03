<?php

namespace App\Http\Controllers\Patients;

use App\Actions\Payments\ChargeClient;
use App\Enums\PatientPaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\ChargeClientRequest;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/** Charges a client's saved card from their chart (billing.charge), in the clinic's own Stripe account. */
class PatientPaymentController extends Controller
{
    public function store(ChargeClientRequest $request, Patient $patient, ChargeClient $charge): RedirectResponse
    {
        $customer = $patient->cardOnFile() ?? throw ValidationException::withMessages(['amount' => 'No card is saved for them in your Stripe account.']);

        $payment = $charge->handle($patient, $customer, $request->amountCents(), $request->appointment());
        $amount = money($payment->amount_cents);

        return match ($payment->status) {
            PatientPaymentStatus::Succeeded => back()->with('success', "Charged {$amount} to {$customer->card()}."),
            PatientPaymentStatus::Processing => back()->with('success', "{$amount} is processing: Stripe will settle it shortly."),
            default => back()->with('warning', "{$amount} didn't go through. {$payment->failure_reason}"),
        };
    }
}
