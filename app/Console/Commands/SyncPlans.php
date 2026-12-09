<?php

namespace App\Console\Commands;

use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\PlanSync;
use App\Domain\Identity\Models\User;
use Illuminate\Console\Command;

/** Safety net for missed webhooks: turns Premium off once a subscription's paid period is over. */
class SyncPlans extends Command
{
    protected $signature = 'fishdex:sync-plans';

    protected $description = 'Recompute users.plan from their subscriptions';

    public function handle(PlanSync $plans): int
    {
        $ids = Subscription::query()->distinct()->pluck('user_id');
        $changed = 0;
        User::query()->whereIn('id', $ids)->each(function (User $u) use ($plans, &$changed) {
            $before = $u->plan;
            $changed += (int) ($plans->sync($u) !== $before);
        });
        $this->info("Checked {$ids->count()} users, changed {$changed}.");

        return self::SUCCESS;
    }
}
