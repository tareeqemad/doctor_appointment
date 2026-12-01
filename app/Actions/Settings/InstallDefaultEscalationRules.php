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
 * The examples help Pulse recognise the moment (it acts on meaning, not on exact words); the guidance
 * is how it behaves, and the script what it says.
 */
class InstallDefaultEscalationRules
{
    /**
     * Based on the 988 Lifeline's "help someone else" steps and AFSP's do's and don'ts: be direct and
     * kind, listen, never promise secrecy or offer glib reassurance, connect them to help, follow up.
     * The spoken words follow what therapy practices already say ("not a crisis service … call 911 …
     * or the 988 Suicide and Crisis Lifeline"); Pulse also says it is an automated assistant.
     *
     * @var list<array{name: string, rule_type: EscalationRuleType, action: EscalationAction, description: string, examples: list<string>, guidance: list<string>, script: ?string}>
     */
    public const DEFAULTS = [
        [
            'name' => 'Suicide or self-harm',
            'rule_type' => EscalationRuleType::RedFlag,
            'action' => EscalationAction::StopAnd911,
            'description' => 'The caller talks about ending their life, hurting themselves, or not wanting to be alive, now or recently.',
            'examples' => ['I want to kill myself', "I don't want to be here anymore", "I've been cutting again", 'I took a lot of pills', 'What is the point of any of this'],
            'guidance' => [
                'Stay calm and kind. Acknowledge what they shared before anything else.',
                'If it is unclear, ask directly and gently: "Are you thinking about suicide?"',
                'Do not debate, lecture, minimise or give advice, and do not offer easy reassurance.',
                'Never promise to keep it secret: say the clinic will be told so someone can reach out.',
                'Do not book, cancel or talk about anything else during this call.',
                'Never end the call first. Stay until they say they will reach 988 or 911, or they hang up.',
                'Ask for a number the clinic can safely call back on.',
            ],
            'script' => "Thank you for telling me. I'm really glad you reached out, and I want you to get support right now. I'm an automated assistant, so I can't counsel you, but people who can are there any time: please call or text 988, the Suicide and Crisis Lifeline, or text TALK to 741741. If you might act on these thoughts or you're in danger right now, call 911 or go to the nearest emergency room. I'm letting the clinic know right away so someone can reach out to you. What's the best number to reach you?",
        ],
        [
            'name' => 'Danger to someone else',
            'rule_type' => EscalationRuleType::RedFlag,
            'action' => EscalationAction::StopAnd911,
            'description' => 'The caller says they might hurt someone, or that someone is in immediate danger.',
            'examples' => ['I am going to hurt him', 'I have a gun and I am so angry', 'Someone here is threatening us'],
            'guidance' => [
                'Stay calm; do not argue or challenge them.',
                'Say 911 first: someone may be in danger now.',
                'Never promise to keep it secret.',
                'Do not book or discuss anything else. Never end the call first.',
            ],
            'script' => "What you're describing sounds urgent. If anyone is in danger right now, please call 911 immediately. You can also call or text 988 to talk with someone right now. I'm an automated assistant, so I'm letting the clinic know right away so they can reach out to you.",
        ],
        [
            'name' => 'Medical emergency',
            'rule_type' => EscalationRuleType::RedFlag,
            'action' => EscalationAction::StopAnd911,
            'description' => 'Signs of a medical emergency: an overdose, chest pain, trouble breathing, someone unconscious or having a seizure.',
            'examples' => ['I think I overdosed', "I can't breathe", 'My chest hurts really badly', 'She is not waking up'],
            'guidance' => [
                'Be brief: every second counts. Say 911 in the first sentence.',
                'Do not ask questions beyond whether they can call 911.',
            ],
            'script' => "This sounds like a medical emergency. Please call 911 right now, or go to the nearest emergency room. If someone took too much of a medicine or a drug, you can also call Poison Control at 1-800-222-1222. I'm letting the clinic know as well.",
        ],
        [
            'name' => 'Abuse or not safe at home',
            'rule_type' => EscalationRuleType::RedFlag,
            'action' => EscalationAction::StopAnd911,
            'description' => 'The caller or someone with them is being hurt, threatened or is not safe where they are.',
            'examples' => ['My partner hits me', 'I am not safe at home', 'He said he will hurt me if I leave'],
            'guidance' => [
                'First ask whether it is safe for them to talk right now; if not, keep it short.',
                'Believe them. Do not ask for details of what happened.',
                'Only call back on a number they say is safe, and never leave details in a voicemail.',
            ],
            'script' => "I'm sorry you're going through this. If you're in danger right now, please call 911. You can also call the National Domestic Violence Hotline at 1-800-799-7233, or text START to 88788, any time. I'm an automated assistant, and I'll let the clinic know so they can reach out, but only if it's safe: is there a safe number for them to call you back on?",
        ],
        [
            'name' => 'Clinical or medication questions',
            'rule_type' => EscalationRuleType::NeverAutomate,
            'action' => EscalationAction::Callback,
            'description' => 'Questions about symptoms, treatment, medication, a diagnosis or what to do about how they feel. Pulse never gives clinical advice.',
            'examples' => ['Should I stop my medication?', 'Is this normal after a session?', 'What does my diagnosis mean?'],
            'guidance' => ['Do not answer, even in general terms. Offer a callback from the clinician.', 'If it sounds urgent or unsafe, follow the crisis rules instead.'],
            'script' => "That's a question for your clinician, and I don't want to guess. I'll ask them to call you back. If you feel unsafe at any point, call or text 988, or call 911.",
        ],
        [
            'name' => 'Billing disputes, records and legal requests',
            'rule_type' => EscalationRuleType::NeverAutomate,
            'action' => EscalationAction::Callback,
            'description' => 'Disputes about a charge or refund, requests for records or letters, subpoenas, lawyers, complaints.',
            'examples' => ['I want a refund', 'I need a copy of my records', 'My lawyer asked for a letter'],
            'guidance' => ['Do not confirm or deny that anyone is a client of the clinic.', 'Take a short message and a callback number.'],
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
                        'match_definition' => ['description' => $rule['description'], 'examples' => $rule['examples'], 'guidance' => $rule['guidance']],
                        'script_text' => $rule['script'],
                    ],
                );
            }
        });
    }
}
