<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Payments\Http\Controllers\MpesaController;
use Modules\Payments\Http\Controllers\Api\V1\MpesaWebhookController;

Route::prefix('v1/payments')->group(function () {

    Route::prefix('mpesa')->group(function () {

        // Authenticated: user taps "Pay"
        Route::middleware('auth:sanctum')->post('stk-push', [MpesaController::class, 'stkPush'])
            ->name('payments.mpesa.stk');

        // Public webhook: Safaricom POSTs here. No auth. No CSRF (API group).
        Route::post('callback', [MpesaWebhookController::class, 'handleCallback'])
            ->name('payments.mpesa.callback');


    });
});

Route::post('/test/stk-push', function (Request $request) {
    $plan = \Modules\Network\Models\ServicePlan::first();

    if (! $plan) {
        return response()->json(['error' => 'No ServicePlan found. Create one first.'], 400);
    }

    try {
        $response = app(\Modules\Payments\Services\MpesaService::class)->stkPush([
            'tenant_id'   => 1,
            'customer_id' => 1,
            'plan_id'     => $plan->id,
            'amount'      => 1,
            'phone'       => $request->input('phone', '2547XXXXXXXX'),
            'account_ref' => 'TEST-' . now()->format('His'),
            'description' => 'Sandbox test',
        ]);

        return response()->json($response);
    } catch (\Throwable $e) {
        return response()->json([
            'error' => $e->getMessage(),
            'class' => get_class($e),
        ], 500);
    }
});