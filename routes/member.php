<?php

use App\Http\Controllers\CommerceDocumentsController;
use App\Http\Controllers\DiscordLinkController;
use App\Http\Controllers\EmailChangeController;
use App\Http\Controllers\MediaImageController;
use App\Http\Controllers\MediaRequestsController;
use App\Http\Controllers\MemberAccessController;
use App\Http\Controllers\MemberBillingController;
use App\Http\Controllers\MemberClubController;
use App\Http\Controllers\MemberDevicesController;
use App\Http\Controllers\MemberHelpController;
use App\Http\Controllers\MemberInvitationsController;
use App\Http\Controllers\MemberProfileController;
use App\Http\Controllers\MemberSecurityController;
use App\Http\Controllers\MemberStartController;
use App\Http\Controllers\MemberTwoFactorController;
use App\Http\Controllers\MemberWishesController;
use App\Http\Controllers\PluginAssetController;
use App\Http\Controllers\PluginPageController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\SignInController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\StudioController;
use App\Http\Middleware\ApplySiteLocale;
use App\Http\Middleware\EnsureActiveMember;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RecordMemberActivity;
use App\Http\Middleware\ShowLandingPage;
use Illuminate\Support\Facades\Route;

Route::middleware([ShowLandingPage::class, 'auth', 'auth.session', EnsureActiveMember::class, ApplySiteLocale::class, HandleInertiaRequests::class, RecordMemberActivity::class])
    ->name('filament.app.')
    ->group(function () {
        Route::get('/plugin-assets/{vendor}/{name}/{asset}', PluginAssetController::class)
            ->where(['vendor' => '[a-z0-9][a-z0-9-]{1,40}', 'name' => '[a-z0-9][a-z0-9-]{1,40}', 'asset' => '[A-Za-z0-9_.-]+'])
            ->middleware('throttle:120,1,plugin-assets')->name('studio.plugin-assets');
        Route::get('/plugin-pages/{vendor}/{name}/{page}', [PluginPageController::class, 'member'])
            ->where(['vendor' => '[a-z0-9][a-z0-9-]{1,40}', 'name' => '[a-z0-9][a-z0-9-]{1,40}', 'page' => '[a-z0-9][a-z0-9-]{0,59}'])
            ->middleware('throttle:60,1,member-plugin-pages')->name('studio.plugin-pages');
        Route::post('/plugin-pages/{vendor}/{name}/{page}/actions/{action}', [PluginPageController::class, 'memberAction'])
            ->where(['vendor' => '[a-z0-9][a-z0-9-]{1,40}', 'name' => '[a-z0-9][a-z0-9-]{1,40}', 'page' => '[a-z0-9][a-z0-9-]{0,59}', 'action' => '[a-z0-9][a-z0-9-]{0,59}'])
            ->middleware('throttle:20,1,member-plugin-page-actions')->name('studio.plugin-page-actions');
        Route::get('/find', [StudioController::class, 'library'])->middleware('throttle:30,1,studio-library')->name('studio.find');
        Route::get('/my-stats', [StudioController::class, 'statistics'])->name('studio.stats');
        Route::get('/', [StudioController::class, 'member'])->name('studio.home');
        Route::get('/navigation/updates', [StudioController::class, 'navigation'])->middleware('throttle:30,1,member-navigation')->name('studio.navigation');
        Route::redirect('/home', '/');
        Route::redirect('/home/statistics', '/my-stats');
        Route::redirect('/my-stats/details', '/my-stats');
        Route::post('/logout', [SignInController::class, 'logout'])->name('auth.logout')->withoutMiddleware(EnsureActiveMember::class);
        Route::prefix('email-change-verification')->name('auth.email-change-verification.')->middleware(['signed', 'throttle:6,1,member-email'])->group(function () {
            Route::get('/verify/{id}/{email}', [EmailChangeController::class, 'verify'])->name('verify');
            Route::get('/verify/{id}/{email}/block', [EmailChangeController::class, 'block'])->name('block-verification');
        });
        Route::get('/profile', [MemberProfileController::class, 'show'])->name('auth.profile');
        Route::post('/profile/actions/{action}', [MemberProfileController::class, 'action'])
            ->whereIn('action', ['update', 'sessions', 'preferences', 'delete', 'family', 'remove-family', 'pause', 'resume', 'move'])
            ->middleware('throttle:10,1,member-profile')->name('profile.action');
        Route::post('/profile/notifications', [MemberProfileController::class, 'notifications'])->middleware('throttle:20,1,member-notifications')->name('profile.notifications');
        Route::post('/profile/notifications/read', [MemberProfileController::class, 'readNotification'])->middleware('throttle:30,1,member-notification-read')->name('profile.notifications.read');
        Route::post('/profile/theme', [MemberProfileController::class, 'theme'])->middleware('throttle:30,1,member-theme')->name('profile.theme');
        Route::post('/profile/locale', [MemberProfileController::class, 'locale'])->middleware('throttle:10,1,member-locale')->name('profile.locale');
        Route::post('/profile/history/forget', [MemberProfileController::class, 'forgetHistory'])->middleware('throttle:5,1,member-forget')->name('profile.history.forget');
        Route::prefix('profile/two-factor')->name('profile.two-factor.')->middleware('throttle:10,1,member-two-factor')->group(function () {
            Route::post('/start', [MemberTwoFactorController::class, 'start'])->name('start');
            Route::post('/enable', [MemberTwoFactorController::class, 'enable'])->name('enable');
            Route::post('/disable', [MemberTwoFactorController::class, 'disable'])->name('disable');
            Route::post('/recover', [MemberTwoFactorController::class, 'recover'])->name('recover');
        });
        Route::get('/my-access', [MemberAccessController::class, 'show'])->name('studio.access');
        Route::get('/my-billing', [MemberBillingController::class, 'show'])->name('studio.billing');
        Route::get('/my-billing/export', [MemberBillingController::class, 'export'])->middleware('throttle:5,1,billing-export')->name('studio.billing.export');
        Route::get('/my-billing/documents/{document}', [CommerceDocumentsController::class, 'mine'])->whereUlid('document')
            ->middleware('throttle:30,1,billing-document')->name('studio.billing.document');
        Route::get('/my-billing/documents/{document}/pdf', [CommerceDocumentsController::class, 'minePdf'])->whereUlid('document')
            ->middleware('throttle:10,1,billing-document-pdf')->name('studio.billing.document.pdf');
        Route::get('/my-billing/credit-notes/{note}', [CommerceDocumentsController::class, 'mineCreditNote'])->whereUlid('note')
            ->middleware('throttle:30,1,billing-document')->name('studio.billing.credit-note');
        Route::post('/my-billing/subscriptions/{subscription}/cancel', [MemberBillingController::class, 'cancel'])->whereUlid('subscription')
            ->middleware('throttle:6,1,billing-cancel')->name('studio.billing.cancel');
        Route::post('/my-billing/subscriptions/{subscription}/portal', [MemberBillingController::class, 'portal'])->whereUlid('subscription')
            ->middleware('throttle:10,1,billing-portal')->name('studio.billing.portal');
        Route::post('/my-billing/subscriptions/{subscription}/change', [MemberBillingController::class, 'change'])->whereUlid('subscription')
            ->middleware('throttle:6,1,billing-change')->name('studio.billing.change');
        Route::post('/my-billing/subscriptions/{subscription}/change/cancel', [MemberBillingController::class, 'cancelChange'])->whereUlid('subscription')
            ->middleware('throttle:6,1,billing-change')->name('studio.billing.change.cancel');
        Route::prefix('store')->name('store.')->group(function () {
            Route::get('/', [StoreController::class, 'index'])->name('index');
            Route::get('/{product}', [StoreController::class, 'product'])->whereUlid('product')->name('product');
            Route::get('/checkout/{price}', [StoreController::class, 'show'])->whereUlid('price')->name('checkout');
            Route::post('/checkout/{price}', [StoreController::class, 'start'])->whereUlid('price')->middleware('throttle:20,1,store-checkout')->name('start');
            Route::post('/checkout/{price}/promotion', [StoreController::class, 'promotionPreview'])->whereUlid('price')->name('promotion-preview');
            Route::post('/billing-profile', [StoreController::class, 'billingProfile'])->middleware('throttle:20,1,store-profile')->name('billing-profile');
            Route::get('/orders/{order}/status', [StoreController::class, 'status'])->middleware('throttle:40,1,store-status')->name('status');
            Route::get('/return/{order}', [StoreController::class, 'return'])->middleware('throttle:30,1,store-return')->name('return');
            Route::get('/fake-pay/{ref}', [StoreController::class, 'fakePay'])->where('ref', 'fake_[a-z0-9]{26}')->name('fake-pay');
            Route::post('/fake-pay/{ref}', [StoreController::class, 'fakeComplete'])->where('ref', 'fake_[a-z0-9]{26}')->middleware('throttle:20,1,store-fake-pay')->name('fake-complete');
        });
        Route::post('/my-access/{account}/check', [MemberAccessController::class, 'check'])->middleware('throttle:4,1,studio-access-check')->name('studio.access.check');
        Route::post('/my-access/{account}/password', [MemberAccessController::class, 'password'])->middleware('throttle:5,60,studio-access-password')->name('studio.access.password');
        Route::post('/my-access/{account}/claim', [MemberAccessController::class, 'claim'])->middleware('throttle:3,60,studio-access-claim')->name('studio.access.claim');
        Route::post('/my-access/link', [MemberAccessController::class, 'link'])->middleware('throttle:5,60,studio-access-link')->name('studio.access.link');
        Route::post('/my-access/extension', [MemberAccessController::class, 'extension'])->middleware('throttle:5,60,studio-access-extension')->name('studio.access.extension');
        Route::post('/my-access/events/{night}', [MemberAccessController::class, 'attendance'])->middleware('throttle:20,1,studio-access-attendance')->name('studio.access.attendance');
        Route::get('/get-started', [MemberStartController::class, 'show'])->name('studio.start');
        Route::post('/get-started/progress', [MemberStartController::class, 'progress'])->middleware('throttle:30,1,studio-start-progress')->name('studio.start.progress');
        Route::get('/invite', [MemberInvitationsController::class, 'show'])->name('studio.invite');
        Route::post('/invite', [MemberInvitationsController::class, 'store'])->middleware('throttle:5,1,studio-member-invite')->name('studio.invite.store');
        Route::get('/my-devices', [MemberDevicesController::class, 'show'])->name('studio.devices');
        Route::get('/my-devices/live', [MemberDevicesController::class, 'live'])->middleware('throttle:30,1,member-live-devices')->name('studio.devices.live');
        Route::get('/my-security', [MemberSecurityController::class, 'show'])->name('studio.security');
        Route::post('/my-security/session', [MemberSecurityController::class, 'endSession'])->middleware('throttle:20,1,member-security')->name('studio.security.session');
        Route::post('/my-security/sign-out-others', [MemberSecurityController::class, 'signOutOthers'])->middleware('throttle:10,1,member-security')->name('studio.security.sign-out-others');
        Route::post('/my-security/devices/{device}/report', [MemberSecurityController::class, 'report'])->middleware('throttle:5,60,member-security-report')->name('studio.security.report');
        Route::get('/my-security/export', [MemberSecurityController::class, 'export'])->middleware('throttle:5,60,member-security-export')->name('studio.security.export');
        Route::post('/my-devices/streams/stop', [MemberDevicesController::class, 'stop'])->middleware('throttle:10,60,studio-devices-stop')->name('studio.devices.stop');
        Route::get('/help', [MemberHelpController::class, 'show'])->name('studio.help');
        Route::post('/help', [MemberHelpController::class, 'store'])->middleware('throttle:5,60,studio-help-store')->name('studio.help.store');
        Route::post('/help/{ticket}/reply', [MemberHelpController::class, 'reply'])->middleware('throttle:10,60,studio-help-reply')->name('studio.help.reply');
        Route::post('/help/{ticket}/read', [MemberHelpController::class, 'read'])->middleware('throttle:30,1,studio-help-read')->name('studio.help.read');
        Route::post('/help/{ticket}/close', [MemberHelpController::class, 'close'])->middleware('throttle:20,1,studio-help-close')->name('studio.help.close');
        Route::get('/club', [MemberClubController::class, 'show'])->name('studio.club');
        Route::post('/club/posts', [MemberClubController::class, 'store'])->middleware('throttle:10,1440,studio-club-store')->name('studio.club.store');
        Route::post('/club/posts/{post}/comments', [MemberClubController::class, 'comment'])->middleware('throttle:40,1440,studio-club-comment')->name('studio.club.comment');
        Route::delete('/club/posts/{post}', [MemberClubController::class, 'delete'])->middleware('throttle:20,1,studio-club-delete')->name('studio.club.delete');
        Route::post('/club/posts/{post}/report', [MemberClubController::class, 'reportPost'])->middleware('throttle:20,1440,studio-club-report')->name('studio.club.report');
        Route::post('/club/reactions/{type}/{subject}', [MemberClubController::class, 'react'])->middleware('throttle:120,60,studio-club-react')->name('studio.club.react');
        Route::post('/club/wishes/{wish}/vote', [MemberClubController::class, 'vote'])->middleware('throttle:60,60,studio-club-vote')->name('studio.club.vote');
        Route::get('/wishes', [MemberWishesController::class, 'show'])->name('studio.wishes');
        Route::get('/wishes/lookup', [MemberWishesController::class, 'lookup'])->middleware('throttle:20,1,studio-wish-lookup')->name('studio.wishes.lookup');
        Route::post('/wishes', [MemberWishesController::class, 'store'])->middleware('throttle:5,1440,studio-wishes-store')->name('studio.wishes.store');
        Route::post('/wishes/{wish}/vote', [MemberWishesController::class, 'vote'])->middleware('throttle:60,60,studio-wishes-vote')->name('studio.wishes.vote');
        Route::get('/requests', [MediaRequestsController::class, 'requests'])->middleware('throttle:30,1')->name('studio.requests');
        Route::get('/requests/submissions/{key}', [MediaRequestsController::class, 'submission'])->where('key', '[a-f0-9]{32}')
            ->middleware('throttle:30,1,studio-request-submissions')->name('studio.requests.submission');
        Route::get('/requests/quote', [MediaRequestsController::class, 'quoteRequest'])->middleware('throttle:30,1')->name('studio.requests.quote');
        Route::get('/requests/title/{type}/{id}', [MediaRequestsController::class, 'title'])->where('type', 'movie|tv')->where('id', '[0-9]{1,9}')
            ->middleware('throttle:30,1')->name('studio.requests.title');
        Route::post('/requests/{mediaRequest}/read', [MediaRequestsController::class, 'read'])->whereNumber('mediaRequest')->middleware('throttle:30,1')->name('studio.requests.read');
        Route::get('/requests/{mediaRequest}/watch', [MediaRequestsController::class, 'watch'])->whereNumber('mediaRequest')->middleware('throttle:20,1')->name('studio.requests.watch');
        Route::post('/requests', [MediaRequestsController::class, 'storeRequest'])->middleware('throttle:20,60')->name('studio.requests.store');
        Route::get('/posters/{key}', [MediaImageController::class, 'poster'])->name('poster');
        Route::get('/posters/s/{key}', [MediaImageController::class, 'serverPoster'])->name('server-poster');
        Route::get('/tvdb/{file}', [MediaImageController::class, 'tvdb'])->where('file', '.+')->middleware('throttle:60,1,studio-tvdb-poster')->name('tvdb');
        Route::get('/tmdb/{file}', [MediaImageController::class, 'tmdb'])->name('tmdb');
        Route::get('/discord/connect', [DiscordLinkController::class, 'connect'])->name('discord.connect');
        Route::get('/discord/callback', [DiscordLinkController::class, 'callback'])->name('discord.callback');
        Route::post('/discord/disconnect', [DiscordLinkController::class, 'disconnect'])->name('discord.disconnect');
        Route::post('/push/subscribe', [PushController::class, 'subscribe'])->middleware('throttle:20,1')->name('push.subscribe');
        Route::post('/push/unsubscribe', [PushController::class, 'unsubscribe'])->middleware('throttle:20,1')->name('push.unsubscribe');
        Route::get('/push/inbox', [PushController::class, 'inbox'])->middleware('throttle:60,1')->name('push.inbox');
    });
