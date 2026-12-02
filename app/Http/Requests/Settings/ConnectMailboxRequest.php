<?php

namespace App\Http\Requests\Settings;

use App\Enums\SmtpSecurity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The mailbox's password (or app password) and its mail server, as filled in for its provider. */
class ConnectMailboxRequest extends FormRequest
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
            'password' => ['required', 'string', 'max:500'],
            'smtp_host' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/i'],
            'smtp_port' => ['required', 'integer', 'between:1,65535'],
            'smtp_security' => ['required', Rule::enum(SmtpSecurity::class)],
            'username' => ['required', 'string', 'max:254'],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'Type the mailbox’s password (or app password).',
            'smtp_host.regex' => 'A server name, like smtp.example.com.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['smtp_host' => 'mail server', 'smtp_port' => 'port', 'smtp_security' => 'encryption'];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'smtp_host' => mb_strtolower(trim((string) $this->input('smtp_host'))),
            'username' => trim((string) $this->input('username')),
            'password' => preg_replace('/\s+/', '', (string) $this->input('password')),   // app passwords are shown in groups of four
        ]);
    }
}
