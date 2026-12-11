<?php

use App\Http\Controllers\Api\CommerceWebhookController;
use App\Http\Controllers\Api\IntegrationWebhookController;
use App\Http\Controllers\Api\PluginApiController;
use App\Http\Controllers\Api\PluginWebhookController;
use App\Http\Controllers\Api\V1Controller;
use App\Http\Controllers\Api\WebhooksApiController;
use App\Http\Controllers\DiscordInteractionsController;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\RequireApiScope;
use App\Support\OpenApi;
use Illuminate\Support\Facades\Route;

// The REST API (docs/api.md). Prefixed /api by the framework.
// The API's description: public, it holds no data.
Route::get('/v1/openapi.json', fn () => response()->json(OpenApi::document(), 200, [], JSON_UNESCAPED_SLASHES))->middleware('throttle:30,1');

Route::prefix('v1')->middleware(['throttle:clubarr-api', AuthenticateApiKey::class])->group(function () {
    Route::get('/status', [V1Controller::class, 'status'])->middleware(RequireApiScope::class.':status:read');
    Route::get('/health', [V1Controller::class, 'health'])->middleware(RequireApiScope::class.':status:read');
    Route::get('/members', [V1Controller::class, 'members'])->middleware(RequireApiScope::class.':members:read');
    Route::get('/invitations', [V1Controller::class, 'invitations'])->middleware(RequireApiScope::class.':invitations:read');
    Route::post('/invitations', [V1Controller::class, 'createInvitation'])->middleware(['throttle:clubarr-api-write', RequireApiScope::class.':invitations:write']);
    Route::get('/webhooks', [WebhooksApiController::class, 'index'])->middleware(RequireApiScope::class.':webhooks:manage');
    Route::post('/webhooks', [WebhooksApiController::class, 'store'])->middleware(['throttle:clubarr-api-write', RequireApiScope::class.':webhooks:manage']);
    Route::delete('/webhooks/{endpoint}', [WebhooksApiController::class, 'destroy'])->middleware(RequireApiScope::class.':webhooks:manage');
    // Endpoints plugins add (SDK apiRoute), each behind its own scope.
    Route::match(['GET', 'POST'], '/plugins/{vendor}/{name}/{path?}', PluginApiController::class)->where(['vendor' => '[a-z0-9-]+', 'name' => '[a-z0-9-]+', 'path' => '[a-z0-9/-]*']);
});

// Discord's slash commands: Discord posts here, signed with the application's key.
Route::post('/discord/interactions', DiscordInteractionsController::class)->middleware('throttle:60,1');

// Inbound integration notifications: separate per-provider bearer secrets, not Clubarr API keys.
Route::post('/commerce/webhooks/{gateway}/{account}', CommerceWebhookController::class)->whereIn('gateway', ['stripe', 'paypal', 'fake'])->whereUlid('account')->middleware('throttle:120,1');
Route::post('/plugin-webhooks/{vendor}/{name}/{endpoint}', PluginWebhookController::class)
    ->where(['vendor' => '[a-z0-9][a-z0-9-]{1,40}', 'name' => '[a-z0-9][a-z0-9-]{1,40}', 'endpoint' => '[a-z0-9][a-z0-9-]{0,59}'])
    ->middleware('throttle:120,1,plugin-webhooks');
Route::post('/integrations/{provider}/webhook', IntegrationWebhookController::class)->whereIn('provider', ['seerr', 'sonarr', 'radarr'])->middleware('throttle:30,1');
