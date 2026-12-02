<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ConnectPaymentsRequest;
use App\Http\Requests\Settings\MatchPaymentCustomerRequest;
use App\Jobs\SyncStripeCustomers;
use App\Models\ClinicPaymentAccount;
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
        $account = ClinicPaymentAccount::first();

        return Inertia::render('settings/Payments', [
            'account' => $account ? [
                'name' => $account->account_name,
                'id' => $account->account_id,
                'is_live' => $account->is_live,
                'is_syncing' => $account->isSyncing(),
                'synced' => $account->synced_at?->diffForHumans(),
            ] : null,
            'counts' => $account ? [
                'customers' => PaymentCustomer::count(),
                'matched' => PaymentCustomer::whereNotNull('patient_id')->count(),
                'with_card' => PaymentCustomer::whereNotNull('patient_id')->whereNotNull('payment_method_id')->count(),
                'unmatched' => PaymentCustomer::unmatched()->count(),
                'ignored' => PaymentCustomer::where('is_ignored', true)->count(),
            ] : null,
            'unmatched' => $account ? PaymentCustomer::unmatched()->orderByDesc('payment_method_id')->orderBy('id')->limit(self::UNMATCHED_SHOWN)->get()
                ->map(fn (PaymentCustomer $customer) => ['id' => $customer->id, 'name' => $customer->name ?: 'No name in Stripe', 'email' => $customer->email, 'card' => $customer->card()]) : [],
        ]);
    }

    /** Checks the key with Stripe before keeping it, then reads its customers in. */
    public function connect(ConnectPaymentsRequest $request): RedirectResponse
    {
        try {
            $stripe = (new StripeClient($request->input('secret_key')))->account();
        } catch (StripeError $error) {
            throw ValidationException::withMessages(['secret_key' => $error->getMessage()]);
        }

        $account = ClinicPaymentAccount::firstOrNew();
        $account->fill(['secret_key' => $request->input('secret_key'), 'account_id' => $stripe['id'], 'account_name' => $stripe['name'], 'is_live' => $stripe['is_live'], 'checked_at' => now()])->save();
        $this->readCustomers($account);

        return back()->with('success', 'Stripe is connected. Reading your customers and their saved cards…');
    }

    /** Reads the customers again: new clients, new cards. */
    public function sync(): RedirectResponse
    {
        $this->readCustomers(ClinicPaymentAccount::firstOrFail());

        return back()->with('success', 'Reading your customers from Stripe…');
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
        ClinicPaymentAccount::firstOrFail()->delete();

        return back()->with('success', 'Stripe disconnected: no one can charge cards from Vistora until it is connected again.');
    }

    private function readCustomers(ClinicPaymentAccount $account): void
    {
        $account->update(['sync_started_at' => now()]);
        SyncStripeCustomers::dispatch($account->organization_id);
    }
}
