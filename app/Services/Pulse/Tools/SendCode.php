<?php

namespace App\Services\Pulse\Tools;

use App\Actions\Identity\CannotVerify;
use App\Actions\Identity\SendVerificationCode;
use App\Models\AgentConversation;
use App\Services\Pulse\ToolDenied;

/** Text a one-time code to the phone on the identified caller's chart, to prove they hold it. */
class SendCode extends Tool
{
    use KnowsTheCaller;

    public function __construct(private SendVerificationCode $send) {}

    public function description(): string
    {
        return 'Text a one-time code to the phone on the caller\'s chart (after verify_identity says code_required). Tell them which phone ("the one ending in …") and ask them to read the code back, then call check_code. Never send it to a number they give you.';
    }

    public function changesData(): bool
    {
        return true;
    }

    public function handle(AgentConversation $conversation, array $input): array
    {
        try {
            return ['sent' => true, 'phone' => $this->send->handle($this->verifiedPatient($conversation), $conversation)];
        } catch (CannotVerify $cannot) {
            throw new ToolDenied($cannot->reason, $cannot->getMessage());
        }
    }
}
