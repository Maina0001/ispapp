<?php

use Illuminate\Support\Facades\Route;
use Modules\Customer\Http\Controllers\Api\V1\CustomerController;
use Modules\Customer\Http\Controllers\Api\V1\CustomerStatusController;
use Modules\Customer\Http\Controllers\Api\V1\HotspotStatusController;
use Modules\Payments\Http\Controllers\Api\V1\MpesaWebhookController;
use Modules\Payments\Http\Controllers\MpesaController;

/*
|--------------------------------------------------------------------------
| API v1
|--------------------------------------------------------------------------
|
| Three tiers:
|   1. Public hotspot endpoints — used by the captive portal (no auth)
|   2. Public payment webhook — called by Safaricom (no auth, no CSRF)
|   3. Admin endpoints — auth:sanctum protected
|
*/

Route::prefix('v1')->group(function () {

    // ─────────────────────────────────────────────────────────────────
    // 1. Public hotspot endpoints (walled garden)
    // ─────────────────────────────────────────────────────────────────

    Route::get('hotspot/status/{mac}', [HotspotStatusController::class, 'status'])
        ->name('api.v1.hotspot.status');

    // ─────────────────────────────────────────────────────────────────
    // 2. Payment webhook (Safaricom)
    // ─────────────────────────────────────────────────────────────────

    Route::post('payments/mpesa/callback', [MpesaWebhookController::class, 'handleCallback'])
        ->name('api.v1.payments.mpesa.callback');

    // ─────────────────────────────────────────────────────────────────
    // 3. Admin endpoints (auth:sanctum)
    // ─────────────────────────────────────────────────────────────────

    Route::middleware('auth:sanctum')->group(function () {

        // -- Payments: user-initiated STK push
        Route::post('payments/mpesa/stk-push', [MpesaController::class, 'stkPush'])
            ->name('api.v1.payments.mpesa.stk_push');

        // -- Admin: customer management
        Route::prefix('admin')->group(function () {

            Route::get('customers',                    [CustomerController::class, 'index'])->name('api.v1.admin.customers.index');
            Route::post('customers',                   [CustomerController::class, 'store'])->name('api.v1.admin.customers.store');
            Route::get('customers/{customer}',         [CustomerController::class, 'show'])->name('api.v1.admin.customers.show');
            Route::put('customers/{customer}',         [CustomerController::class, 'update'])->name('api.v1.admin.customers.update');
            Route::delete('customers/{customer}',      [CustomerController::class, 'destroy'])->name('api.v1.admin.customers.destroy');

            Route::get('customers/{customer}/usage',           [CustomerController::class, 'usage'])->name('api.v1.admin.customers.usage');
            Route::get('customers/{customer}/billing-history', [CustomerController::class, 'billingHistory'])->name('api.v1.admin.customers.billing_history');

            Route::post('customers/{customer}/suspend',    [CustomerStatusController::class, 'suspend'])->name('api.v1.admin.customers.suspend');
            Route::post('customers/{customer}/reactivate', [CustomerStatusController::class, 'reactivate'])->name('api.v1.admin.customers.reactivate');
        });
    });
});
