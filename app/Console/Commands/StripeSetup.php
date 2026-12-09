<?php

namespace App\Console\Commands;

use App\Domain\Billing\Stripe\StripeApiGateway;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Stripe\Util\ApiVersion;
use Throwable;

/**
 * One-off Stripe setup, safe to run again: the Premium product, its monthly and yearly prices
 * (found later by lookup key), the customer portal and, with --webhook-url, the webhook endpoint.
 */
class StripeSetup extends Command
{
    protected $signature = 'fishdex:stripe-setup
        {--webhook-url= : e.g. https://fishdex-api.vercel.app/stripe/webhook}
        {--recreate-webhook : Delete an existing endpoint with that URL and create it again (new signing secret)}';

    protected $description = 'Create the FishDex Premium product, prices, portal and webhook in Stripe';

    public const EVENTS = [
        'checkout.session.completed',
        'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted',
        'customer.subscription.paused', 'customer.subscription.resumed',
    ];

    public function handle(StripeApiGateway $gateway): int
    {
        try {
            $stripe = $gateway->client();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $live = ! str_starts_with((string) config('fishdex.billing.stripe.secret'), 'sk_test_');
        $this->info($live ? 'Stripe LIVE mode: real money!' : 'Stripe test mode (sandbox).');

        // Product
        $product = collect($stripe->products->all(['active' => true, 'limit' => 100])->data)
            ->first(fn ($p) => ($p->metadata['fishdex'] ?? null) === 'premium');
        if (! $product) {
            $product = $stripe->products->create([
                'name' => 'FishDex Premium',
                'description' => 'More fish scans every day and every new Premium feature.',
                'metadata' => ['fishdex' => 'premium'],
            ]);
            $this->line("Created product {$product->id}");
        } else {
            $this->line("Product {$product->id} already exists");
        }

        // Prices
        $currency = config('fishdex.billing.stripe.currency');
        foreach (['monthly' => 'month', 'yearly' => 'year'] as $key => $interval) {
            $lookup = config("fishdex.billing.stripe.prices.{$key}");
            $amount = (int) config("fishdex.billing.stripe.amounts.{$key}");
            $existing = $stripe->prices->all(['lookup_keys' => [$lookup], 'active' => true, 'limit' => 1])->data[0] ?? null;

            if ($existing && $existing->unit_amount === $amount && $existing->currency === $currency && $existing->product === $product->id) {
                $this->line("Price {$lookup} already exists ({$existing->id})");

                continue;
            }

            // A new amount gets a new price; transfer_lookup_key moves the key from the old one.
            $price = $stripe->prices->create([
                'product' => $product->id,
                'currency' => $currency,
                'unit_amount' => $amount,
                'recurring' => ['interval' => $interval],
                'lookup_key' => $lookup,
                'transfer_lookup_key' => true,
                'nickname' => "Premium {$key}",
            ]);
            Cache::forget("stripe:price:{$lookup}");
            $this->line(sprintf('Created price %s: %s %.2f / %s (%s)', $lookup, strtoupper($currency), $amount / 100, $interval, $price->id));
        }

        // Customer portal (cancel, update card, invoices)
        $portal = collect($stripe->billingPortal->configurations->all(['active' => true, 'limit' => 100])->data)
            ->first(fn ($c) => ($c->metadata['fishdex'] ?? null) === 'portal');
        if (! $portal) {
            $portal = $stripe->billingPortal->configurations->create([
                'business_profile' => ['headline' => 'Manage your FishDex Premium'],
                'features' => [
                    'invoice_history' => ['enabled' => true],
                    'payment_method_update' => ['enabled' => true],
                    'subscription_cancel' => ['enabled' => true, 'mode' => 'at_period_end'],
                ],
                'metadata' => ['fishdex' => 'portal'],
            ]);
            $this->line("Created customer portal {$portal->id}");
        } else {
            $this->line("Customer portal {$portal->id} already exists");
        }
        Cache::forget('stripe:portal');

        // Webhook
        if ($url = $this->option('webhook-url')) {
            $endpoint = collect($stripe->webhookEndpoints->all(['limit' => 100])->data)->first(fn ($w) => $w->url === $url);
            if ($endpoint && $this->option('recreate-webhook')) {
                $stripe->webhookEndpoints->delete($endpoint->id);
                $endpoint = null;
            }
            if ($endpoint) {
                $stripe->webhookEndpoints->update($endpoint->id, ['enabled_events' => self::EVENTS]);
                $this->line("Webhook {$endpoint->id} already exists (events updated). Its signing secret is in the Stripe Dashboard,");
                $this->line('or run again with --recreate-webhook to get a new one here.');
            } else {
                $endpoint = $stripe->webhookEndpoints->create([
                    'url' => $url,
                    'enabled_events' => self::EVENTS,
                    'api_version' => ApiVersion::CURRENT,
                    'description' => 'FishDex Premium',
                ]);
                $this->newLine();
                $this->warn('Webhook created. Put this in your environment (Vercel + .env), then redeploy:');
                $this->line("STRIPE_WEBHOOK_SECRET={$endpoint->secret}");
            }
        } else {
            $this->newLine();
            $this->line('No --webhook-url given, so no webhook was created.');
        }

        $this->newLine();
        $this->info('Done. Premium page: '.rtrim((string) config('app.url'), '/').'/premium');

        return self::SUCCESS;
    }
}
