<?php

namespace Modules\Network\Services;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\Network\Events\RadiusAccountCreated;
use Modules\Network\Events\RadiusAccountResumed;
use Modules\Network\Events\RadiusAccountSuspended;
use Modules\Network\Models\RadiusAccount;
use Throwable;

class RadiusManager
{
    public function __construct(
        protected FreeRadiusAdapter $adapter,
        protected MikroTikAdapter $mikrotik,
    ) {}

    /**
     * Create or refresh a RADIUS account for an identity (MAC address).
     *
     * Idempotent: safe to call multiple times for the same identity.
     */
    public function createRadiusAccount(string $identity, string $password, ?int $tenantId = null): RadiusAccount
    {
        $normalizedIdentity = $this->normalizeIdentity($identity);
        $resolvedTenantId = $tenantId ?? $this->defaultTenantId();

        $account = $this->adapter->createUser($normalizedIdentity, $password, $resolvedTenantId);

        event(new RadiusAccountCreated($account));

        return $account;
    }

    /**
     * Suspend a customer:
     *   1. Disable the RADIUS account so they cannot re-authenticate.
     *   2. Kick the current active session so the change takes effect immediately.
     */
    public function suspendRadiusAccount(RadiusAccount $account, string $reason = 'billing'): void
    {
        $this->adapter->updateUser($account, [
            'is_active' => false,
        ]);

        $this->kickActiveSession($this->normalizeIdentity((string) $account->username));

        event(new RadiusAccountSuspended($account, $reason));
    }

    /**
     * Resume a customer. No kick needed — they are already offline
     * (they were suspended) and will re-authenticate on their next request.
     */
    public function resumeRadiusAccount(RadiusAccount $account, string $reason = 'payment_received'): void
    {
        $this->adapter->updateUser($account, [
            'is_active' => true,
        ]);

        event(new RadiusAccountResumed($account, $reason));
    }

    /**
     * Disconnect the customer's active session on the router.
     * Logs infrastructure errors without throwing so suspension remains committed.
     */
    protected function kickActiveSession(string $identity): void
    {
        try {
            $this->connectRouter();
            $this->mikrotik->removeHotspotActiveSession($identity);
        } catch (Throwable $e) {
            Log::warning("Failed to kick active session for {$identity}: {$e->getMessage()}", [
                'identity' => $identity,
            ]);
        }
    }

    protected function connectRouter(): void
    {
        $this->mikrotik->connect(
            config('network.router.ip'),
            config('network.router.user'),
            config('network.router.pass'),
        );
    }

    protected function normalizeIdentity(string $identity): string
    {
        $normalized = strtoupper(trim($identity));

        if ($normalized === '') {
            throw new InvalidArgumentException('RADIUS identity (MAC address) cannot be empty.');
        }

        return $normalized;
    }

    protected function defaultTenantId(): int
    {
        return (int) config('network.default_tenant_id', 1);
    }
}