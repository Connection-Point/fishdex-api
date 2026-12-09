<?php

namespace App\Domain\Billing\Stripe;

use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Stripe\StripeClient;

class StripeApiGateway implements StripeGateway
{
    private ?StripeClient $client = null;

    public function client(): StripeClient
    {
        $secret = (string) config('fishdex.billing.stripe.secret');
        if ($secret === '') {
            throw new RuntimeException('STRIPE_SECRET is not set.');
        }

        return $this->client ??= new StripeClient(['api_key' => $secret, 'max_network_retries' => 2]);
    }

    public function createCustomer(string $email, string $name, array $metadata): string
    {
        return $this->client()->customers->create(['email' => $email, 'name' => $name, 'metadata' => $metadata])->id;
    }

    public function priceIdForLookupKey(string $lookupKey): ?string
    {
        return Cache::remember("stripe:price:{$lookupKey}", 3600, function () use ($lookupKey) {
            $prices = $this->client()->prices->all(['lookup_keys' => [$lookupKey], 'active' => true, 'limit' => 1]);

            return $prices->data[0]->id ?? null;
        });
    }

    public function createCheckoutSession(array $params): array
    {
        $s = $this->client()->checkout->sessions->create($params);

        return ['id' => $s->id, 'url' => $s->url];
    }

    public function createPortalSession(string $customerId, string $returnUrl): string
    {
        // The portal configuration made by fishdex:stripe-setup (cancel at period end, card, invoices).
        $configuration = Cache::remember('stripe:portal', 3600, fn () => collect(
            $this->client()->billingPortal->configurations->all(['active' => true, 'limit' => 100])->data
        )->first(fn ($c) => ($c->metadata['fishdex'] ?? null) === 'portal')?->id);

        return $this->client()->billingPortal->sessions->create(array_filter([
            'customer' => $customerId,
            'return_url' => $returnUrl,
            'configuration' => $configuration,
        ]))->url;
    }

    public function retrieveSubscription(string $id): array
    {
        return $this->client()->subscriptions->retrieve($id)->toArray();
    }

    public function cancelSubscription(string $id): void
    {
        $this->client()->subscriptions->cancel($id);
    }

    public function setCancelAtPeriodEnd(string $id, bool $cancel): void
    {
        $this->client()->subscriptions->update($id, ['cancel_at_period_end' => $cancel]);
    }
}
