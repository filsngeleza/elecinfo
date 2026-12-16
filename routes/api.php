<?php

use App\Http\Controllers\Api\V1\ClientApiController;
use App\Http\Controllers\Api\V1\PublicApiController;
use Illuminate\Support\Facades\Route;

/*
 * API v1 pour la future application mobile ELECINFO. Réponses JSON, langue via l'en-tête Accept-Language (fr par défaut).
 * Documentation : docs/api.md
 */
Route::prefix('v1')->middleware(['throttle:api', 'api.locale'])->group(function () {
    Route::get('company', [PublicApiController::class, 'company']);
    Route::get('services', [PublicApiController::class, 'services']);
    Route::post('solar/simulate', [PublicApiController::class, 'simulate'])->middleware('throttle:simulator');
    Route::post('auth/token', [ClientApiController::class, 'token'])->middleware('throttle:login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::delete('auth/token', [ClientApiController::class, 'revoke']);
        Route::get('me', [ClientApiController::class, 'me']);
        Route::get('quote-requests', [ClientApiController::class, 'quoteRequests']);
        Route::get('quotes', [ClientApiController::class, 'quotes']);
        Route::get('tickets', [ClientApiController::class, 'tickets']);
        Route::get('tickets/{reference}', [ClientApiController::class, 'ticket']);
        Route::post('tickets', [ClientApiController::class, 'createTicket'])->middleware('throttle:forms');
    });
});
