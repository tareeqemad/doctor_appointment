<?php

namespace Database\Seeders;

use App\Enums\Feature;
use App\Models\Plan;
use Illuminate\Database\Seeder;

/** Starting plans (prices are placeholders; change them in Platform → Plans). Safe to run again. */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            'starter' => ['Starter', 'Online booking and the AI text agent.', 14900, 150, 300, [Feature::WebBooking, Feature::SmsAgent]],
            'growth' => ['Growth', 'Adds the AI phone agent and data import.', 24900, 400, 600, [Feature::WebBooking, Feature::SmsAgent, Feature::VoiceAgent, Feature::DataImport]],
            'practice' => ['Practice', 'Everything, with more minutes and API access.', 34900, 800, 1000, Feature::cases()],
        ];

        $order = 0;
        foreach ($plans as $code => [$name, $description, $price, $minutes, $texts, $features]) {
            $plan = Plan::updateOrCreate(['code' => $code], [
                'name' => $name,
                'description' => $description,
                'price_per_provider_cents' => $price,
                'included_ai_minutes' => $minutes,
                'included_sms_segments' => $texts,
                'ai_minute_overage_cents' => 25,
                'sms_segment_overage_cents' => 3,
                'trial_days' => 14,
                'sort_order' => $order += 10,
            ]);

            foreach ($features as $feature) {
                $plan->features()->firstOrCreate(['feature' => $feature]);
            }
        }
    }
}
