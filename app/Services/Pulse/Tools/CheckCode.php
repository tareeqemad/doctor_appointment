<?php

namespace App\Services\Pulse\Tools;

use App\Actions\Identity\CannotVerify;
use App\Actions\Identity\CheckVerificationCode;
use App\Models\AgentConversation;
use App\Services\Pulse\Schema\Param;
use App\Services\Pulse\ToolDenied;

/** The caller reads back the texted code; right, and their visits can be read and changed. */
class CheckCode extends Tool
{
    use KnowsTheCaller;

    public function __construct(private CheckVerificationCode $check) {}

    public function description(): string
    {
        return 'Check the code the caller reads back from the text send_code sent. After 3 wrong codes, offer a callback.';
    }

    public function parameters(): array
    {
        return [Param::string('code')->required()->max(10)->rule('regex:/^\s*\d{4,8}\s*$/')->describe('The digits they read out.')];
    }

    public function changesData(): bool
    {
        return true;
    }

    public function handle(AgentConversation $conversation, array $input): array
    {
        $this->verifiedPatient($conversation);

        try {
            return ['confirmed' => $this->check->handle($conversation, $input['code'])];
        } catch (CannotVerify $cannot) {
            throw new ToolDenied($cannot->reason, $cannot->getMessage());
        }
    }
}
