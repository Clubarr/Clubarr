<?php

use App\Http\Controllers\Api\PluginApiController;
use App\Http\Controllers\Api\V1Controller;
use App\Http\Controllers\DiscordInteractionsController;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\RequireApiScope;
use Illuminate\Support\Facades\Route;

// The REST API (docs/api.md). Prefixed /api by the framework.
Route::prefix('v1')->middleware(['throttle:clubarr-api', AuthenticateApiKey::class])->group(function () {
    Route::get('/status', [V1Controller::class, 'status'])->middleware(RequireApiScope::class.':status:read');
    Route::get('/health', [V1Controller::class, 'health'])->middleware(RequireApiScope::class.':status:read');
    Route::get('/members', [V1Controller::class, 'members'])->middleware(RequireApiScope::class.':members:read');
    Route::get('/invitations', [V1Controller::class, 'invitations'])->middleware(RequireApiScope::class.':invitations:read');
    Route::post('/invitations', [V1Controller::class, 'createInvitation'])->middleware(['throttle:clubarr-api-write', RequireApiScope::class.':invitations:write']);
    // Endpoints plugins add (SDK apiRoute), each behind its own scope.
    Route::match(['GET', 'POST'], '/plugins/{vendor}/{name}/{path?}', PluginApiController::class)->where(['vendor' => '[a-z0-9-]+', 'name' => '[a-z0-9-]+', 'path' => '[a-z0-9/-]*']);
});

// Discord's slash commands: Discord posts here, signed with the application's key.
Route::post('/discord/interactions', DiscordInteractionsController::class)->middleware('throttle:60,1');
