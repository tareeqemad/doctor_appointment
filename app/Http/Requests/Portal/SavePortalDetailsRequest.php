<?php

namespace App\Http\Requests\Portal;

use App\Actions\Messages\ChangeTextConsent;
use App\Enums\SexAtBirth;
use App\Models\PatientAccessGrant;
use App\Support\BlindIndex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A client's own details from the portal: who they are, how to reach them (a number at least, and which
 * take texts), their home address, someone to call in an emergency, and whether the clinic may email them.
 * The same fields and rules as staff use (SaveClientRequest), minus what only staff choose (their provider,
 * guardians, who a minor's messages go to).
 */
class SavePortalDetailsRequest extends FormRequest
{
    /** Their own chart only (route middleware portal put it on the request). */
    public function authorize(): bool
    {
        return $this->attributes->get('portal_grant') instanceof PatientAccessGrant;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $patient = $this->attributes->get('portal_grant')->patient;
        // a choice the clinic since took off its lists stays valid for the client who has it
        $listed = fn (string $list, ?string ...$kept) => Rule::in([...constant_codes($list), ...array_filter($kept)]);

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'preferred_name' => ['nullable', 'string', 'max:100'],
            'pronouns' => ['nullable', 'string', 'max:40'],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'sex_at_birth' => ['required', Rule::enum(SexAtBirth::class)],
            'gender_identity' => ['nullable', $listed('gender_identities', $patient->gender_identity)],
            'preferred_language' => ['required', $listed('languages', $patient->preferred_language)],

            'phones' => ['required', 'array', 'min:1', 'max:4'],
            'phones.*.number' => ['required', 'string', 'regex:/^\+1\d{10}$/', 'distinct'],
            'phones.*.type' => ['required', $listed('phone_types', ...$patient->phones()->pluck('phone_type')->all())],
            'phones.*.texts' => ['boolean'],
            'main' => ['required', 'integer', 'min:0', 'lt:'.count((array) $this->input('phones'))],

            'address.line1' => ['required', 'string', 'max:200'],
            'address.line2' => ['nullable', 'string', 'max:200'],
            'address.city' => ['required', 'string', 'max:100'],
            'address.state' => ['required', Rule::in(array_keys(config('ui.us_states')))],
            'address.postal_code' => ['required', 'regex:/^\d{5}(-\d{4})?$/'],

            'emergency.name' => ['nullable', 'string', 'max:150', 'required_with:emergency.phone'],
            'emergency.relationship' => ['nullable', 'required_with:emergency.name', $listed('contact_relationships', ...$patient->contacts()->pluck('relationship')->all())],
            'emergency.phone' => ['nullable', 'string', 'regex:/^\+1\d{10}$/', 'required_with:emergency.name'],

            'emails' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'phones.required' => 'Add a phone number: it is how the clinic reaches you.',
            'phones.*.number.regex' => 'A 10-digit US number.',
            'phones.*.number.distinct' => 'This number is here twice.',
            'emergency.phone.regex' => 'A 10-digit US number.',
            'emergency.phone.required_with' => 'Their phone number.',
            'emergency.name.required_with' => 'Whose number is it?',
            'emergency.relationship.required_with' => 'How are they related to you?',
            'date_of_birth.before_or_equal' => 'A date of birth can’t be in the future.',
            'address.postal_code.regex' => 'A 5-digit ZIP code.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'date_of_birth' => 'date of birth', 'sex_at_birth' => 'sex assigned at birth', 'preferred_language' => 'language',
            'address.line1' => 'street address', 'address.city' => 'city', 'address.state' => 'state', 'address.postal_code' => 'ZIP code',
            'emergency.relationship' => 'relationship',
        ];
    }

    /** A number that texted STOP takes texts again only when it texts START (as for staff, SaveClientRequest). */
    public function after(): array
    {
        return [function (Validator $validator) {
            $organizationId = tenant_id();
            foreach ((array) $this->input('phones') as $i => $phone) {
                $agrees = filter_var($phone['texts'] ?? false, FILTER_VALIDATE_BOOLEAN);
                if ($agrees && is_string($phone['number'] ?? null) && ChangeTextConsent::stoppedByText(BlindIndex::phone($phone['number'], $organizationId))) {
                    $validator->errors()->add("phones.{$i}.texts", 'This number texted STOP to the clinic: text START to get texts again.');
                }
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        $phone = fn (mixed $number) => blank($number) ? null : BlindIndex::normalizePhone((string) $number);
        $trim = fn (mixed $value) => is_string($value) && trim($value) !== '' ? trim($value) : null;

        $this->merge([
            'first_name' => $trim($this->input('first_name')),
            'middle_name' => $trim($this->input('middle_name')),
            'last_name' => $trim($this->input('last_name')),
            'preferred_name' => $trim($this->input('preferred_name')),
            'pronouns' => $trim($this->input('pronouns')),
            'phones' => collect((array) $this->input('phones'))->map(fn ($row) => [...(array) $row, 'number' => $phone($row['number'] ?? null)])->values()->all(),
            'address' => array_map($trim, (array) $this->input('address')),
            'emergency' => [...array_map($trim, (array) $this->input('emergency')), 'phone' => $phone($this->input('emergency.phone'))],
            'emails' => filter_var($this->input('emails', false), FILTER_VALIDATE_BOOLEAN),
        ]);
    }
}
