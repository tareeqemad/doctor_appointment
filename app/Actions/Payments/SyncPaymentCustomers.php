<?php

namespace App\Actions\Payments;

use App\Models\ClinicPaymentAccount;
use App\Models\Patient;
use App\Models\PatientEmail;
use App\Models\PatientPhone;
use App\Models\PaymentCustomer;
use App\Services\Payments\StripeClient;
use App\Support\BlindIndex;

/**
 * Reads every customer in the clinic's Stripe account and the card each saved, a hundred at a time,
 * and links each to the client they are: by email, else by phone, and only when exactly one client
 * has it (two clients with one email is for a person to decide). A link someone made or a customer
 * set aside is kept. A card that changed in Stripe is updated here.
 */
class SyncPaymentCustomers
{
    /** @return array{customers: int, matched: int, unmatched: int} */
    public function handle(ClinicPaymentAccount $account): array
    {
        $stripe = StripeClient::for($account);
        $after = null;

        do {
            $page = $stripe->customers($after);
            foreach ($page['customers'] as $customer) {
                $this->keep($customer, $account->organization_id);
            }
            $after = $page['next'];
        } while ($after !== null);

        $account->update(['synced_at' => now()]);

        return [
            'customers' => PaymentCustomer::count(),
            'matched' => PaymentCustomer::whereNotNull('patient_id')->count(),
            'unmatched' => PaymentCustomer::unmatched()->count(),
        ];
    }

    /** @param  array{id: string, name: ?string, email: ?string, phone: ?string, card: ?array{id: string, brand: ?string, last4: string, exp_month: ?int, exp_year: ?int}}  $customer */
    private function keep(array $customer, int $organizationId): void
    {
        $kept = PaymentCustomer::firstOrNew(['provider_customer_id' => $customer['id']]);
        $kept->fill([
            'name' => $customer['name'],
            'email' => $customer['email'],
            'payment_method_id' => $customer['card']['id'] ?? null,
            'card_brand' => $customer['card']['brand'] ?? null,
            'card_last4' => $customer['card']['last4'] ?? null,
            'card_exp_month' => $customer['card']['exp_month'] ?? null,
            'card_exp_year' => $customer['card']['exp_year'] ?? null,
            'synced_at' => now(),
        ]);
        if ($kept->patient_id === null && ! $kept->is_ignored) {
            $kept->patient_id = $this->clientFor($customer['email'], $customer['phone'], $organizationId);
        }
        $kept->save();
    }

    /** The one client with this email (else this phone); null when none, or more than one, has it. */
    private function clientFor(?string $email, ?string $phone, int $organizationId): ?int
    {
        $only = fn ($ids) => $ids->unique()->count() === 1 ? $ids->first() : null;

        if ($email) {
            $byEmail = PatientEmail::where('email_hash', BlindIndex::email($email, $organizationId))->pluck('patient_id');
            if ($byEmail->isNotEmpty()) {
                return $only(Patient::whereIn('id', $byEmail)->pluck('id'));
            }
        }
        if ($phone && strlen(BlindIndex::normalizePhone($phone)) >= 11) {
            return $only(PatientPhone::where('number_hash', BlindIndex::phone(BlindIndex::normalizePhone($phone), $organizationId))->pluck('patient_id'));
        }

        return null;
    }
}
