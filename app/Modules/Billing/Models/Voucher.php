<?php

namespace Modules\Billing\Models;

use App\Core\Abstract\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Customer\Models\Customer;
use Modules\Network\Models\ServicePlan;

class Voucher extends BaseModel
{
    protected $fillable = [
        'tenant_id', 'plan_id', 'code', 'price', 'status',
        'redeemed_at', 'expires_at', 'redeemed_by_customer_id',
        'redeemed_by_mac', 'created_by_user_id', 'batch_reference',
    ];

    protected $casts = [
        'price'       => 'decimal:2',
        'redeemed_at' => 'datetime',
        'expires_at'  => 'datetime',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ServicePlan::class, 'plan_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'redeemed_by_customer_id');
    }

    public function isRedeemable(): bool
    {
        if ($this->status !== 'unused') {
            return false;
        }

        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        return true;
    }

    public static function generateCode(): string
    {
        // No confusing chars: 0/O, 1/I/L excluded
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 12; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $code;
    }
}