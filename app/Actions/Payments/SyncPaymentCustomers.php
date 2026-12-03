<?php

namespace App\Actions\Payments;

use App\Models\OrganizationPaymentAccount;
use App\Models\PatientEmail;
use App\Models\PatientPhone;
use App\Models\PaymentCustomer;
use App\Services\Payments\StripeClient;
use App\Support\BlindIndex;
use Illuminate\Support\Collection;

/**
 * Reads every customer in the clinic's Stripe account and the card each saved, a hundred at a time,
 * and links each to the client they are: by email, else by phone, and only when exactly one client on
 * file (not a merged chart) has it; two clients with one email is for a person to decide. A link
 * someone made, or a customer set aside, is kept. A card that changed in Stripe is updated here.
 * A page of customers is a few queries, whatever its size.
 */
class SyncPaymentCustomers
{
    public function handle(OrganizationPaymentAccount $account): void
    {
        $stripe = StripeClient::for($account);
        $after = null;

        do {
            $page = $stripe->customers($after);
            $this->keep(collect($page['customers']), $account->organization_id);
            $after = $page['next'];
        } while ($after !== null);

        $account->update(['synced_at' => now()]);
    }

    /** @param  Collection<int, array{id: string, name: ?string, email: ?string, phone: ?string, card: ?array{id: string, brand: ?string, last4: string, exp_month: ?int, exp_year: ?int}}>  $customers */
    private function keep(Collection $customers, int $organizationId): void
    {
        $emailHash = fn (array $customer) => $customer['email'] ? BlindIndex::email($customer['email'], $organizationId) : null;
        $phoneHash = fn (array $customer) => $customer['phone'] && strlen($phone = BlindIndex::normalizePhone($customer['phone'])) >= 11 ? BlindIndex::phone($phone, $organizationId) : null;

        $kept = PaymentCustomer::whereIn('external_customer_id', $customers->pluck('id'))->get()->keyBy('external_customer_id');
        $byEmail = self::clientsBy(PatientEmail::class, 'email_hash', $customers->map($emailHash)->filter());
        $byPhone = self::clientsBy(PatientPhone::class, 'number_hash', $customers->map($phoneHash)->filter());

        foreach ($customers as $customer) {
            $row = $kept->get($customer['id']) ?? new PaymentCustomer(['external_customer_id' => $customer['id']]);
            $row->fill([
                'name' => $customer['name'],
                'email' => $customer['email'],
                'external_payment_method_id' => $customer['card']['id'] ?? null,
                'card_brand' => $customer['card']['brand'] ?? null,
                'card_last4' => $customer['card']['last4'] ?? null,
                'card_exp_month' => $customer['card']['exp_month'] ?? null,
                'card_exp_year' => $customer['card']['exp_year'] ?? null,
                'synced_at' => now(),
            ]);
            if ($row->patient_id === null && ! $row->is_ignored) {
                // the email decides when a client has it; else the phone; else no one
                $clients = $byEmail->get($emailHash($customer)) ?? $byPhone->get($phoneHash($customer)) ?? collect();
                $row->patient_id = $clients->count() === 1 ? $clients->first() : null;
            }
            $row->save();
        }
    }

    /**
     * The clients on file (merged charts left out) who have each of these contact hashes: one query.
     *
     * @param  class-string<PatientEmail|PatientPhone>  $model
     * @return Collection<string, Collection<int, int>> hash => their patient ids
     */
    private static function clientsBy(string $model, string $column, Collection $hashes): Collection
    {
        return $hashes->isEmpty() ? collect() : $model::whereIn($column, $hashes->unique())->whereHas('patient')->get(['patient_id', $column])
            ->groupBy($column)->map(fn (Collection $rows) => $rows->pluck('patient_id')->unique()->values());
    }
}
