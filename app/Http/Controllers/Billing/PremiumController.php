<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Services\PlanSync;
use App\Domain\Billing\Services\StripeBilling;
use App\Domain\Identity\Models\User;
use App\Domain\Settings\Services\SettingsService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/** The Premium web page: sign in with the FishDex account, pick a plan, pay with Stripe Checkout. */
class PremiumController extends Controller
{
    public function __construct(
        private readonly StripeBilling $billing,
        private readonly PlanSync $plans,
        private readonly SettingsService $settings,
    ) {}

    public function show(Request $request): View
    {
        /** @var User|null $user */
        $user = Auth::guard('web')->user();

        return view('premium.show', [
            'user' => $user,
            'subscription' => $user ? $this->plans->current($user) : null,
            'prices' => config('fishdex.billing.stripe.amounts'),
            'testMode' => str_starts_with((string) config('fishdex.billing.stripe.secret'), 'sk_test_'),
            'premiumDaily' => (int) $this->settings->get('quotas.daily.premium', config('fishdex.quotas.daily.premium')),
            'freeDaily' => (int) $this->settings->get('quotas.daily.free', config('fishdex.quotas.daily.free')),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);

        $user = User::query()->where('email', mb_strtolower($data['email']))->first();
        if (! $user || $user->status !== 'active' || ! $user->password || ! Hash::check($data['password'], $user->password)) {
            return back()->withInput(['email' => $data['email']])->withErrors([
                'email' => $user && ! $user->password
                    ? 'This account signs in with Google. Set a password in the FishDex app first.'
                    : 'Email or password is wrong.',
            ]);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->route('premium.show');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('premium.show');
    }

    public function checkout(Request $request): RedirectResponse
    {
        $data = $request->validate(['interval' => ['required', Rule::in(['monthly', 'yearly'])]]);
        /** @var User $user */
        $user = $request->user('web');

        // Already Premium through Stripe: manage it instead of starting a second subscription.
        if ($this->plans->current($user)?->grantsPremium()) {
            return $this->manage($request);
        }

        try {
            $url = $this->billing->checkoutUrl(
                $user,
                $data['interval'],
                route('premium.success').'?session_id={CHECKOUT_SESSION_ID}',
                route('premium.show'),
            );
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['checkout' => 'Payment is not available right now. Please try again later.']);
        }

        return redirect()->away($url);
    }

    public function manage(Request $request): RedirectResponse
    {
        try {
            return redirect()->away($this->billing->portalUrl($request->user('web'), route('premium.show')));
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['checkout' => 'Subscription management is not available right now.']);
        }
    }

    public function success(Request $request): View
    {
        /** @var User $user */
        $user = $request->user('web');

        return view('premium.success', ['user' => $user->refresh(), 'subscription' => $this->plans->current($user)]);
    }
}
