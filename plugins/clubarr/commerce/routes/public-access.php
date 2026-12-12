<?php

use App\Commerce\Invitations\GiftClaims;
use App\Http\Controllers\GiftClaimController;
use Illuminate\Support\Facades\Route;

Route::prefix('claim/{token}')->where(['token' => GiftClaims::TOKEN_PATTERN])->name('gift-claim')->group(function () {
    Route::get('/', [GiftClaimController::class, 'show'])->middleware('throttle:30,1,gift-claim')->name('');
    Route::post('/', [GiftClaimController::class, 'claim'])->middleware(['auth', 'throttle:10,1,gift-claim-go'])->name('.go');
    Route::post('/register', [GiftClaimController::class, 'register'])->middleware(['guest', 'throttle:5,1,gift-claim-register'])->name('.register');
    Route::post('/resend', [GiftClaimController::class, 'resend'])->middleware(['auth', 'throttle:3,10,gift-claim-resend'])->name('.resend');
    Route::get('/verify/{user}/{hash}', [GiftClaimController::class, 'verify'])->whereNumber('user')->where('hash', '[a-f0-9]{40}')
        ->middleware(['signed', 'throttle:10,1,gift-claim-verify'])->name('.verify');
});
