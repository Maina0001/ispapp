<?php

namespace Modules\Network\Services;

use App\Core\Abstract\BaseService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Billing\Models\Subscription;
use Modules\Customer\Models\Customer;
use Modules\Network\Events\ServiceDeprovisioned;
use Modules\Network\Events\ServiceProvisioned;
use Modules\Network\Interfaces\NetworkDriverInterface;
use RuntimeException;
use Throwable;

class ProvisioningService extends BaseService
{
    public function __construct(
        protected NetworkDriverInterface $driver
    ) {}

    /**
     * Provision credentials, bandwidth, and session state for a new subscription.
     */
    public function provisionCustomerService(Subscription $subscription): void
    {
        $customer  = $subscription->customer;
        $plan      = $subscription->plan;
        $identity  = $this->resolveCustomerIdentity($customer, 'provisioning');
        $bandwidth = $this->resolvePlanBandwidth($subscription, $customer, $plan);

        $context = [
            'tenant_id'       => $subscription->tenant_id,
            'subscription_id' => $subscription->id,
            'customer_id'     => $customer->id,
            'plan_id'         => $plan->id,
            'mac_address'     => $identity,
            'bandwidth_limit' => $bandwidth,
        ];

        $this->runOperation('provisioning', $context, function () use ($customer, $subscription, $identity, $bandwidth, $context): void {
            $this->driver->authenticateUser($identity, [
                'password'  => $identity, // MAC-as-password
                'tenant_id' => $customer->tenant_id,
            ]);

            $this->driver->updateBandwidth($identity, $bandwidth);
            $this->driver->resetHotspotHost($identity);
            $this->driver->disconnectUser($identity);

            DB::afterCommit(static function () use ($customer, $subscription): void {
                event(new ServiceProvisioned($customer, $subscription));
            });

            $this->logActivity(
                "Provisioned customer {$customer->id} (MAC: {$identity}, plan: {$subscription->plan_id})",
                $context
            );
        });
    }

    /**
     * Suspend credentials, disconnect active sessions, and emit deprovisioned event.
     */
    public function deprovisionCustomerService(Customer $customer, string $reason = 'churn'): void
    {
        $identity = $this->resolveCustomerIdentity($customer, 'deprovisioning');

        $context = [
            'tenant_id'   => $customer->tenant_id,
            'customer_id' => $customer->id,
            'mac_address' => $identity,
            'reason'      => $reason,
        ];

        $this->runOperation('deprovisioning', $context, function () use ($customer, $reason, $identity, $context): void {
            $this->driver->suspendUser($identity);
            $this->driver->disconnectUser($identity);

            DB::afterCommit(static function () use ($customer, $reason): void {
                event(new ServiceDeprovisioned($customer, $reason));
            });

            $this->logActivity(
                "Deprovisioned customer {$customer->id} (MAC: {$identity}, reason: {$reason})",
                $context
            );
        });
    }

    /**
     * Restore a previously suspended customer without re-applying bandwidth.
     */
    public function restoreCustomerService(Customer $customer): void
    {
        $identity = $this->resolveCustomerIdentity($customer, 'restoration');

        $context = [
            'tenant_id'   => $customer->tenant_id,
            'customer_id' => $customer->id,
            'mac_address' => $identity,
        ];

        $this->runOperation('restoration', $context, function () use ($customer, $identity, $context): void {
            $this->driver->resumeUser($identity);

            $this->logActivity(
                "Restored customer {$customer->id} (MAC: {$identity})",
                $context
            );
        });
    }

    /**
     * Execute a driver mutation inside a transaction with consistent error logging.
     *
     * @param  array<string, mixed>  $context
     */
    protected function runOperation(string $action, array $context, callable $callback): void
    {
        try {
            $this->transactional($callback);
        } catch (Throwable $e) {
            Log::error("ProvisioningService: {$action} failed.", $context + [
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Resolve and validate the subscription's service plan bandwidth setting.
     */
    protected function resolvePlanBandwidth(Subscription $subscription, Customer $customer, mixed $plan): string
    {
        if (! $plan) {
            $message = "Subscription {$subscription->id} is missing a service plan.";

            Log::error("ProvisioningService: {$message}", [
                'subscription_id' => $subscription->id,
                'customer_id'     => $customer->id,
                'plan_id'         => $subscription->plan_id,
            ]);

            throw new RuntimeException($message);
        }

        return $plan->bandwidth_limit ?? 'default';
    }

    /**
     * Resolve and normalize the customer's MAC identity or throw a clear error.
     */
    protected function resolveCustomerIdentity(?Customer $customer, string $action): string
    {
        if (! $customer) {
            $message = "Cannot complete {$action}: customer record is missing.";
            Log::error("ProvisioningService: {$message}");
            throw new RuntimeException($message);
        }

        $mac = strtoupper(trim((string) $customer->mac_address));

        if ($mac === '') {
            $message = "Customer {$customer->id} has no MAC address for {$action}.";

            Log::error("ProvisioningService: {$message}", [
                'tenant_id'   => $customer->tenant_id,
                'customer_id' => $customer->id,
            ]);

            throw new RuntimeException($message);
        }

        return $mac;
    }

    /**
     * Record provisioning activity in the application log.
     *
     * @param  array<string, mixed>  $context
     */
    protected function logActivity(string $message, array $context = []): void
    {
        Log::info($message, $context);
    }
}