<?php

namespace Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Network\Models\ServicePlan;
use Modules\Payments\Services\MpesaService;
use RuntimeException;

class MpesaController extends Controller
{
    public function __construct(
        protected MpesaService $mpesa,
    ) {}

    public function stkPush(Request $request): JsonResponse
    {
        $data = $request->validate([
            'plan_id' => 'required|integer|exists:service_plans,id',
            'phone'   => 'required|string',
        ]);

        $customer = $request->user();  // auth:sanctum gives us the Customer

        if (! $customer) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $plan = ServicePlan::findOrFail($data['plan_id']);

        try {
            $response = $this->mpesa->stkPush([
                'tenant_id'   => $customer->tenant_id,
                'customer_id' => $customer->id,
                'plan_id'     => $plan->id,
                'amount'      => $plan->price,
                'phone'       => $data['phone'],
                'account_ref' => 'PLAN-' . $plan->id,
                'description' => "Plan: {$plan->name}",
            ]);

            return response()->json([
                'success'     => true,
                'checkout_id' => $response['CheckoutRequestID'] ?? null,
                'message'     => 'STK Push sent. Please check your phone.',
            ]);
        } catch (RuntimeException $e) {
            Log::warning('STK Push rejected', [
                'customer_id' => $customer->id,
                'error'       => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}