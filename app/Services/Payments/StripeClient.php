<?php

namespace App\Services\Payments;

use App\Enums\StripePermission;
use App\Models\OrganizationPaymentAccount;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * A clinic's own Stripe account, through Stripe's REST API (no SDK): what it is, its customers and
 * the cards they saved, a customer's charges, and charging a saved card. Every failure is a StripeError.
 */
final class StripeClient
{
    private const API = 'https://api.stripe.com/v1';

    /** Stripe calls made side by side, at most. */
    private const AT_ONCE = 20;

    public function __construct(#[\SensitiveParameter] private string $secretKey) {}

    public static function for(OrganizationPaymentAccount $account): self
    {
        return new self($account->secret_key);
    }

    /**
     * The account: its id and name where the key may read them (a restricted key may not), and
     * whether the key charges for real. Whether the key does what Vistora needs is missingPermissions().
     *
     * @return array{id: ?string, name: ?string, is_live: bool}
     */
    public function account(): array
    {
        $account = rescue(fn () => $this->call(fn () => $this->http()->get(self::API.'/account')), null, report: false);

        return [
            'id' => $account['id'] ?? null,
            'name' => $account['settings']['dashboard']['display_name'] ?? $account['business_profile']['name'] ?? null,
            'is_live' => str_contains($this->secretKey, '_live_'),
        ];
    }

    /**
     * One page of customers (a hundred), each with the card they'd be charged on.
     *
     * @return array{customers: list<array{id: string, name: ?string, email: ?string, phone: ?string, card: ?array{id: string, brand: ?string, last4: string, exp_month: ?int, exp_year: ?int}}>, next: ?string}
     */
    public function customers(?string $after = null): array
    {
        $page = $this->call(fn () => $this->http()->get(self::API.'/customers', array_filter([
            'limit' => 100,
            'starting_after' => $after,
            'expand' => ['data.invoice_settings.default_payment_method', 'data.default_source'],
        ])));

        $data = collect($page['data'] ?? []);
        $saved = $this->savedCards($data->filter(fn (array $customer) => self::defaultCard($customer) === null)->pluck('id'));
        $customers = $data->map(fn (array $customer) => [
            'id' => $customer['id'],
            'name' => $customer['name'] ?? null,
            'email' => $customer['email'] ?? null,
            'phone' => $customer['phone'] ?? null,
            'card' => self::defaultCard($customer) ?? $saved[$customer['id']] ?? null,
        ])->values()->all();

        return ['customers' => $customers, 'next' => ($page['has_more'] ?? false) ? end($customers)['id'] : null];
    }

    /**
     * Charges a saved card now, the client not present. The idempotency key makes a retry (a double
     * click, a timeout) the same charge, never a second one.
     *
     * @param  array<string, string>  $metadata
     * @return array{id: string, status: string}
     */
    public function charge(string $customerId, string $paymentMethodId, int $amountCents, string $description, array $metadata, string $idempotencyKey): array
    {
        $intent = $this->call(fn () => $this->http()->withHeaders(['Idempotency-Key' => $idempotencyKey])->asForm()->post(self::API.'/payment_intents', [
            'amount' => $amountCents,
            'currency' => 'usd',
            'customer' => $customerId,
            'payment_method' => $paymentMethodId,
            'off_session' => 'true',
            'confirm' => 'true',
            'description' => $description,
            'metadata' => $metadata,
        ]));

        return ['id' => $intent['id'], 'status' => $intent['status']];
    }

    /**
     * What the key may not do, of what Vistora needs: each permission tried with a one-item read, side
     * by side. Stripe answers 403 for a permission the key lacks; any other refusal (a key it won't
     * take: 401) or Stripe out of reach is a StripeError, which decides nothing. Saved cards are read
     * through a customer: with no customer yet, that one can't be told and counts as allowed. A key
     * that may only read payment intents passes here and is refused at its first charge.
     *
     * @return list<StripePermission> in the order Stripe's key page lists them
     */
    public function missingPermissions(): array
    {
        $customers = $this->allowed(fn () => $this->http()->get(self::API.StripePermission::Customers->probe(), ['limit' => 1]));
        $someone = $customers['data'][0]['id'] ?? null;
        $probes = [
            StripePermission::Charges->value => ['limit' => 1],
            StripePermission::PaymentIntents->value => ['limit' => 1],
            ...($someone ? [StripePermission::PaymentMethods->value => ['customer' => $someone, 'type' => 'card', 'limit' => 1]] : []),
        ];
        $responses = Http::pool(fn (Pool $pool) => collect($probes)->map(fn (array $query, string $permission) => $this->http($pool->as($permission))
            ->get(self::API.StripePermission::from($permission)->probe(), $query))->all());

        $missing = $customers === null ? [StripePermission::Customers] : [];
        foreach ($responses as $permission => $response) {
            if ($this->allowed(fn () => $response instanceof ConnectionException ? throw $response : $response) === null) {
                $missing[] = StripePermission::from($permission);
            }
        }

        return array_values(array_filter(StripePermission::cases(), fn (StripePermission $permission) => in_array($permission, $missing, true)));
    }

    /**
     * @param  \Closure(): Response  $request
     * @return ?array<string, mixed> Stripe's answer; null when the key lacks the permission (403)
     */
    private function allowed(\Closure $request): ?array
    {
        try {
            return $this->call($request);
        } catch (StripeError $error) {
            return $error->httpStatus === 403 ? null : throw $error;
        }
    }

    /**
     * Every charge on a customer, newest first, however it was made (from Vistora, an invoice, a
     * payment link, by hand in Stripe), with what was refunded and whether it is disputed. Up to
     * $max charges, a hundred a page.
     *
     * @return list<array{id: string, payment_intent: ?string, amount_cents: int, refunded_cents: int, status: string, disputed: bool, created: int, description: ?string, card: ?array{brand: ?string, last4: string}, failure: ?string, receipt_url: ?string}>
     */
    public function charges(string $customerId, int $max): array
    {
        $charges = [];
        $after = null;

        do {
            $page = $this->call(fn () => $this->http()->get(self::API.'/charges', array_filter(['customer' => $customerId, 'limit' => 100, 'starting_after' => $after])));
            foreach ($page['data'] ?? [] as $charge) {
                $card = $charge['payment_method_details']['card'] ?? null;
                $charges[] = [
                    'id' => $charge['id'],
                    'payment_intent' => is_array($charge['payment_intent'] ?? null) ? $charge['payment_intent']['id'] : ($charge['payment_intent'] ?? null),
                    'amount_cents' => (int) $charge['amount'],
                    'refunded_cents' => (int) ($charge['amount_refunded'] ?? 0),
                    'status' => $charge['status'],
                    'disputed' => (bool) ($charge['disputed'] ?? false),
                    'created' => (int) $charge['created'],
                    'description' => $charge['description'] ?? null,
                    'card' => $card && isset($card['last4']) ? ['brand' => $card['brand'] ?? null, 'last4' => (string) $card['last4']] : null,
                    'failure' => $charge['failure_message'] ?? null,
                    'receipt_url' => $charge['receipt_url'] ?? null,
                ];
            }
            $after = ($page['has_more'] ?? false) && $charges !== [] ? end($charges)['id'] : null;
        } while ($after !== null && count($charges) < $max);

        return array_slice($charges, 0, $max);
    }

    /** @return ?array{id: string, brand: ?string, last4: string, exp_month: ?int, exp_year: ?int} the card set as the customer's default */
    private static function defaultCard(array $customer): ?array
    {
        $method = $customer['invoice_settings']['default_payment_method'] ?? null;
        if (is_array($method) && isset($method['card'])) {
            return self::card($method['id'], $method['card']);
        }
        $source = $customer['default_source'] ?? null;

        return is_array($source) && ($source['object'] ?? null) === 'card' ? self::card($source['id'], $source) : null;
    }

    /**
     * Customers with no default card: the card each saved most recently, if any. Asked side by side,
     * twenty at a time (within Stripe's rate limit), not one after another.
     *
     * @param  Collection<int, string>  $customerIds
     * @return array<string, array{id: string, brand: ?string, last4: string, exp_month: ?int, exp_year: ?int}>
     */
    private function savedCards(Collection $customerIds): array
    {
        $cards = [];
        foreach ($customerIds->chunk(self::AT_ONCE) as $ids) {
            $responses = Http::pool(fn (Pool $pool) => $ids->map(fn (string $id) => $this->http($pool->as($id))->get(self::API.'/payment_methods', ['customer' => $id, 'type' => 'card', 'limit' => 1]))->all());
            foreach ($responses as $id => $response) {
                $method = $this->call(fn () => $response instanceof ConnectionException ? throw $response : $response)['data'][0] ?? null;
                if ($method) {
                    $cards[$id] = self::card($method['id'], $method['card']);
                }
            }
        }

        return $cards;
    }

    private static function card(string $id, array $card): array
    {
        return ['id' => $id, 'brand' => $card['brand'] ?? null, 'last4' => (string) $card['last4'], 'exp_month' => $card['exp_month'] ?? null, 'exp_year' => $card['exp_year'] ?? null];
    }

    private function http(?PendingRequest $request = null): PendingRequest
    {
        return ($request ?? Http::createPendingRequest())->withToken($this->secretKey)->acceptJson()->timeout(30)->connectTimeout(5);
    }

    /**
     * @param  \Closure(): Response  $request
     * @return array<string, mixed>
     */
    private function call(\Closure $request): array
    {
        try {
            $response = $request();
        } catch (ConnectionException) {
            throw new StripeError(0, null, "Couldn't reach Stripe. Try again in a minute.");
        }

        if ($response->failed()) {
            throw StripeError::from($response->status(), $response->json('error') ?? []);
        }

        return $response->json() ?? [];
    }
}
