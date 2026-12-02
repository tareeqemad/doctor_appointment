<?php

namespace App\Http\Requests\Messages;

use App\Enums\MessageKind;
use App\Support\Messaging\MessageWords;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * New words for one client message, the platform's suggestion or a clinic's own: only facts a message
 * can fill in, the one it can't do without, no links. `seen`: the words the person started from, so
 * someone else's change meanwhile isn't overwritten.
 */
class SaveMessageWordingRequest extends FormRequest
{
    /** Who may is the route's (Settings or the platform console). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:320'],
            'seen' => ['required', 'string', 'max:64'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (MessageWords::problems($this->kind(), (string) $this->input('subject'), (string) $this->input('body')) as $problem) {
                $validator->errors()->add('body', $problem);
            }
        }];
    }

    public function kind(): MessageKind
    {
        return $this->route('kind');
    }

    /** @return array{subject: string, body: string} on one line each, as a text sends them */
    public function words(): array
    {
        return array_map(fn (string $field) => trim(preg_replace('/\s+/', ' ', (string) $this->input($field))), ['subject' => 'subject', 'body' => 'body']);
    }
}
