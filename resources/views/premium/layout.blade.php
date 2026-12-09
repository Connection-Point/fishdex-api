<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'FishDex Premium')</title>
<style>
  :root { --abyss:#040B16; --deep:#0A1A2E; --reef:#11263F; --current:#1E3A5C; --foam:#E6F1FF; --mist:#8FA6C1; --glow:#7CF6FF; --lagoon:#2EC4B6; --sand:#E9D8A6; --danger:#FF6B6B; }
  * { box-sizing: border-box; }
  body { margin:0; min-height:100vh; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color:var(--foam);
         background: radial-gradient(ellipse 120% 60% at 50% 0%, #10345A 0%, #071A2E 45%, var(--abyss) 80%); }
  main { max-width: 520px; margin: 0 auto; padding: 32px 20px 64px; }
  .logo { display:block; width: 230px; margin: 8px auto 24px; }
  h1 { font-size: 28px; margin: 0 0 6px; text-align:center; }
  p.lead { color: var(--mist); text-align:center; margin: 0 0 24px; line-height:1.5; }
  .card { background: var(--deep); border:1px solid var(--current); border-radius: 18px; padding: 20px; margin-bottom: 16px; }
  ul.perks { list-style:none; padding:0; margin:0; }
  ul.perks li { padding: 6px 0 6px 28px; position:relative; line-height:1.4; }
  ul.perks li::before { content:"✓"; position:absolute; left:4px; color: var(--glow); font-weight:800; }
  .plans { display:grid; grid-template-columns: 1fr 1fr; gap: 12px; }
  .plan { background: var(--reef); border:2px solid var(--current); border-radius: 16px; padding: 16px; text-align:center; }
  .plan.best { border-color: var(--lagoon); }
  .plan .price { font-size: 26px; font-weight: 800; margin: 6px 0 2px; }
  .plan .per { color: var(--mist); font-size: 13px; }
  .plan .tag { display:inline-block; font-size:11px; font-weight:800; letter-spacing:1px; color: var(--abyss); background: var(--glow); border-radius:99px; padding:2px 8px; }
  button, .btn { width:100%; border:0; border-radius: 12px; padding: 13px 16px; font-size: 16px; font-weight: 700; cursor:pointer;
         background: linear-gradient(90deg, var(--glow), var(--lagoon)); color: var(--abyss); margin-top: 12px; }
  button.secondary { background: transparent; color: var(--foam); border: 1px solid var(--current); }
  label { display:block; font-size: 14px; color: var(--mist); margin: 12px 0 6px; }
  input { width:100%; padding: 12px 14px; border-radius: 10px; border:1px solid var(--current); background: var(--abyss); color: var(--foam); font-size:16px; }
  .error { background: rgba(255,107,107,.12); border:1px solid var(--danger); color: #FFB3B3; border-radius: 10px; padding: 10px 12px; margin-bottom: 12px; }
  .status { display:flex; justify-content:space-between; align-items:center; gap: 12px; }
  .badge { font-size: 12px; font-weight: 800; letter-spacing: 1px; padding: 4px 10px; border-radius: 99px; }
  .badge.on { background: rgba(46,196,182,.18); color: var(--glow); }
  .badge.off { background: rgba(143,166,193,.15); color: var(--mist); }
  .test { text-align:center; font-size: 12px; color: var(--sand); border:1px dashed var(--sand); border-radius: 10px; padding: 8px; margin-bottom: 16px; }
  .muted { color: var(--mist); font-size: 13px; line-height: 1.5; }
  .foot { text-align:center; margin-top: 28px; }
  a { color: var(--glow); }
</style>
</head>
<body><main>
  <img class="logo" src="/brand/fishdex-logo.svg" alt="FishDex">
  @yield('content')
  <p class="foot muted">Payments are processed securely by Stripe. Cancel anytime.</p>
</main></body>
</html>
