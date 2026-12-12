<?php

use App\Http\Controllers\CommerceDocumentsController;
use App\Http\Controllers\MemberBillingController;
use App\Http\Controllers\StoreController;
use Illuminate\Support\Facades\Route;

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
