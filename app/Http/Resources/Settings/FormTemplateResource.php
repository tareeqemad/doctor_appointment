<?php

namespace App\Http\Resources\Settings;

use App\Models\FormTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A form as Settings → Forms lists and edits it: what it asks now (its latest version), and how much it's used.
 *
 * @mixin FormTemplate
 */
class FormTemplateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...$this->only('ulid', 'name', 'is_for_new_patients', 'is_active'),
            'version' => $this->latestVersion->version,
            'fields' => $this->latestVersion->fields,
            'needs_signature' => $this->latestVersion->needs_signature,
            'questions' => collect($this->latestVersion->fields)->where('type', '<>', 'text')->count(),
            'waiting' => $this->waiting_count ?? 0,
            'done' => $this->done_count ?? 0,
        ];
    }
}
