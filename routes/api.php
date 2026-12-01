<?php

use App\Http\Controllers\Api\V1\AgentConversationController;
use App\Http\Controllers\Api\V1\AgentToolController;
use Illuminate\Support\Facades\Route;

/*
 | The API for Pulse, the AI receptionist (a separate service). A bearer token per clinic
 | (api_clients) picks the clinic; each token has its own rate limit ('pulse'); every request has an
 | id; every write needs an Idempotency-Key; every error has one shape (App\Http\Responses\ApiError).
 | The tools themselves: App\Services\Pulse\Tools.
 */
Route::prefix('v1/agent')->name('api.v1.agent.')->middleware(['api-client:agent', 'throttle:pulse'])->group(function () {
    Route::get('tools', [AgentToolController::class, 'index'])->name('tools');

    Route::middleware('idempotent')->group(function () {
        Route::post('conversations', [AgentConversationController::class, 'store'])->name('conversations.store');
        Route::post('conversations/{conversation:ulid}/messages', [AgentConversationController::class, 'messages'])->name('conversations.messages');
        Route::post('conversations/{conversation:ulid}/tools/{tool}', [AgentToolController::class, 'run'])->name('tools.run');
    });
    Route::post('conversations/{conversation:ulid}/end', [AgentConversationController::class, 'end'])->name('conversations.end');
});
