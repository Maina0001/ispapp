<?php

namespace Modules\Payments\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Payments\Jobs\ProcessMpesaCallback;
use Modules\Payments\Models\MpesaTransaction;

class MpesaWebhookController extends Controller
{
    public function handleCallback(Request $request): JsonResponse
    {
        $payload    = $request->all();
        $checkoutId = data_get($payload, 'Body.stkCallback.CheckoutRequestID');

        Log::channel('mpesa')->info('M-Pesa Webhook Hit', ['checkout_id' => $checkoutId]);

        // Always respond 200 so Safaricom stops retrying, regardless of our state.
        $ok = response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);

        if (! $checkoutId) {
            Log::channel('mpesa')->warning('Callback missing CheckoutRequestID', [
                'payload' => $payload,
            ]);
            return $ok;
        }

        $transaction = MpesaTransaction::where('checkout_request_id', $checkoutId)->first();

        if (! $transaction) {
            Log::channel('mpesa')->warning('Callback for unknown transaction', [
                'checkout_id' => $checkoutId,
            ]);
            return $ok;
        }

        // Idempotency: Safaricom can retry; don't re-process terminal transactions.
        if (in_array($transaction->status, ['completed', 'failed'], true)) {
            Log::channel('mpesa')->info('Callback for already-processed transaction', [
                'transaction_id' => $transaction->id,
                'status'         => $transaction->status,
            ]);
            return $ok;
        }

        $transaction->update(['raw_payload' => $payload]);

        ProcessMpesaCallback::dispatch($transaction)->onQueue('payments');

        return $ok;
    }
}