<?php

namespace App\Http\Requests\Settings;

/** Settings → Patient texts. */
class UpdatePatientTextsRequest extends SettingsPageRequest
{
    public const FIELDS = ['reminder_hours'];

    protected function fieldRules(): array
    {
        return ['reminder_hours' => ['required', 'integer', 'between:0,168']];
    }
}
