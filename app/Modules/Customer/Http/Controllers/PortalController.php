<?php

namespace Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Customer\Models\Customer;
use Modules\Network\Interfaces\NetworkDriverInterface;
use Modules\Network\Models\ServicePlan;
use Modules\Payments\Models\MpesaTransaction;
use Modules\Payments\Services\MpesaService;
use RuntimeException;
use Throwable;

class PortalController extends Controller
{
    /**
     * Landing: show the plan catalogue.
     * MikroTik sends ?mac=...&ip=... — we cache them in the session.
     */
    public function plans(Request $request)
{
    // Persist MAC + IP from the MikroTik redirect into the session
    if ($mac = $request->query('mac')) {
        $request->session()->put('portal.mac', strtoupper($mac));
    }
    if ($ip = $request->query('ip')) {
        $request->session()->put('portal.ip', $ip);
    }

    $tenant = Tenant::first();

    if (! $tenant) {
        abort(500, 'No tenant configured.');
    }

    $plans = ServicePlan::where('tenant_id', $tenant->id)
        ->where('is_public', true)
        ->orderBy('price')
        ->get();

    return view('customer::portal.plans', [
        'tenant' => $tenant,
        'plans'  => $plans,
        'mac'    => session('portal.mac'),
    ]);
}

    /**
     * Fire STK Push. Called via fetch() from the plans page.
     */
    public function checkout(Request $request)
    {
        $data = $request->validate([
            'plan_id' => 'required|integer|exists:service_plans,id',
            'phone'   => 'required|string',
            'mac'     => 'required|string',
        ]);

        $tenant = $this->currentTenant();
        $plan   = ServicePlan::where('tenant_id', $tenant->id)
            ->findOrFail($data['plan_id']);

        $mac = strtoupper($data['mac']);

        // Get or create the customer record keyed by MAC.
        $customer = Customer::firstOrCreate(
            ['mac_address' => $mac],
            [
                'tenant_id' => $tenant->id,
                'name'      => 'Portal Guest ' . substr($mac, -8),
                'status'    => 'lead',
                'phone_number' => $data['phone']
            ]
        );
        if (! $customer->wasRecentlyCreated) {
         $customer->update(['phone_number' => $data['phone']]);
        }

        try {
            $response = app(MpesaService::class)->stkPush([
                'tenant_id'   => $tenant->id,
                'customer_id' => $customer->id,
                'plan_id'     => $plan->id,
                'amount'      => $plan->price,
                'phone'       => $data['phone'],
                'account_ref' => 'PORTAL-' . $customer->id,
                'description' => "Internet plan: {$plan->name}",
            ]);

            return response()->json([
                'success'     => true,
                'checkout_id' => $response['CheckoutRequestID'] ?? null,
                'wait_url'    => route('portal.wait', $response['CheckoutRequestID'] ?? ''),
            ]);
        } catch (RuntimeException $e) {
            Log::warning('Portal checkout failed', [
                'mac'   => $mac,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Waiting page — polls /portal/status/{checkoutId} until the payment lands.
     */
    public function wait(string $checkoutId)
    {
        return view('customer::portal.wait', compact('checkoutId'));
    }

    /**
     * JSON status — polled by the wait page every 3s.
     */
    public function status(string $checkoutId)
    {
        $txn = MpesaTransaction::where('checkout_request_id', $checkoutId)->first();

        if (! $txn) {
            return response()->json(['status' => 'unknown'], 404);
        }

        return response()->json([
            'status'       => $txn->status,
            'receipt'      => $txn->mpesa_receipt_number,
            'redirect_url' => $txn->status === 'completed'
                ? route('portal.success', $checkoutId)
                : null,
        ]);
    }

    /**
     * Success page — payment landed. Kick the client so MAC auth re-runs.
     */
    public function success(string $checkoutId)
    {
        $txn = MpesaTransaction::where('checkout_request_id', $checkoutId)->first();

        if (! $txn || $txn->status !== 'completed') {
            return redirect()->route('portal.error')
                ->with('reason', 'Payment not confirmed.');
        }

        // Kick the client from the hotspot. When they reconnect, MAC auth
        // re-runs against the RADIUS row that provisioning just created.
        if ($txn->customer?->mac_address) {
            try {
                app(NetworkDriverInterface::class)
                    ->disconnectUser($txn->customer->mac_address);
            } catch (Throwable $e) {
                Log::warning('Portal: kick failed', [
                    'mac'   => $txn->customer->mac_address,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return view('customer::portal.success', [
            'receipt' => $txn->mpesa_receipt_number,
            'amount'  => $txn->amount,
        ]);
    }

    /**
     * Failure page.
     */
    public function error(Request $request)
    {
        return view('customer::portal.error', [
            'reason' => $request->session()->pull('reason', 'Payment was not completed.'),
        ]);
    }

    /**
     * Voucher form.
     */
    public function voucher()
    {
        return view('customer::portal.voucher');
    }

    /**
     * Redeem a voucher. Stub for now — wire to a Voucher model later.
     */
    public function redeemVoucher(Request $request)
{
    $data = $request->validate([
        'code' => 'required|string|min:6',
        'mac'  => 'required|string',
    ]);

    $tenant = $this->currentTenant();

    try {
        $payment = app(\Modules\Billing\Services\VoucherService::class)
            ->redeem($data['code'], $data['mac'], $tenant->id);

        return response()->json([
            'success'  => true,
            'message'  => 'Voucher accepted. Please reconnect to WiFi in a moment.',
            'plan_id'  => $payment->plan_id,
        ]);
    } catch (\RuntimeException $e) {
        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
        ], 422);
    } catch (\Throwable $e) {
        \Log::error('Voucher redemption failed', [
            'code' => $data['code'],
            'mac'  => $data['mac'],
            'error' => $e->getMessage(),
        ]);
        return response()->json([
            'success' => false,
            'message' => 'Could not redeem voucher. Please try again.',
        ], 500);
    }
}

    /**
     * Reconnect — user has an active subscription but lost their session.
     * Kick them so MAC auth re-runs on reconnect.
     */
    public function reconnect(Request $request)
    {
        $mac = session('portal.mac') ?? $request->input('mac');

        if (! $mac) {
            return response()->json(['success' => false, 'message' => 'No MAC.'], 400);
        }

        $customer = Customer::where('mac_address', strtoupper($mac))->first();

        if (! $customer || ! $customer->currentSubscription()) {
            return response()->json([
                'success' => false,
                'message' => 'No active subscription found.',
            ], 404);
        }

        try {
            app(NetworkDriverInterface::class)->disconnectUser(strtoupper($mac));

            return response()->json([
                'success' => true,
                'message' => 'Please reconnect to WiFi.',
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Could not reconnect: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Free trial — 30-minute access, once per day, between 7:00–9:00 AM.
     */
    public function freeTrial(Request $request)
    {
        $mac = session('portal.mac') ?? $request->input('mac');

        if (! $mac) {
            return response()->json(['success' => false, 'message' => 'No MAC.'], 400);
        }

        $mac      = strtoupper($mac);
        $tenant   = $this->currentTenant();
        $now      = now();
        $start    = $now->copy()->setTime(7, 0);
        $end      = $now->copy()->setTime(9, 0);

        if (! $now->between($start, $end)) {
            return response()->json([
                'success' => false,
                'message' => 'Free trial runs daily between 7:00 AM and 9:00 AM.',
            ], 422);
        }

        $customer = Customer::firstOrCreate(
            ['mac_address' => $mac],
            [
                'tenant_id' => $tenant->id,
                'name'      => 'Trial Guest ' . substr($mac, -8),
                'status'    => 'lead',
            ]
        );

        // Check trial not used today
        $usedToday = $customer->subscriptions()
            ->where('is_trial', true)
            ->whereDate('created_at', today())
            ->exists();

        if ($usedToday) {
            return response()->json([
                'success' => false,
                'message' => 'You already used your free trial today.',
            ], 422);
        }

        // TODO: trial provisioning — needs is_trial column on subscriptions
        // and a dedicated trial plan. For now, return not-implemented.

        return response()->json([
            'success' => false,
            'message' => 'Free trial is not yet available.',
        ], 501);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Resolve tenant. For now, first tenant.
     * Later: use tenant.resolve middleware keyed off NAS IP.
     */
    protected function currentTenant(): Tenant
    {
        $tenant = Tenant::first();

        if (! $tenant) {
            abort(500, 'No tenant configured.');
        }

        return $tenant;
    }

    /**
     * Capture MAC + IP from query params and persist in session so that
     * subsequent page views and POST actions know which client this is.
     */
    protected function rememberClient(Request $request): void
    {
        if ($mac = $request->query('mac')) {
            $request->session()->put('portal.mac', strtoupper($mac));
        }

        if ($ip = $request->query('ip')) {
            $request->session()->put('portal.ip', $ip);
        }
    }
}