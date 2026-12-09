<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Stripe\StripeGateway;
use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use InvalidArgumentException;

class StripeBilling
{
    public function __construct(private readonly StripeGateway $stripe, private readonly PlanSync $plans) {}

    public function customerId(User $user): string
    {
        if ($user->stripe_customer_id) {
            return $user->stripe_customer_id;
        }

        $id = $this->stripe->createCustomer($user->email, $user->display_name, ['user_id' => $user->public_id]);
        $user->forceFill(['stripe_customer_id' => $id])->save();

        return $id;
    }

    /** Hosted Checkout for the monthly or yearly plan. Returns the URL to send the browser to. */
    public function checkoutUrl(User $user, string $interval, string $successUrl, string $cancelUrl): string
    {
        $lookup = config("fishdex.billing.stripe.prices.{$interval}");
        if (! $lookup) {
            throw new InvalidArgumentException("Unknown plan {$interval}");
        }
        $price = $this->stripe->priceIdForLookupKey($lookup)
            ?? throw new InvalidArgumentException("No Stripe price with lookup key {$lookup}. Run php artisan fishdex:stripe-setup.");

        return $this->stripe->createCheckoutSession([
            'mode' => 'subscription',
            'customer' => $this->customerId($user),
            'client_reference_id' => $user->public_id,
            'line_items' => [['price' => $price, 'quantity' => 1]],
            'subscription_data' => ['metadata' => ['user_id' => $user->public_id]],
            'allow_promotion_codes' => true,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ])['url'];
    }

    public function portalUrl(User $user, string $returnUrl): string
    {
        return $this->stripe->createPortalSession($this->customerId($user), $returnUrl);
    }

    /** Store a Stripe subscription (as an array, from a webhook or the API) and update the owner's plan. */
    public function applySubscription(array $sub, ?User $owner = null): ?Subscription
    {
        $customer = is_array($sub['customer'] ?? null) ? $sub['customer']['id'] : ($sub['customer'] ?? null);
        $owner ??= $this->ownerOf($sub, $customer);
        if (! $owner) {
            return null; // not one of ours (e.g. created by hand in the dashboard)
        }

        if ($customer && ! $owner->stripe_customer_id) {
            $owner->forceFill(['stripe_customer_id' => $customer])->save();
        }

        $item = Arr::get($sub, 'items.data.0', []);
        // Newer API versions keep the period on the item; older ones on the subscription.
        $periodEnd = $item['current_period_end'] ?? $sub['current_period_end'] ?? null;
        $endedAt = $sub['ended_at'] ?? null;

        $row = Subscription::query()->updateOrCreate(
            ['provider' => 'stripe', 'provider_subscription_id' => $sub['id']],
            [
                'user_id' => $owner->id,
                'provider_customer_id' => $customer,
                'plan_interval' => Arr::get($item, 'price.recurring.interval'),
                'status' => $sub['status'],
                'current_period_end' => $periodEnd ? CarbonImmutable::createFromTimestamp($periodEnd) : null,
                'cancel_at_period_end' => (bool) ($sub['cancel_at_period_end'] ?? false) || ! empty($sub['cancel_at']),
                'ended_at' => $endedAt ? CarbonImmutable::createFromTimestamp($endedAt) : null,
                'livemode' => (bool) ($sub['livemode'] ?? false),
            ],
        );

        $this->plans->sync($owner);

        return $row;
    }

    private function ownerOf(array $sub, ?string $customer): ?User
    {
        $publicId = Arr::get($sub, 'metadata.user_id');
        if ($publicId && ($u = User::query()->where('public_id', $publicId)->first())) {
            return $u;
        }

        return $customer ? User::query()->where('stripe_customer_id', $customer)->first() : null;
    }

    public function retrieveAndApply(string $subscriptionId, ?User $owner = null): ?Subscription
    {
        return $this->applySubscription($this->stripe->retrieveSubscription($subscriptionId), $owner);
    }

    /** Before an account is erased: stop any Stripe subscription so the card isn't charged again. */
    public function cancelForDeletedAccount(User $user): void
    {
        Subscription::query()->where('user_id', $user->id)->where('provider', 'stripe')
            ->whereNotIn('status', ['canceled', 'incomplete_expired'])
            ->each(function (Subscription $s) {
                $this->stripe->cancelSubscription($s->provider_subscription_id);
                $s->forceFill(['status' => 'canceled', 'ended_at' => now()])->save();
            });
    }

    /** When deletion is requested: no more renewals, but Premium stays until the paid period ends. */
    public function stopRenewals(User $user): void
    {
        Subscription::query()->where('user_id', $user->id)->where('provider', 'stripe')
            ->whereIn('status', config('fishdex.billing.active_statuses'))->where('cancel_at_period_end', false)
            ->each(function (Subscription $s) {
                $this->stripe->setCancelAtPeriodEnd($s->provider_subscription_id, true);
                $s->forceFill(['cancel_at_period_end' => true])->save();
            });
    }
}
