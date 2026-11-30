<?php

namespace Database\Factories;

use App\Enums\Channel;
use App\Enums\ConversationStatus;
use App\Enums\Direction;
use App\Models\AgentConversation;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An inbound voice call that has ended.
 *
 * @extends Factory<AgentConversation>
 */
class AgentConversationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => fn () => Organization::query()->value('id') ?? Organization::factory(),
            'channel' => Channel::Voice,
            'direction' => Direction::Inbound,
            'status' => ConversationStatus::Ended,
            'llm_model' => 'gpt-realtime',
            'started_at' => now()->subMinutes(4),
            'ended_at' => now(),
        ];
    }
}
