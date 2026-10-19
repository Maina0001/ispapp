<?php

use Illuminate\Support\Facades\Route;
use Modules\Customer\Http\Controllers\PortalController;

Route::prefix('portal')->name('portal.')->middleware('web')->group(function () {

    // --- Views ---
    Route::get('/',          [PortalController::class, 'plans'])->name('home');
    Route::get('/plans',     [PortalController::class, 'plans'])->name('plans');
    Route::get('/voucher',   [PortalController::class, 'voucher'])->name('voucher');
    Route::get('/wait/{checkoutId}',   [PortalController::class, 'wait'])->name('wait');
    Route::get('/success/{checkoutId}',[PortalController::class, 'success'])->name('success');
    Route::get('/error',     [PortalController::class, 'error'])->name('error');

    // --- Actions ---
    Route::post('/checkout',    [PortalController::class, 'checkout'])->name('checkout');
    Route::get('/status/{checkoutId}', [PortalController::class, 'status'])->name('status');
    Route::post('/voucher',     [PortalController::class, 'redeemVoucher'])->name('voucher.redeem');
    Route::post('/reconnect',   [PortalController::class, 'reconnect'])->name('reconnect');
    Route::post('/free-trial',  [PortalController::class, 'freeTrial'])->name('free-trial');
});