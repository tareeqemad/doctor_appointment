<?php

namespace App\Http\Requests\Patients;

use App\Models\Provider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A superbill as staff shape it before issuing: the provider, the period, and per line (a session's code)
 * the place of service, modifiers and what was paid (dollars). Who may is the route's (billing.charge).
 */
class PrepareSuperbillRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'provider' => ['nullable', 'string', 'size:26'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'sessions' => ['nullable', 'array', 'max:62'],
            'sessions.*' => ['string', 'size:26', 'distinct'],
            'changes' => ['nullable', 'array'],
            'changes.*.place_of_service' => ['sometimes', Rule::in(constant_codes('places_of_service'))],
            'changes.*.modifiers' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Z0-9]{2}(,[A-Z0-9]{2}){0,3}$/'],
            'changes.*.paid' => ['sometimes', 'numeric', 'min:0', 'max:5000', 'decimal:0,2'],
        ];
    }

    public function messages(): array
    {
        return ['changes.*.modifiers.regex' => 'Modifiers are two letters or digits each, comma-separated: 95 or 95,HO.'];
    }

    /** The provider asked for, one of the clinic's (RLS). */
    public function provider(): ?Provider
    {
        return $this->filled('provider') ? Provider::query()->where('ulid', $this->input('provider'))->firstOrFail() : null;
    }

    /**
     * Per line (SuperbillDraft::lineKey: session and code), what staff changed: paid in cents.
     *
     * @return array<string, array{place_of_service?: string, modifiers?: ?string, paid_cents?: int}>
     */
    public function changes(): array
    {
        return collect($this->validated('changes') ?? [])->map(fn (array $change) => array_filter([
            'place_of_service' => $change['place_of_service'] ?? null,
            'paid_cents' => isset($change['paid']) ? to_cents($change['paid']) : null,
        ], fn ($value) => $value !== null) + (array_key_exists('modifiers', $change) ? ['modifiers' => $change['modifiers'] ?: null] : []))->all();
    }
}
