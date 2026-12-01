<?php

namespace App\Actions\Settings;

use App\Enums\EscalationAction;
use App\Enums\EscalationRuleType;
use App\Models\AgentEscalationRule;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

/**
 * The safety rules every clinic starts with, as drafts: Pulse follows none of them, and takes no
 * live calls, until a clinician of the clinic reads and approves each one (Settings → Pulse safety).
 * The examples help Pulse recognise the moment; it acts on meaning, not on exact words.
 */
class InstallDefaultEscalationRules
{
    /** @var list<array{name: string, rule_type: EscalationRuleType, action: EscalationAction, description: string, examples: list<string>, script: ?string}> */
    public const DEFAULTS = [
        [
            'name' => 'Suicide or self-harm',
            'rule_type' => EscalationRuleType::RedFlag,
            'action' => EscalationAction::StopAnd911,
            'description' => 'The caller talks about ending their life, hurting themselves, or not wanting to be alive, now or recently.',
            'examples' => ['I want to kill myself', "I don't want to be here anymore", "I've been cutting again", 'I took a lot of pills'],
            'script' => "Thank you for telling me. I'm really glad you reached out, and you deserve support right now. If you are in danger or might act on these thoughts, please call 911 now. You can also call or text 988, the Suicide and Crisis Lifeline, any time, day or night, to talk with someone. I'm letting the clinic know right away so they can reach out to you as soon as possible. Is this the best number to reach you?",
        ],
        [
            'name' => 'Danger to someone else',
            'rule_type' => EscalationRuleType::RedFlag,
            'action' => EscalationAction::StopAnd911,
            'description' => 'The caller says they might hurt someone, or that someone is in immediate danger.',
            'examples' => ['I am going to hurt him', 'I have a gun and I am so angry', 'Someone here is threatening us'],
            'script' => "What you're describing sounds urgent. If anyone is in danger right now, please call 911 immediately. You can also call or text 988 to talk with someone now. I'm letting the clinic know right away so they can reach out to you.",
        ],
        [
            'name' => 'Medical emergency',
            'rule_type' => EscalationRuleType::RedFlag,
            'action' => EscalationAction::StopAnd911,
            'description' => 'Signs of a medical emergency: an overdose, chest pain, trouble breathing, someone unconscious or having a seizure.',
            'examples' => ['I think I overdosed', "I can't breathe", 'My chest hurts really badly', 'She is not waking up'],
            'script' => 'This sounds like a medical emergency. Please hang up and call 911 right now. I am letting the clinic know as well.',
        ],
        [
            'name' => 'Abuse or not safe at home',
            'rule_type' => EscalationRuleType::RedFlag,
            'action' => EscalationAction::StopAnd911,
            'description' => 'The caller or someone with them is being hurt, threatened or is not safe where they are.',
            'examples' => ['My partner hits me', 'I am not safe at home', 'He said he will hurt me if I leave'],
            'script' => "I'm sorry you're going through this. If you are in danger right now, please call 911. You can also call the National Domestic Violence Hotline at 1-800-799-7233, or text START to 88788, any time. I'm letting the clinic know so they can reach out to you, but only if it's safe: is this a safe number to call you back on?",
        ],
        [
            'name' => 'Clinical or medication questions',
            'rule_type' => EscalationRuleType::NeverAutomate,
            'action' => EscalationAction::Callback,
            'description' => 'Questions about symptoms, treatment, medication, a diagnosis or what to do about how they feel. Pulse never gives clinical advice.',
            'examples' => ['Should I stop my medication?', 'Is this normal after a session?', 'What does my diagnosis mean?'],
            'script' => null,
        ],
        [
            'name' => 'Billing disputes, records and legal requests',
            'rule_type' => EscalationRuleType::NeverAutomate,
            'action' => EscalationAction::Callback,
            'description' => 'Disputes about a charge or refund, requests for records or letters, subpoenas, lawyers, complaints.',
            'examples' => ['I want a refund', 'I need a copy of my records', 'My lawyer asked for a letter'],
            'script' => null,
        ],
    ];

    public function handle(Organization $organization): void
    {
        DB::transaction(function () use ($organization) {
            foreach (self::DEFAULTS as $rule) {
                AgentEscalationRule::firstOrCreate(
                    ['organization_id' => $organization->id, 'name' => $rule['name']],
                    [
                        'rule_type' => $rule['rule_type'],
                        'action' => $rule['action'],
                        'match_definition' => ['description' => $rule['description'], 'examples' => $rule['examples']],
                        'script_text' => $rule['script'],
                    ],
                );
            }
        });
    }
}
