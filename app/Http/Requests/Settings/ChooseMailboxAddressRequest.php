<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/** The address clients' emails go from, and the name they see with it. */
class ChooseMailboxAddressRequest extends FormRequest
{
    /** Settings admins only (route middleware). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'address' => ['required', 'string', 'max:254', 'email:rfc,strict'],
            'sender_name' => ['required', 'string', 'max:100', 'not_regex:/[<>"@\r\n]/'],
        ];
    }

    public function messages(): array
    {
        return [
            'address.email' => 'Type the whole address, like hello@yourclinic.com.',
            'sender_name.not_regex' => 'Just the name clients see, like “The Wise Mind Group”: no address or quotes.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['address' => mb_strtolower(trim((string) $this->input('address'))), 'sender_name' => trim((string) $this->input('sender_name'))]);
    }
}
