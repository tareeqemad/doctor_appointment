<?php

namespace App\Http\Controllers\Inbox;

use App\Actions\Tasks\TextOpenTimes;
use App\Enums\VisitMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inbox\FindTimesToTextRequest;
use App\Http\Requests\Inbox\TextTimesRequest;
use App\Http\Requests\Inbox\TextTimesToManyRequest;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Provider;
use App\Models\Task;
use App\Services\TimesToOffer;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * "Text times" in the inbox (TextOpenTimes): preview the times and the very text for one task, send
 * exactly those, or send each selected task's patient times for their usual visit in one go.
 */
class TextTimesController extends Controller
{
    /** The times that would be offered and the text, as JSON (nothing is sent). */
    public function preview(FindTimesToTextRequest $request, Task $task, TimesToOffer $timesToOffer, TextOpenTimes $textOpenTimes): JsonResponse
    {
        $textOpenTimes->ensureCanText($task);

        $type = AppointmentType::firstWhere('code', $request->input('appointment_type'));
        $provider = $request->filled('provider') ? Provider::firstWhere('ulid', $request->input('provider')) : null;
        $times = TextOpenTimes::resolve($timesToOffer->suggest($type, $provider, $task));

        return response()->json([
            'times' => $times->map(fn (array $time) => [
                'starts_at' => $time['starts_at']->toIso8601String(),
                'provider' => $time['provider']->ulid,
                'location' => $time['location']->ulid,
                'when' => $time['starts_at']->setTimezone($time['location']->timezone)->format('D, M j g:i A'),
                'with' => $time['provider']->full_name,
            ])->values(),
            'message' => $times->isEmpty() ? null : TextOpenTimes::message(Organization::current()->name, $times, '[link]', $request->boolean('tried_calling'), $task->patient),   // as they'll read it
        ]);
    }

    public function send(TextTimesRequest $request, Task $task, TextOpenTimes $textOpenTimes): RedirectResponse
    {
        $providers = Provider::whereIn('ulid', collect($request->input('times'))->pluck('provider'))->get()->keyBy('ulid');
        $locations = Location::whereIn('ulid', collect($request->input('times'))->pluck('location'))->get()->keyBy('ulid');

        $offers = $textOpenTimes->handle(
            $task,
            AppointmentType::firstWhere('code', $request->input('appointment_type')),
            VisitMode::from($request->input('visit_mode')),
            collect($request->input('times'))->map(fn (array $time) => [
                'provider' => $providers[$time['provider']],
                'location' => $locations[$time['location']],
                'starts_at' => CarbonImmutable::parse($time['starts_at'])->utc(),
            ]),
            $request->boolean('tried_calling'),
        );

        return back()->with('success', "Texted {$offers->count()} times. If they don't pick one by tomorrow, it comes back here.");
    }

    /** Each selected task's patient gets times for their usual visit; the ones that can't are listed with why. */
    public function sendToMany(TextTimesToManyRequest $request, TextOpenTimes $textOpenTimes): RedirectResponse
    {
        $skipped = collect();
        $sent = 0;

        Task::with('patient')->whereIn('ulid', $request->input('tasks'))->orderBy('id')->get()->each(function (Task $task) use ($textOpenTimes, $skipped, &$sent) {
            try {
                $textOpenTimes->withUsualVisit($task);
                $sent++;
            } catch (ValidationException $cannot) {
                $skipped->push(($task->patient?->full_name ?? 'Unknown caller').': '.collect($cannot->errors())->flatten()->first());
            }
        });

        $message = "Texted times to {$sent}.".($skipped->isEmpty() ? '' : ' Not sent to '.$skipped->count().': '.$skipped->implode('; ').'.');

        return back()->with($sent > 0 ? 'success' : 'error', $message);
    }
}
