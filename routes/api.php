<?php

use App\Http\Controllers\Api\V1\AgentConversationController;
use App\Http\Controllers\Api\V1\AgentToolController;
use Illuminate\Support\Facades\Route;

/*
 | The API for Pulse, the AI receptionist (a separate service). A bearer token per clinic
 | (api_clients) picks the clinic; every tool call is logged. See App\Services\Pulse\PulseToolbox.
 */
Route::prefix('v1/agent')->middleware(['api-client:agent', 'throttle:240,1'])->group(function () {
    Route::post('conversations', [AgentConversationController::class, 'store']);
    Route::post('conversations/{conversation:ulid}/messages', [AgentConversationController::class, 'message']);
    Route::post('conversations/{conversation:ulid}/end', [AgentConversationController::class, 'end']);
    Route::post('conversations/{conversation:ulid}/tools/{tool}', AgentToolController::class);
});
