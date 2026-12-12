<?php

use App\Http\Controllers\Api\CommerceWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/commerce/webhooks/{gateway}/{account}', CommerceWebhookController::class)->whereIn('gateway', ['stripe', 'paypal', 'fake'])->whereUlid('account')->middleware('throttle:120,1');
