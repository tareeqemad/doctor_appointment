<?php

namespace App\Http\Requests\Settings;

use App\Enums\PeopleTerm;
use App\Enums\VisitTerm;
use Illuminate\Validation\Rule;

/** Settings → Words & display. */
class UpdateDisplaySettingsRequest extends SettingsPageRequest
{
    public const FIELDS = ['people_term', 'visit_term', 'show_mrn'];

    protected function fieldRules(): array
    {
        return [
            'people_term' => ['required', Rule::enum(PeopleTerm::class)],
            'visit_term' => ['required', Rule::enum(VisitTerm::class)],
            'show_mrn' => ['required', 'boolean'],
        ];
    }
}
