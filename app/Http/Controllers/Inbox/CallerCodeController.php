<?php

namespace App\Http\Controllers\Inbox;

use App\Actions\Identity\CannotVerify;
use App\Actions\Identity\CheckVerificationCode;
use App\Actions\Identity\SendVerificationCode;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Before the front desk discusses anything on a callback that looks off (CallerRisk): text a code
 * to the phone on the linked chart and have the person on the line read it back. Proves they hold
 * the chart's phone, whatever number they called from or asked to be called on.
 */
class CallerCodeController extends Controller
{
    public function send(Task $task, SendVerificationCode $send): RedirectResponse
    {
        $patient = $this->linkedPatient($task);

        try {
            $phone = $send->handle($patient, $task);
        } catch (CannotVerify $cannot) {
            throw ValidationException::withMessages(['code' => $cannot->getMessage()]);
        }

        return back()->with('success', "Code texted to their phone {$phone}. Ask them to read it to you.");
    }

    public function check(Request $request, Task $task, CheckVerificationCode $check): RedirectResponse
    {
        $this->linkedPatient($task);
        $input = $request->validate(['code' => ['required', 'string', 'regex:/^\s*\d{4,8}\s*$/']]);

        try {
            $isRight = $check->handle($task, $input['code']);
        } catch (CannotVerify $cannot) {
            throw ValidationException::withMessages(['code' => $cannot->getMessage()]);
        }

        return $isRight
            ? back()->with('success', 'Confirmed: they hold the phone on the chart.')
            : throw ValidationException::withMessages(['code' => "That's not the code. Ask them to read it again."]);
    }

    private function linkedPatient(Task $task): Patient
    {
        abort_if($task->status === TaskStatus::Done, 409, 'Already done.');

        return $task->patient ?? throw ValidationException::withMessages(['code' => 'Link the caller to a chart first.']);
    }
}
