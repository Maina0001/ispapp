<?php

namespace Modules\Customer\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Network\Models\RadiusAccount;

class HotspotStatusController extends Controller
{
    /**
     * GET /api/v1/hotspot/status/{mac}
     *
     * Public endpoint used by the walled garden to check whether a
     * device is already provisioned. Returns credentials for auto-login
     * if the RADIUS account is active.
     */
    public function status(string $mac): JsonResponse
    {
        $mac = strtoupper(trim($mac));

        if (! preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/', $mac)) {
            return response()->json([
                'active'   => false,
                'username' => null,
                'password' => null,
                'message'  => 'Invalid MAC address format.',
            ], 422);
        }

        $account = RadiusAccount::where('username', $mac)->first();

        if (! $account) {
            return response()->json([
                'active'   => false,
                'username' => $mac,
                'password' => null,
                'message'  => 'No RADIUS account for this device.',
            ]);
        }

        $isDisabled = str_starts_with((string) $account->value, 'DISABLED_');

        return response()->json([
            'active'   => ! $isDisabled,
            'username' => $mac,
            'password' => $isDisabled ? null : $mac,
            'message'  => $isDisabled
                ? 'Account is suspended. Please renew.'
                : 'Ready to connect.',
        ]);
    }
}
