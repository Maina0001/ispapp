<?php

namespace Modules\Network\Drivers;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\Customer\Models\Customer;
use Modules\Network\Interfaces\NetworkDriverInterface;
use Modules\Network\Services\MikroTikAdapter;
use Modules\Network\Services\RadiusManager;
use Symfony\Component\Process\Process;

class RadiusMikroTikDriver implements NetworkDriverInterface
{
    private const MAC_REGEX = '/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/';

    public function __construct(
        protected RadiusManager $radius,
        protected MikroTikAdapter $mikrotik,
    ) {}

    public function authenticateUser(string $identity, array $options = []): bool
    {
        $mac = $this->normalizeMac($identity);
        $customer = $this->findCustomerByMac($mac);

        if (! $customer) {
            Log::error("Driver: no customer found for MAC {$mac}");

            return false;
        }

        $password = $options['password'] ?? $mac;
        $tenantId = (int) ($options['tenant_id'] ?? $customer->tenant_id ?? 1);

        // RadiusManager fires RadiusAccountCreated internally.
        $this->radius->createRadiusAccount($mac, $password, $tenantId);

        return true;
    }

    public function suspendUser(string $identity): bool
    {
        return $this->changeRadiusAccountState($identity, 'suspend');
    }

    public function resumeUser(string $identity): bool
    {
        return $this->changeRadiusAccountState($identity, 'resume');
    }

    public function removeUser(string $identity): bool
    {
        return $this->suspendUser($identity);
    }

    public function updateBandwidth(string $identity, string $profileName): bool
    {
        $mac = $this->normalizeMac($identity);

        $this->withRouter(function (MikroTikAdapter $router) use ($mac, $profileName): void {
            $router->updateHotspotUserSpeed($mac, $profileName);
        });

        return true;
    }

    public function getActiveSession(string $identity): ?array
    {
        $mac = $this->normalizeMac($identity);

        return $this->withRouter(function (MikroTikAdapter $router) use ($mac): ?array {
            return $router->getActiveSession($mac);
        });
    }

    public function resetHotspotHost(string $identity, ?string $ipAddress = null): void
    {
        $mac = $this->normalizeMac($identity);

        if (! preg_match(self::MAC_REGEX, $mac)) {
            Log::warning('Driver: skipped resetHotspotHost due to invalid MAC format.', [
                'mac' => $identity,
            ]);

            return;
        }

        if (method_exists($this->mikrotik, 'resetHotspotHost')) {
            $this->withRouter(function (MikroTikAdapter $router) use ($mac, $ipAddress): void {
                $router->resetHotspotHost($mac, $ipAddress);
            });

            return;
        }

        $cfg = (array) config('services.mikrotik', []);
        $timeout = (int) ($cfg['timeout'] ?? 5);

        // Clear active session, cookie, and host so the client re-runs MAC auth cleanly.
        $cleanupCommand = implode('; ', [
            "/ip hotspot active remove [find mac-address=\"{$mac}\"]",
            "/ip hotspot cookie remove [find mac-address=\"{$mac}\"]",
            "/ip hotspot host remove [find mac-address=\"{$mac}\"]",
        ]);

        $this->runMikrotikSshCommand($cfg, $timeout, $cleanupCommand, $mac, 'hotspot_reset');
    }

    public function disconnectUser(string $identity): void
    {
        $mac = $this->normalizeMac($identity);

        $this->withRouter(function (MikroTikAdapter $router) use ($mac): void {
            $router->removeHotspotActiveSession($mac);
        });
    }

    protected function changeRadiusAccountState(string $identity, string $action): bool
    {
        $mac = $this->normalizeMac($identity);
        $customer = $this->findCustomerByMac($mac);
        $account = $customer?->radiusAccount;

        if (! $account) {
            return false;
        }

        if ($action === 'suspend') {
            // RadiusManager fires RadiusAccountSuspended internally.
            $this->radius->suspendRadiusAccount($account, 'billing');

            return true;
        }

        // RadiusManager fires RadiusAccountResumed internally.
        $this->radius->resumeRadiusAccount($account, 'payment_received');

        return true;
    }

    /**
     * @param  array<string, mixed>  $cfg
     */
    protected function runMikrotikSshCommand(array $cfg, int $timeout, string $command, string $mac, string $step): void
    {
        $sshKey = (string) ($cfg['key'] ?? '/var/www/.ssh/id_mikrotik');
        $sshUser = (string) ($cfg['user'] ?? 'admin');
        $sshHost = (string) ($cfg['host'] ?? config('network.router.ip'));

        $process = new Process([
            'ssh',
            '-i', $sshKey,
            '-o', 'BatchMode=yes',
            '-o', 'StrictHostKeyChecking=accept-new',
            '-o', 'ConnectTimeout=' . $timeout,
            "{$sshUser}@{$sshHost}",
            $command,
        ]);
        $process->setTimeout($timeout + 2);
        $process->run();

        if (! $process->isSuccessful()) {
            Log::warning("Driver: MikroTik {$step} failed.", [
                'mac'   => $mac,
                'error' => trim($process->getErrorOutput() ?: $process->getOutput()),
            ]);
        }
    }

    protected function findCustomerByMac(string $mac): ?Customer
    {
        return Customer::query()
            ->whereRaw('UPPER(TRIM(mac_address)) = ?', [$mac])
            ->first();
    }

    protected function normalizeMac(string $mac): string
    {
        $normalized = strtoupper(trim($mac));

        if ($normalized === '') {
            throw new InvalidArgumentException('Network driver requires a non-empty MAC address.');
        }

        return $normalized;
    }

    /**
     * @template TReturn
     * @param callable(MikroTikAdapter): TReturn $callback
     * @return TReturn
     */
    protected function withRouter(callable $callback): mixed
    {
        $this->mikrotik->connect(
            config('network.router.ip'),
            config('network.router.user'),
            config('network.router.pass'),
        );

        return $callback($this->mikrotik);
    }
}