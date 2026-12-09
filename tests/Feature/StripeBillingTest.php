<?php

namespace Tests\Feature;

use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Stripe\StripeGateway;
use App\Domain\Identity\Actions\AccountActions;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FakeStripe implements StripeGateway
{
    public array $customers = [];

    public array $sessions = [];

    /** @var array<string, array> subscriptions by id, as the API would return them now */
    public array $subscriptions = [];

    public array $cancelled = [];

    public array $cancelAtPeriodEnd = [];

    public function createCustomer(string $email, string $name, array $metadata): string
    {
        $this->customers[] = compact('email', 'name', 'metadata');

        return 'cus_test'.count($this->customers);
    }

    public function priceIdForLookupKey(string $lookupKey): ?string
    {
        return "price_{$lookupKey}";
    }

    public function createCheckoutSession(array $params): array
    {
        $this->sessions[] = $params;

        return ['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.test/c/cs_test_1'];
    }

    public function createPortalSession(string $customerId, string $returnUrl): string
    {
        return "https://billing.stripe.test/p/{$customerId}";
    }

    public function retrieveSubscription(string $id): array
    {
        return $this->subscriptions[$id];
    }

    public function setCancelAtPeriodEnd(string $id, bool $cancel): void
    {
        $this->cancelAtPeriodEnd[$id] = $cancel;
    }

    public function cancelSubscription(string $id): void
    {
        $this->cancelled[] = $id;
    }
}

class StripeBillingTest extends TestCase
{
    private const SECRET = 'whsec_test_secret';

