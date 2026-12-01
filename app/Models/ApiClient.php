<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A system calling our API, e.g. the AI agent. Has no clinical read scope. */
class ApiClient extends Model
{
    use BelongsToOrganization, HasPublicUlid, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'last_used_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<AgentToolCall, $this> */
    public function toolCalls(): HasMany
    {
        return $this->hasMany(AgentToolCall::class);
    }

    /** @return HasMany<ApiIdempotencyKey, $this> */
    public function idempotencyKeys(): HasMany
    {
        return $this->hasMany(ApiIdempotencyKey::class);
    }
}
