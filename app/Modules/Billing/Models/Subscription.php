<?php

namespace Modules\Billing\Models;

use App\Core\Abstract\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Customer\Models\Customer;
use Modules\Network\Models\ServicePlan;

class Subscription extends BaseModel
{
    protected $table = 'subscriptions';

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'plan_id',
        'status',            // 'pending' | 'active' | 'suspended' | 'expired'
        'billing_cycle',     // 'monthly' | 'quarterly'
        'starts_at',
        'expires_at',        // when the subscription SHOULD end
        'expired_at',        // when the scheduler ACTUALLY ended it
        'suspended_at',
        'last_billed_at',
        'auto_renew',
        'reminder_7d_sent_at',
        'reminder_3d_sent_at',
        'reminder_1d_sent_at',
    ];

    protected $casts = [
        'starts_at'      => 'datetime',
        'expires_at'     => 'datetime',
        'expired_at'     => 'datetime',
        'suspended_at'   => 'datetime',
        'last_billed_at' => 'datetime',
        'auto_renew'     => 'boolean',
         'reminder_7d_sent_at' => 'datetime',
         'reminder_3d_sent_at' => 'datetime',
         'reminder_1d_sent_at' => 'datetime',
    ];

    // ------------------------------------------------------------------
    // Relations
    // ------------------------------------------------------------------

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ServicePlan::class, 'plan_id');
    }

    // ------------------------------------------------------------------
    // Helper predicates
    // ------------------------------------------------------------------

    public function isActive(): bool
    {
        return $this->status === 'active' && $this->expires_at?->isFuture();
    }

    public function isExpired(): bool
    {
        return $this->status === 'expired';
    }

    public function hasExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    // ------------------------------------------------------------------
    // Scopes
    // ------------------------------------------------------------------

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeExpired($query)
    {
        return $query->where('status', 'expired');
    }

    /**
     * Subscriptions whose time is up but haven't been marked expired yet.
     */
    public function scopeDueForExpiry($query, int $graceMinutes = 0)
    {
        return $query->where('status', 'active')
            ->where('expires_at', '<', now()->subMinutes($graceMinutes));
    }
}