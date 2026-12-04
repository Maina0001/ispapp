<?php

namespace Modules\Billing\Services;

use App\Core\Abstract\BaseService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Billing\Models\Voucher;
use Modules\Customer\Models\Customer;
use Modules\Network\Interfaces\NetworkDriverInterface;
use Modules\Payments\Jobs\ApplyPaymentToInvoice;
use Modules\Payments\Models\Payment;
use RuntimeException;
use Throwable;

class VoucherService extends BaseService
{
    /**
     * Redeem a voucher for the given MAC. Throws RuntimeException on any failure.
     * Returns the created Payment.
     */
    public function redeem(string $code, string $mac, int $tenantId): Payment
    {
        $code = strtoupper(trim(str_replace(['-', ' '], '', $code)));
        $mac  = strtoupper(trim($mac));

        $payment = $this->transactional(function () use ($code, $mac, $tenantId) {
            // Lock the row so a second redemption can't race
            $voucher = Voucher::where('code', $code)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();

            if (! $voucher) {
                throw new RuntimeException('Invalid voucher code.');
            }

            if (! $voucher->isRedeemable()) {
                throw new RuntimeException(
                    $voucher->status === 'redeemed'
                        ? 'This voucher has already been used.'
                        : 'This voucher has expired.'
                );
            }

            // Find or create the customer for this MAC
            $customer = Customer::firstOrCreate(
                ['mac_address' => $mac],
                [
                    'tenant_id' => $tenantId,
                    'name'      => 'Voucher Guest ' . substr($mac, -8),
                    'status'    => 'active',
                ]
            );

            // Mark voucher as redeemed
            $voucher->update([
                'status'                => 'redeemed',
                'redeemed_at'           => now(),
                'redeemed_by_customer_id' => $customer->id,
                'redeemed_by_mac'       => $mac,
            ]);

            // Create the Payment — this drives the standard provisioning chain
            $payment = Payment::create([
                'tenant_id'         => $tenantId,
                'customer_id'       => $customer->id,
                'amount'            => $voucher->price,
                'currency'          => 'KES',
                'gateway'           => 'voucher',
                'gateway_reference' => 'VOUCHER-' . $voucher->code,
                'plan_id'           => $voucher->plan_id,
                'status'            => 'completed',
                'paid_at'           => now(),
            ]);

            return $payment;
        });

        // Dispatch the standard chain (async).
        ApplyPaymentToInvoice::dispatch($payment)->onQueue('payments');

        // Kick the client so MAC auth re-runs once provisioning completes.
        try {
            app(NetworkDriverInterface::class)->disconnectUser($mac);
        } catch (Throwable $e) {
            Log::warning('VoucherService: kick failed', ['mac' => $mac, 'error' => $e->getMessage()]);
        }

        return $payment;
    }

    /**
     * Generate a batch of unused vouchers for a plan. Returns the array of codes.
     */
    public function generateBatch(int $planId, int $count, int $tenantId, ?string $batchRef = null, $expiresAt = null, ?int $userId = null): array
    {
        $plan = \Modules\Network\Models\ServicePlan::where('tenant_id', $tenantId)->findOrFail($planId);

        $codes = [];

        $this->transactional(function () use ($plan, $count, $tenantId, $batchRef, $expiresAt, $userId, &$codes) {
            for ($i = 0; $i < $count; $i++) {
                // Retry on unique collision (very unlikely with 12 chars)
                do {
                    $code = Voucher::generateCode();
                } while (Voucher::where('code', $code)->exists());

                Voucher::create([
                    'tenant_id'          => $tenantId,
                    'plan_id'            => $plan->id,
                    'code'               => $code,
                    'price'              => $plan->price,
                    'status'             => 'unused',
                    'expires_at'         => $expiresAt,
                    'batch_reference'    => $batchRef,
                    'created_by_user_id' => $userId,
                ]);

                $codes[] = $code;
            }
        });

        return $codes;
    }
}