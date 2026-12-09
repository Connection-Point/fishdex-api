<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\Subscription;
use App\Domain\Identity\Models\User;

/**
 * users.plan follows the user's store subscriptions. A user with no subscription rows keeps the
 * plan an admin gave them (e.g. Premium for a beta tester).
 */
class PlanSync
{
    public function sync(User $user): string
    {
        $subs = Subscription::query()->where('user_id', $user->id);
        if (! (clone $subs)->exists()) {
            return $user->plan;
        }

        $plan = (clone $subs)->grantingPremium()->exists() ? 'premium' : 'free';
        if ($user->plan !== $plan) {
            $user->forceFill(['plan' => $plan])->save();
        }

        return $plan;
    }

    /** The subscription to show the user: the one granting Premium, else the latest. */
    public function current(User $user): ?Subscription
    {
        return Subscription::query()->where('user_id', $user->id)->grantingPremium()->orderByDesc('current_period_end')->first()
            ?? Subscription::query()->where('user_id', $user->id)->latest('id')->first();
    }
}
