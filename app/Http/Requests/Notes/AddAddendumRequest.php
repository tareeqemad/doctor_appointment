<?php

namespace App\Http\Requests\Notes;

use Illuminate\Foundation\Http\FormRequest;

/** What to add to a signed note. */
class AddAddendumRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:5000']];
    }
}
