<?php

use App\Commerce\Invitations\GiftClaims;
use App\Http\Controllers\ClaimAccountController;
use App\Http\Controllers\GiftClaimController;
use App\Http\Controllers\JoinController;
use App\Http\Controllers\MediaImageController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PlexReturnController;
use App\Http\Controllers\PublicAccessController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\SignInController;
use App\Http\Controllers\SingleSignOnController;
use App\Http\Middleware\ApplySiteLocale;
use App\Http\Middleware\HandleInertiaRequests;
use App\Services\Branding;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth.session', ApplySiteLocale::class, HandleInertiaRequests::class])->name('filament.app.')->group(function () {
    Route::get('/login', [SignInController::class, 'show'])->name('auth.login');
    Route::post('/login', [SignInController::class, 'store'])->middleware('throttle:5,1,clubarr-login');
    Route::post('/login/verify', [SignInController::class, 'verify'])->middleware('throttle:20,1,clubarr-login-verify');
    Route::post('/login/cancel', [SignInController::class, 'cancel'])->middleware('throttle:20,1,clubarr-login-cancel');
    Route::prefix('password-reset')->name('auth.password-reset.')->group(function () {
        Route::get('/request', [PasswordResetController::class, 'show'])->name('request');
        Route::post('/request', [PasswordResetController::class, 'send'])->middleware('throttle:2,1,password-reset-request');
        Route::get('/reset', [PasswordResetController::class, 'edit'])->middleware('signed')->name('reset');
        Route::post('/reset', [PasswordResetController::class, 'update'])->middleware(['signed', 'throttle:5,1,password-reset-update']);
    });
    Route::get('/sso/redirect', [SingleSignOnController::class, 'redirect'])->name('sso.redirect');
    Route::get('/sso/callback', [SingleSignOnController::class, 'callback'])->name('sso.callback');
    Route::get('/plex/return', PlexReturnController::class)->name('plex.return');
    Route::get('/join-posters/{key}', [MediaImageController::class, 'joinPoster'])->name('join-poster');
    Route::get('/brand/logo', function () {
        $logo = Branding::logo();
        abort_if($logo === null, 404);

        return response($logo['body'], 200, ['Content-Type' => $logo['type'], 'Cache-Control' => 'public, max-age=604800', 'X-Content-Type-Options' => 'nosniff']);
    })->name('logo');
    Route::prefix('claim/{token}')->where(['token' => GiftClaims::TOKEN_PATTERN])->name('gift-claim')->group(function () {
        Route::get('/', [GiftClaimController::class, 'show'])->middleware('throttle:30,1,gift-claim')->name('');
        Route::post('/', [GiftClaimController::class, 'claim'])->middleware(['auth', 'throttle:10,1,gift-claim-go'])->name('.go');
        Route::post('/register', [GiftClaimController::class, 'register'])->middleware(['guest', 'throttle:5,1,gift-claim-register'])->name('.register');
        Route::post('/resend', [GiftClaimController::class, 'resend'])->middleware(['auth', 'throttle:3,10,gift-claim-resend'])->name('.resend');
        Route::get('/verify/{user}/{hash}', [GiftClaimController::class, 'verify'])->whereNumber('user')->where('hash', '[a-f0-9]{40}')
            ->middleware(['signed', 'throttle:10,1,gift-claim-verify'])->name('.verify');
    });
    Route::post('/join/find', [JoinController::class, 'find'])->middleware('throttle:20,1,join-find')->name('join.find');
    Route::prefix('join')->where(['code' => '[A-Za-z0-9\-]{1,80}'])->group(function () {
        Route::get('/{code?}', [JoinController::class, 'show'])->middleware('throttle:20,1,join-lookup')->name('join');
        Route::post('/{code}', [JoinController::class, 'store'])->middleware('throttle:5,1,join-store')->name('join.store');
        Route::post('/{code}/own', [JoinController::class, 'useOwnAccount'])->middleware('throttle:20,1,join-own')->name('join.own');
        Route::post('/{code}/sign-out', [JoinController::class, 'signOut'])->middleware('throttle:20,1,join-sign-out')->name('join.sign-out');
        Route::post('/{code}/renew', [JoinController::class, 'renew'])->middleware('throttle:3,60,join-renew')->name('join.renew');
        Route::post('/{code}/plex', [JoinController::class, 'startPlex'])->middleware('throttle:10,1,join-plex-start')->name('join.plex.start');
        Route::post('/{code}/plex/check', [JoinController::class, 'checkPlex'])->middleware('throttle:30,1,join-plex-check')->name('join.plex.check');
    });
    Route::get('/setup', [SetupController::class, 'show'])->name('setup');
    Route::post('/setup', [SetupController::class, 'store'])->middleware('throttle:5,1,initial-setup')->name('setup.store');
    Route::get('/apply', [PublicAccessController::class, 'application'])->name('apply');
    Route::post('/apply', [PublicAccessController::class, 'apply'])->middleware('throttle:5,1,access-application')->name('apply.store');
    Route::get('/waitlist', [PublicAccessController::class, 'waitlist'])->name('waitlist');
    Route::post('/waitlist', [PublicAccessController::class, 'joinWaitlist'])->middleware('throttle:5,1,access-waitlist')->name('waitlist.store');
    Route::get('/waitlist/return/{entry}', [PublicAccessController::class, 'restorePage'])->middleware('signed')->name('waitlist.restore');
    Route::post('/waitlist/return/{entry}', [PublicAccessController::class, 'restore'])->middleware(['signed', 'throttle:5,1,waitlist-restore']);
    Route::get('/claim/{code}', [ClaimAccountController::class, 'show'])->middleware('throttle:20,1,claim-view')
        ->where('code', '[A-Za-z0-9\-]{1,80}')->name('claim');
    Route::post('/claim/{code}', [ClaimAccountController::class, 'store'])->middleware('throttle:5,1,claim-store')
        ->where('code', '[A-Za-z0-9\-]{1,80}')->name('claim.store');
    Route::get('/ticket/{token}', [PublicAccessController::class, 'ticket'])->middleware('throttle:20,1,guest-ticket-view')
        ->where('token', '[A-Za-z0-9]{40}')->name('ticket.guest');
    Route::post('/ticket/{token}', [PublicAccessController::class, 'reply'])->middleware('throttle:10,60,guest-ticket-reply')
        ->where('token', '[A-Za-z0-9]{40}')->name('ticket.guest.reply');
});