    private FakeStripe $stripe;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'fishdex.billing.stripe.secret' => 'sk_test_x',
            'fishdex.billing.stripe.webhook_secret' => self::SECRET,
        ]);
        $this->stripe = new FakeStripe;
        $this->app->instance(StripeGateway::class, $this->stripe);
    }

    private function member(array $attrs = []): User
    {
        return $this->angler(['email' => 'angler@example.com', 'password' => Hash::make('secret-password-1')] + $attrs);
    }

    private function subscription(User $user, string $status = 'active', int $periodEnd = 0, string $interval = 'month', bool $cancelAtEnd = false): array
    {
        return [
            'id' => 'sub_test_1', 'object' => 'subscription', 'status' => $status, 'customer' => 'cus_test1',
            'livemode' => false, 'cancel_at_period_end' => $cancelAtEnd, 'cancel_at' => null, 'ended_at' => null,
            'metadata' => ['user_id' => $user->public_id],
            'items' => ['object' => 'list', 'data' => [[
                'id' => 'si_1', 'current_period_end' => $periodEnd ?: now()->addMonth()->timestamp,
                'price' => ['id' => 'price_fishdex_premium_monthly', 'recurring' => ['interval' => $interval]],
            ]]],
        ];
    }

    private function webhook(string $type, array $object, string $id = 'evt_1', ?string $secret = null)
    {
        $payload = json_encode(['id' => $id, 'object' => 'event', 'type' => $type, 'api_version' => '2026-11-18.endive',
            'data' => ['object' => $object]]);
        $t = time();
        $sig = hash_hmac('sha256', "{$t}.{$payload}", $secret ?? self::SECRET);

        return $this->call('POST', '/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$t},v1={$sig}",
        ], $payload);
    }

    public function test_premium_page_asks_to_sign_in_then_shows_plans(): void
    {
        $user = $this->member();

        $this->get('/premium')->assertOk()->assertSee('Sign in with your FishDex account')->assertSee('TEST MODE');

        $this->post('/premium/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest('web');

        $this->post('/premium/login', ['email' => $user->email, 'password' => 'secret-password-1'])->assertRedirect('/premium');
        $this->get('/premium')->assertOk()->assertSee('RM 9.90')->assertSee('RM 79.00')->assertSee('FREE');
    }

    public function test_google_only_accounts_are_told_to_set_a_password(): void
    {
        $user = $this->angler(['email' => 'g@example.com']);
        $user->forceFill(['password' => null])->save();

        $this->post('/premium/login', ['email' => 'g@example.com', 'password' => 'anything'])
            ->assertSessionHasErrors(['email' => 'This account signs in with Google. Set a password in the FishDex app first.']);
    }

    public function test_checkout_sends_the_user_to_stripe_with_their_account_attached(): void
    {
        $user = $this->member();

        $this->actingAs($user, 'web')->post('/premium/checkout', ['interval' => 'yearly'])
            ->assertRedirect('https://checkout.stripe.test/c/cs_test_1');

        $session = $this->stripe->sessions[0];
        $this->assertSame('subscription', $session['mode']);
        $this->assertSame('price_fishdex_premium_yearly', $session['line_items'][0]['price']);
        $this->assertSame($user->public_id, $session['client_reference_id']);
        $this->assertSame($user->public_id, $session['subscription_data']['metadata']['user_id']);
        $this->assertSame('cus_test1', $user->fresh()->stripe_customer_id);
        $this->assertStringContainsString('{CHECKOUT_SESSION_ID}', $session['success_url']);

        // The customer is reused next time.
        $this->actingAs($user->fresh(), 'web')->post('/premium/checkout', ['interval' => 'monthly']);
        $this->assertCount(1, $this->stripe->customers);

        $this->actingAs($user, 'web')->post('/premium/checkout', ['interval' => 'weekly'])->assertSessionHasErrors('interval');
    }

    public function test_signed_checkout_webhook_turns_premium_on_once(): void
    {
        $user = $this->member();
        $this->stripe->subscriptions['sub_test_1'] = $this->subscription($user, interval: 'year');
        $session = ['id' => 'cs_test_1', 'object' => 'checkout.session', 'mode' => 'subscription',
            'subscription' => 'sub_test_1', 'customer' => 'cus_test1', 'client_reference_id' => $user->public_id];

        $this->webhook('checkout.session.completed', $session, secret: 'whsec_wrong')->assertStatus(400);
        $this->assertSame('free', $user->fresh()->plan);

        $this->webhook('checkout.session.completed', $session)->assertOk()->assertSee('ok');
        $user->refresh();
        $this->assertSame('premium', $user->plan);
        $this->assertSame('cus_test1', $user->stripe_customer_id);
        $sub = Subscription::query()->sole();
        $this->assertSame('year', $sub->plan_interval);
        $this->assertTrue($sub->current_period_end->isFuture());

        // Stripe retries the same event: applied only once.
        $this->webhook('checkout.session.completed', $session)->assertOk()->assertSee('duplicate');
        $this->assertSame(1, Subscription::query()->count());

        // The app sees it.
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.plan', 'premium')
            ->assertJsonPath('data.premium.source', 'stripe')
            ->assertJsonPath('data.premium.active', true)
            ->assertJsonPath('data.premium.interval', 'year');
    }

    public function test_cancellation_and_end_of_subscription(): void
    {
        $user = $this->member();
        $this->stripe->subscriptions['sub_test_1'] = $this->subscription($user);
        $this->webhook('customer.subscription.created', $this->stripe->subscriptions['sub_test_1'], 'evt_1')->assertOk();
        $this->assertSame('premium', $user->fresh()->plan);

        // Cancelled in the portal: Premium stays until the period ends.
        $this->stripe->subscriptions['sub_test_1'] = $this->subscription($user, cancelAtEnd: true);
        $this->webhook('customer.subscription.updated', $this->stripe->subscriptions['sub_test_1'], 'evt_2')->assertOk();
        $this->assertSame('premium', $user->fresh()->plan);
        $this->assertTrue(Subscription::query()->sole()->cancel_at_period_end);

        // Period over.
        $this->stripe->subscriptions['sub_test_1'] = $this->subscription($user, 'canceled', now()->subMinute()->timestamp);
        $this->webhook('customer.subscription.deleted', $this->stripe->subscriptions['sub_test_1'], 'evt_3')->assertOk();
        $this->assertSame('free', $user->fresh()->plan);
    }

    public function test_webhook_reads_the_latest_subscription_even_when_events_arrive_out_of_order(): void
    {
        $user = $this->member();
        // Stripe now says canceled; an older "active" event arrives late.
        $this->stripe->subscriptions['sub_test_1'] = $this->subscription($user, 'canceled', now()->subDay()->timestamp);
        $this->webhook('customer.subscription.updated', $this->subscription($user), 'evt_old')->assertOk();
        $this->assertSame('free', $user->fresh()->plan);
    }

    public function test_premium_subscribers_manage_instead_of_buying_twice(): void
    {
        $user = $this->member();
        $this->stripe->subscriptions['sub_test_1'] = $this->subscription($user);
        $this->webhook('customer.subscription.created', $this->stripe->subscriptions['sub_test_1'])->assertOk();

        $this->actingAs($user->fresh(), 'web')->get('/premium')->assertSee('PREMIUM')->assertSee('Renews on');
        $this->actingAs($user->fresh(), 'web')->post('/premium/checkout', ['interval' => 'monthly'])
            ->assertRedirect('https://billing.stripe.test/p/cus_test1');
        $this->assertSame([], $this->stripe->sessions);
    }

    public function test_daily_sync_ends_premium_when_a_webhook_was_missed(): void
    {
        $user = $this->member();
        $this->stripe->subscriptions['sub_test_1'] = $this->subscription($user);
        $this->webhook('customer.subscription.created', $this->stripe->subscriptions['sub_test_1'])->assertOk();
        Subscription::query()->update(['current_period_end' => now()->subHour()]);

        $this->artisan('fishdex:sync-plans')->assertSuccessful();
        $this->assertSame('free', $user->fresh()->plan);
    }

    public function test_admin_granted_premium_is_left_alone_without_a_subscription(): void
    {
        $user = $this->member();
        $user->forceFill(['plan' => 'premium'])->save();

        $this->artisan('fishdex:sync-plans')->assertSuccessful();
        $this->assertSame('premium', $user->fresh()->plan);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me')->assertJsonPath('data.premium', null);
    }

    public function test_deleting_the_account_stops_renewals_and_the_purge_cancels(): void
    {
        $user = $this->member();
        $this->stripe->subscriptions['sub_test_1'] = $this->subscription($user);
        $this->webhook('customer.subscription.created', $this->stripe->subscriptions['sub_test_1'])->assertOk();

        app(AccountActions::class)->requestDeletion($user->fresh());
        $this->assertTrue($this->stripe->cancelAtPeriodEnd['sub_test_1']);

        $user->forceFill(['deletion_requested_at' => now()->subDays(31)])->save();
        $this->artisan('fishdex:purge')->assertSuccessful();
        $this->assertSame(['sub_test_1'], $this->stripe->cancelled);
    }
}
