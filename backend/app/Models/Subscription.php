<?php

namespace App\Models;

use App\Enums\BillingProvider;
use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id',
        'plan_id',
        'status',
        'provider',
        'provider_subscription_id',
        'current_period_start',
        'current_period_end',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'provider' => BillingProvider::class,
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    /**
     * Active and not past its paid-for period. A null period end means no end
     * (lifetime or a manual grant).
     */
    public function scopeCurrentlyActive(Builder $query): Builder
    {
        return $query->where('status', SubscriptionStatus::Active)
            ->where(fn (Builder $q) => $q->whereNull('current_period_end')
                ->orWhere('current_period_end', '>', now()));
    }

    public function isActive(): bool
    {
        return $this->status === SubscriptionStatus::Active
            && ($this->current_period_end === null || $this->current_period_end->isFuture());
    }
}

