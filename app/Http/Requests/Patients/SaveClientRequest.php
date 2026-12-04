<?php

namespace App\Http\Requests\Patients;

use App\Actions\Messages\ChangeTextConsent;
use App\Enums\MinorMessages;
use App\Enums\SexAtBirth;
use App\Models\Patient;
use App\Support\BlindIndex;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A client's details, new or changed: who they are, their numbers (the main one, and which agreed to
 * texts), their home address and emergency contact. A new client may come with an email they agreed
 * to; after that, emails are changed on the chart, with their agreement.
 */
class SaveClientRequest extends FormRequest
{
    /** Who may edit charts (route middleware). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $client = $this->route('patient');
        $isNew = $client === null;
        // invited to the portal with a name and an email, they give the rest themselves (and until they have, staff needn't either)
        $theyFillIn = $this->theyFillIn();
        $needed = $theyFillIn ? 'nullable' : 'required';
        // a choice the clinic since took off its lists stays valid for the client who has it
        $listed = fn (string $list, ?string ...$kept) => Rule::in([...constant_codes($list), ...array_filter($kept)]);

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'preferred_name' => ['nullable', 'string', 'max:100'],
            'pronouns' => ['nullable', 'string', 'max:40'],
            'date_of_birth' => [$needed, 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'sex_at_birth' => [$needed, Rule::enum(SexAtBirth::class)],
            'gender_identity' => ['nullable', $listed('gender_identities', $client?->gender_identity)],
            'preferred_language' => [$needed, $listed('languages', $client?->preferred_language)],
            'provider' => ['nullable', 'string', Rule::exists('providers', 'ulid')->where('organization_id', tenant_id())],

            'phones' => $theyFillIn ? ['array', 'max:4'] : ['required', 'array', 'min:1', 'max:4'],
            'phones.*.number' => ['required', 'string', 'regex:/^\+1\d{10}$/', 'distinct'],
            'phones.*.type' => ['required', $listed('phone_types', ...($client?->phones()->pluck('phone_type')->all() ?? []))],
            'phones.*.texts' => ['boolean'],
            'main' => [filled($this->input('phones')) ? 'required' : 'nullable', 'integer', 'min:0', 'lt:'.count((array) $this->input('phones'))],

            'address.line1' => ['nullable', 'string', 'max:200'],
            'address.line2' => ['nullable', 'string', 'max:200'],
            'address.city' => ['nullable', 'string', 'max:100'],
            'address.state' => ['nullable', Rule::in(array_keys(config('ui.us_states')))],
            'address.postal_code' => ['nullable', 'regex:/^\d{5}(-\d{4})?$/'],

            'emergency.name' => ['nullable', 'string', 'max:150', 'required_with:emergency.phone'],
            'emergency.relationship' => ['nullable', 'required_with:emergency.name', $listed('contact_relationships', ...($client?->contacts()->pluck('relationship')->all() ?? []))],
            'emergency.phone' => ['nullable', 'string', 'regex:/^\+1\d{10}$/'],

            // a client under 18: who acts for them, and who their messages go to
            'guardians' => ['array', 'max:2'],
            'guardians.*.name' => ['required', 'string', 'max:150'],
            'guardians.*.relationship' => ['required', $listed('contact_relationships', ...($client?->guardians()->pluck('relationship')->all() ?? []))],
            'guardians.*.phone' => ['nullable', 'string', 'regex:/^\+1\d{10}$/'],
            'guardians.*.email' => ['nullable', 'email:rfc', 'max:254'],
            'guardians.*.texts' => ['boolean'],
            'guardians.*.emails' => ['boolean'],
            'minor_messages' => ['nullable', Rule::enum(MinorMessages::class)],

            'email' => $isNew ? [$this->boolean('invite') ? 'required' : 'nullable', 'email:rfc', 'max:254'] : ['prohibited'],   // after that, on the chart, with their agreement
            'email_agreed' => ['boolean'],
            'invite' => [$isNew ? 'boolean' : 'prohibited'],
            'confirm_new' => ['boolean'],
            'version' => [$isNew ? 'prohibited' : 'required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'phones.required' => 'Add a phone number: it is how the clinic reaches them.',
            'phones.*.number.regex' => 'A 10-digit US number.',
            'phones.*.number.distinct' => 'This number is here twice.',
            'emergency.phone.regex' => 'A 10-digit US number.',
            'guardians.*.phone.regex' => 'A 10-digit US number.',
            'guardians.*.name.required' => 'Their guardian\'s name.',
            'emergency.name.required_with' => 'Whose number is it?',
            'emergency.relationship.required_with' => 'How are they related?',
            'date_of_birth.before_or_equal' => 'A date of birth can’t be in the future.',
            'address.postal_code.regex' => 'A 5-digit ZIP code.',
            'email.required' => 'Their email: the invitation goes there.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['date_of_birth' => 'date of birth', 'emergency.relationship' => 'relationship'];
    }

    /** A new client invited to the portal, or a chart whose client hasn't given their details yet: the details they give themselves may wait. */
    public function theyFillIn(): bool
    {
        $client = $this->route('patient');

        return $client === null ? $this->boolean('invite') : $client->date_of_birth === null;
    }

    /**
     * A number that texted STOP takes texts again only when it texts START: staff can't turn it back on.
     * A client under 18 has a guardian, who agrees to texts or emails only where there's a number or
     * an address for them.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $birth = rescue(fn () => Carbon::createFromFormat('!Y-m-d', (string) $this->input('date_of_birth')), report: false);
            if ($birth && $birth->age < Patient::ADULT_AGE && blank($this->input('guardians'))) {
                $validator->errors()->add('guardians', 'Add their guardian: a client under 18 has one.');
            }
            foreach ((array) $this->input('guardians') as $i => $guardian) {
                if (($guardian['texts'] ?? false) && blank($guardian['phone'] ?? null)) {
                    $validator->errors()->add("guardians.{$i}.phone", 'Their number, for the texts they agreed to.');
                }
                if (($guardian['emails'] ?? false) && blank($guardian['email'] ?? null)) {
                    $validator->errors()->add("guardians.{$i}.email", 'Their email, for the emails they agreed to.');
                }
            }

            $organizationId = tenant_id();
            foreach ((array) $this->input('phones') as $i => $phone) {
                $agrees = filter_var($phone['texts'] ?? false, FILTER_VALIDATE_BOOLEAN);
                if ($agrees && is_string($phone['number'] ?? null) && ChangeTextConsent::stoppedByText(BlindIndex::phone($phone['number'], $organizationId))) {
                    $validator->errors()->add("phones.{$i}.texts", 'This number texted STOP: it takes texts again when it texts START.');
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
            'guardians' => collect((array) $this->input('guardians'))->map(fn ($row) => [
                ...(array) $row,
                'name' => $trim($row['name'] ?? null),
                'phone' => $phone($row['phone'] ?? null),
                'email' => $trim($row['email'] ?? null) ? mb_strtolower($trim($row['email'])) : null,
                'texts' => filter_var($row['texts'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'emails' => filter_var($row['emails'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ])->values()->all(),
            'minor_messages' => $trim($this->input('minor_messages')),
            'email' => $trim($this->input('email')) ? mb_strtolower($trim($this->input('email'))) : null,
        ]);
    }
}
