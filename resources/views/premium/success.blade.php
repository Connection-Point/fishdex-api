@extends('premium.layout')

@section('title', 'Welcome to FishDex Premium')

@section('content')
  @if ($user->plan === 'premium')
    <h1>You're Premium! 🎣</h1>
    <p class="lead">Thanks for supporting FishDex. Open the app and your Premium features are ready.</p>
  @else
    <h1>Payment received</h1>
    <p class="lead">We're activating Premium on your account. It usually takes a few seconds.</p>
    <script>
      // Stripe tells our server a moment after checkout; check again for up to a minute.
      const u = new URL(location.href), n = +(u.searchParams.get('n') || 0);
      if (n < 15) { u.searchParams.set('n', n + 1); setTimeout(() => location.replace(u), 4000); }
    </script>
  @endif

  <div class="card status">
    <div>
      <div style="font-weight:700">{{ $user->display_name }}</div>
      <div class="muted">{{ $user->email }}</div>
    </div>
    <span class="badge {{ $user->plan === 'premium' ? 'on' : 'off' }}">{{ $user->plan === 'premium' ? 'PREMIUM' : 'ACTIVATING…' }}</span>
  </div>

  <a href="{{ route('premium.show') }}"><button type="button" class="secondary">Back</button></a>
@endsection
