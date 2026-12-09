@extends('premium.layout')

@section('content')
  @if ($testMode)
    <div class="test">TEST MODE: no real money. Pay with card 4242 4242 4242 4242, any future date, any CVC.</div>
  @endif

  <h1>FishDex Premium</h1>
  <p class="lead">Scan more fish every day and help build FishDex.</p>

  <div class="card">
    <ul class="perks">
      <li>Up to {{ $premiumDaily }} fish scans a day (free: {{ $freeDaily }})</li>
      <li>Every new Premium feature as it launches during the beta</li>
      <li>Supports a small Malaysian team building FishDex</li>
    </ul>
  </div>

  @if ($errors->any())
    <div class="error">{{ $errors->first() }}</div>
  @endif

  @if (! $user)
    <div class="card">
      <div style="font-weight:700">Sign in with your FishDex account</div>
      <form method="post" action="{{ route('premium.login') }}">
        @csrf
        <label for="email">Email</label>
        <input id="email" name="email" type="email" autocomplete="email" required value="{{ old('email') }}">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button type="submit">Sign in</button>
      </form>
      <p class="muted" style="margin-top:12px">Premium is added to this account and works in the app straight away.</p>
    </div>
  @else
    <div class="card status">
      <div>
        <div style="font-weight:700">{{ $user->display_name }}</div>
        <div class="muted">{{ $user->email }}</div>
      </div>
      <span class="badge {{ $user->plan === 'premium' ? 'on' : 'off' }}">{{ $user->plan === 'premium' ? 'PREMIUM' : 'FREE' }}</span>
    </div>

    @if ($subscription && $subscription->grantsPremium())
      <div class="card">
        <div style="font-weight:700">Your subscription</div>
        <p class="muted" style="margin:6px 0 0">
          {{ $subscription->plan_interval === 'year' ? 'Yearly' : 'Monthly' }} plan.
          @if ($subscription->current_period_end)
            {{ $subscription->cancel_at_period_end ? 'Ends on' : 'Renews on' }}
            {{ $subscription->current_period_end->timezone('Asia/Kuala_Lumpur')->format('j M Y') }}.
          @endif
          @if ($subscription->status === 'past_due')
            <br><span style="color:#FFB3B3">Your last payment failed. Please update your card.</span>
          @endif
        </p>
        <form method="post" action="{{ route('premium.manage') }}">
          @csrf
          <button type="submit">Manage or cancel</button>
        </form>
      </div>
    @else
      <form method="post" action="{{ route('premium.checkout') }}">
        @csrf
        <div class="plans">
          <div class="plan">
            <div class="per">Monthly</div>
            <div class="price">RM {{ number_format($prices['monthly'] / 100, 2) }}</div>
            <div class="per">per month</div>
            <button type="submit" name="interval" value="monthly">Choose</button>
          </div>
          <div class="plan best">
            <div class="per">Yearly <span class="tag">SAVE {{ (int) round(100 - $prices['yearly'] / ($prices['monthly'] * 12) * 100) }}%</span></div>
            <div class="price">RM {{ number_format($prices['yearly'] / 100, 2) }}</div>
            <div class="per">per year</div>
            <button type="submit" name="interval" value="yearly">Choose</button>
          </div>
        </div>
      </form>
    @endif

    <form method="post" action="{{ route('premium.logout') }}">
      @csrf
      <button type="submit" class="secondary">Sign out</button>
    </form>
  @endif
@endsection
