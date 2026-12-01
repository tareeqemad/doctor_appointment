<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A Settings page saving its own fields (never anyone else's): FIELDS lists them, which also gives
 * the page its version (SaveSettings) and its history. Route middleware can:settings.manage.
 */
abstract class SettingsPageRequest extends FormRequest
{
    /** @var list<string> */
    public const FIELDS = [];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> the page's own rules */
    abstract protected function fieldRules(): array;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...$this->fieldRules(), 'version' => ['required', 'string', 'size:64']];
    }

    /** @return array<string, mixed> the page's fields, validated (no version) */
    public function values(): array
    {
        return collect($this->validated())->only(static::FIELDS)->all();
    }
}
