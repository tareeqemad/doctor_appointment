<?php

namespace App\Http\Requests\Providers;

use App\Enums\NewPatientPolicy;
use App\Enums\SuperbillShows;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Provider;
use App\Support\Npi;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Add or edit a provider and the locations they work at. */
class ProviderRequest extends FormRequest
{
    /** Clinic admins only (route middleware can:staff.manage). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $provider = $this->route('provider');

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'credential_suffix' => ['nullable', Rule::in(constant_codes('provider_credentials'))],
            'discipline' => ['nullable', Rule::in(constant_codes('disciplines'))],
            'npi' => [
                'nullable',
                'string',
                fn (string $attribute, mixed $value, Closure $fail) => Npi::isValid((string) $value) || $fail('That NPI is not valid. Check the 10 digits.'),
                Rule::unique('providers')->where('organization_id', tenant_id())->ignore($provider instanceof Provider ? $provider->id : null),
            ],
            'color' => ['required', Rule::in(config('ui.calendar_colors'))],
            'new_patient_policy' => ['required', Rule::enum(NewPatientPolicy::class)],
            'target_panel_size' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'is_bookable' => ['boolean'],
            'is_active' => ['boolean'],
            'telehealth_url' => ['nullable', 'url:https', 'max:255'],
            'taxonomy_code' => ['nullable', 'regex:/^[0-9]{3}[0-9A-Z]{6}X$/'],
            'supervisor' => [
                'nullable',
                Rule::exists('providers', 'ulid')->where('organization_id', tenant_id()),
                Rule::notIn($provider instanceof Provider ? [$provider->ulid] : []),
            ],
            'superbill_shows' => ['required', Rule::enum(SuperbillShows::class)],
            'licenses' => ['array', 'max:60'],
            'licenses.*.state' => ['required', 'distinct', Rule::in(array_keys(config('ui.us_states')))],
            'licenses.*.license_number' => ['nullable', 'string', 'max:50'],
            'licenses.*.expires_on' => ['nullable', 'date_format:Y-m-d'],
            'locations' => ['required', 'array', 'min:1'],
            'locations.*' => ['string', Rule::exists('locations', 'ulid')->where('organization_id', tenant_id())],
        ];
    }

    public function messages(): array
    {
        return [
            'npi.unique' => 'Another provider in this clinic has this NPI.',
            'locations.required' => 'Choose at least one location.',
            'telehealth_url.url' => 'Use the full https:// link to the video room.',
            'licenses.*.state.distinct' => 'This state is listed twice.',
            'taxonomy_code.regex' => 'A taxonomy code is 10 characters ending in X, like 101YM0800X.',
            'supervisor.not_in' => 'A provider can\'t supervise themself.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $npi = preg_replace('/\D+/', '', (string) $this->input('npi'));

        $taxonomy = strtoupper(trim((string) $this->input('taxonomy_code')));

        $this->merge([
            'npi' => $npi === '' ? null : $npi,
            'taxonomy_code' => $taxonomy === '' ? null : $taxonomy,
            'supervisor' => $this->input('supervisor') ?: null,
            // without a supervisor, a superbill can only show the provider themself
            'superbill_shows' => $this->input('supervisor') ? $this->input('superbill_shows', SuperbillShows::Self->value) : SuperbillShows::Self->value,
        ]);
    }

    /**
     * A provider with visits still ahead stays active: those patients would be left without one.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $provider = $this->route('provider');
            if (! $provider instanceof Provider || ! $provider->is_active || $this->boolean('is_active', true)) {
                return;
            }

            $upcoming = Appointment::where('provider_id', $provider->id)->where('starts_at', '>', now())->blocking()->count();
            if ($upcoming > 0) {
                $validator->errors()->add('is_active', "{$upcoming} upcoming ".str('visit')->plural($upcoming).' with this provider. Move or cancel them first.');
            }
        }];
    }

    /** @return array<string, mixed> provider columns */
    public function providerAttributes(): array
    {
        return [
            ...$this->safe()->except(['locations', 'licenses', 'is_bookable', 'is_active', 'supervisor']),
            'supervising_provider_id' => $this->filled('supervisor') ? Provider::query()->where('ulid', $this->input('supervisor'))->value('id') : null,
            'is_bookable' => $this->boolean('is_bookable', true),
            'is_active' => $this->boolean('is_active', true),
        ];
    }

    /** @return list<array{state: string, license_number: ?string, expires_on: ?string}> */
    public function licenses(): array
    {
        return collect($this->input('licenses', []))->map(fn (array $license) => [
            'state' => $license['state'],
            'license_number' => ($license['license_number'] ?? '') ?: null,
            'expires_on' => ($license['expires_on'] ?? '') ?: null,
        ])->all();
    }

    /** @return list<int> ids of the chosen locations */
    public function locationIds(): array
    {
        return Location::whereIn('ulid', $this->input('locations'))->pluck('id')->all();
    }
}
