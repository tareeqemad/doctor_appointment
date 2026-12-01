<?php

namespace App\Http\Controllers\Booking;

use App\Actions\Identity\CannotVerify;
use App\Actions\Identity\CheckBookingCode;
use App\Actions\Identity\SendBookingCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\BookOnlineRequest;
use App\Support\BlindIndex;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The booking page confirms the patient's number before booking: a code texted to it, typed back.
 * A confirmed number is kept in this browser's session for a while (BookOnlineRequest), never in
 * the URL. JSON: the page asks without leaving the form.
 */
class BookingCodeController extends Controller
{
    public function send(Request $request, SendBookingCode $sendCode): JsonResponse
    {
        $phone = $this->phone($request);

        try {
            $sendCode->handle($phone);
        } catch (CannotVerify $refused) {
            return response()->json(['message' => $refused->getMessage(), 'errors' => ['code' => [$refused->getMessage()]]], 422);
        }

        return response()->json(['sent_to' => 'ending in '.substr($phone, -4)]);
    }

    public function check(Request $request, CheckBookingCode $checkCode): JsonResponse
    {
        $phone = $this->phone($request);
        $request->validate(['code' => ['required', 'string', 'max:10']]);

        try {
            $isRight = $checkCode->handle($phone, $request->input('code'));
        } catch (CannotVerify $refused) {
            return response()->json(['message' => $refused->getMessage(), 'errors' => ['code' => [$refused->getMessage()]]], 422);
        }

        if (! $isRight) {
            return response()->json(['message' => "That code isn't right.", 'errors' => ['code' => ["That code isn't right."]]], 422);
        }

        $request->session()->put(BookOnlineRequest::SESSION_KEY, ['hash' => BlindIndex::phone($phone), 'at' => now()->getTimestamp()]);

        return response()->json(['confirmed' => true]);
    }

    /** The number as the form sent it, in E.164 (validated the way BookOnlineRequest does). */
    private function phone(Request $request): string
    {
        $request->merge(['phone' => BlindIndex::normalizePhone(trim((string) $request->input('phone')))]);
        $request->validate(['phone' => ['required', 'string', 'regex:/^\+1\d{10}$/']], ['phone.regex' => 'Enter a 10-digit US mobile number.']);

        return $request->input('phone');
    }
}
