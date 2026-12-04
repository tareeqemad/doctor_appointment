<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Payments\CheckPayments;
use App\Enums\StripePermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ConnectPaymentsRequest;
use App\Http\Requests\Settings\MatchPaymentCustomerRequest;
use App\Jobs\SyncStripeCustomers;
use App\Models\OrganizationPaymentAccount;
use App\Models\PaymentCustomer;
use App\Services\Payments\StripeClient;
use App\Services\Payments\StripeError;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Payments: the clinic's own Stripe account, which its clients pay into. Connected with a key
 * the clinic makes for Vistora; its customers and the cards they already saved are read in, and each
 * is linked to its client (by email or phone, else by hand here). Nothing moves in Stripe.
 */
class PaymentsController extends Controller
{
    /** Customers waiting to be matched by hand, shown at once. */
    private const UNMATCHED_SHOWN = 100;

    public function show(): Response
    {
        $account = OrganizationPaymentAccount::first();

        return Inertia::render('settings/Payments', [
            'account' => $account ? [
                'name' => $account->account_name,
                'id' => $account->external_account_id,
                'is_live' => $account->is_live,
                'is_syncing' => $account->isSyncing(),
                'synced' => $account->synced_at?->diffForHumans(),
                // each permission the key needs, and whether it has it (as last checked)
                'permissions' => collect(StripePermission::cases())->map(fn (StripePermission $permission) => [
                    'key' => $permission->value,
                    'label' => $permission->label(),
                    'has' => ! $account->lacks($permission),
                    'without' => $permission->without(),
                ]),
                'checked' => $account->checked_at?->diffForHumans(),
            ] : null,
            'counts' => $account ? $this->counts() : null,
            'unmatched' => $account ? PaymentCustomer::unmatched()->orderByDesc('external_payment_method_id')->orderBy('id')->limit(self::UNMATCHED_SHOWN)->get()
                ->map(fn (PaymentCustomer $customer) => ['id' => $customer->id, 'name' => $customer->name ?: 'No name in Stripe', 'email' => $customer->email, 'card' => $customer->card()]) : [],
        ]);
    }

    /**
     * Checks the key with Stripe before keeping it (a key that lacks a permission Vistora needs is
     * refused, saying which), then reads its customers in.
     */
    public function connect(ConnectPaymentsRequest $request): RedirectResponse
    {
        $key = new StripeClient($request->input('secret_key'));
        try {
            $missing = $key->missingPermissions();   // first: a key Stripe refuses stops here
            $stripe = $key->account();
        } catch (StripeError $error) {
            throw ValidationException::withMessages(['secret_key' => $error->getMessage()]);
        }
        if ($missing !== []) {
            throw ValidationException::withMessages(['secret_key' => CheckPayments::sentence($missing).' In Stripe, edit the key and give it '
                .collect($missing)->map(fn (StripePermission $permission) => $permission->label())->join(', ', ' and ').', then paste it again.']);
        }

        $account = OrganizationPaymentAccount::firstOrNew();
        $account->fill(['secret_key' => $request->input('secret_key'), 'external_account_id' => $stripe['id'], 'account_name' => $stripe['name'], 'is_live' => $stripe['is_live'],
            'missing_permissions' => [], 'checked_at' => now()])->save();
        $this->readCustomers($account);

        return back()->with('success', 'Stripe is connected. Reading your customers and their saved cards…');
    }

    /** Reads the customers again: new clients, new cards; and what the key may do, as it is now. */
    public function sync(CheckPayments $check): RedirectResponse
    {
        $account = OrganizationPaymentAccount::firstOrFail();
        $check->handle($account);
        $this->readCustomers($account);

        return back()->with('success', 'Reading your customers from Stripe…');
    }

    /** Asks Stripe again what the key may do (after the clinic edited it there). */
    public function check(CheckPayments $check): RedirectResponse
    {
        $why = $check->handle(OrganizationPaymentAccount::firstOrFail());

        return back()->with($why ? 'warning' : 'success', $why ?? 'The key has every permission Vistora needs.');
    }

    /** Links a Stripe customer to its client by hand, or sets it aside. */
    public function match(MatchPaymentCustomerRequest $request, PaymentCustomer $customer): RedirectResponse
    {
        $client = $request->client();
        $customer->update(['patient_id' => $client?->id, 'is_ignored' => $client === null]);

        return back()->with('success', $client ? "Linked to {$client->full_name}." : 'Set aside: not a client.');
    }

    /** Forgets the key: no charges from Vistora. Nothing changes in Stripe; links to clients stay for when it's back. */
    public function destroy(): RedirectResponse
    {
        OrganizationPaymentAccount::firstOrFail()->delete();

        return back()->with('success', 'Stripe disconnected: no one can charge cards from Vistora until it is connected again.');
    }

    /** @return array{customers: int, matched: int, with_card: int, unmatched: int, ignored: int} one pass over the clinic's Stripe customers */
    private function counts(): array
    {
        $counts = PaymentCustomer::toBase()->selectRaw('count(*) AS customers, count(patient_id) AS matched, count(*) FILTER (WHERE patient_id IS NOT NULL AND external_payment_method_id IS NOT NULL) AS with_card, count(*) FILTER (WHERE is_ignored) AS ignored')->first();

        return [
            'customers' => (int) $counts->customers,
            'matched' => (int) $counts->matched,
            'with_card' => (int) $counts->with_card,
            'unmatched' => $counts->customers - $counts->matched - $counts->ignored,   // set aside is never linked
            'ignored' => (int) $counts->ignored,
        ];
    }

    private function readCustomers(OrganizationPaymentAccount $account): void
    {
        $account->update(['sync_started_at' => now()]);
        SyncStripeCustomers::dispatch($account->organization_id);
    }
}
