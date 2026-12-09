<?php

namespace App\Domain\Billing\Models;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    protected $fillable = [
        'user_id', 'provider', 'provider_subscription_id', 'provider_customer_id', 'plan_interval',
        'status', 'current_period_end', 'cancel_at_period_end', 'ended_at', 'livemode',
    ];

    protected $attributes = ['cancel_at_period_end' => false, 'livemode' => false];

    protected function casts(): array
    {
        return [
            'current_period_end' => 'datetime',
            'ended_at' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'livemode' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Subscriptions that grant Premium right now. */
    public function scopeGrantingPremium(Builder $q): Builder
    {
        return $q->whereIn('status', config('fishdex.billing.active_statuses'))
            ->where(fn (Builder $w) => $w->whereNull('current_period_end')->orWhere('current_period_end', '>', now()));
    }

    public function grantsPremium(): bool
    {
        return in_array($this->status, config('fishdex.billing.active_statuses'), true)
            && ($this->current_period_end === null || $this->current_period_end->isFuture());
    }
}
