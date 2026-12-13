<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Secure your account | ATIERA</title>
<link rel="icon" href="/picture/logo2.png">
@include('partials.legacy-assets')
<style>
  body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 16px; background: var(--app-bg, #f4f6fa); color: var(--text, #17243b); font-family: system-ui, sans-serif; }
  .card { max-width: 480px; width: 100%; background: var(--surface, #fff); color: var(--text, #17243b); border: 1px solid var(--border, #dce3ed); border-radius: 16px; padding: 28px; box-shadow: 0 12px 40px rgba(10, 20, 40, .08); }
  h1 { margin: 0 0 12px; font-size: 22px; }
  p, dd { line-height: 1.6; }
  dl { display: grid; grid-template-columns: auto 1fr; gap: 6px 14px; margin: 16px 0; }
  dt { color: var(--muted, #5c6c82); }
  dd { margin: 0; }
  .muted { color: var(--muted, #5c6c82); font-size: 14px; }
</style>
</head>
<body>
<main class="card">
@if ($state === 'ask')
  <h1>Was this sign-in you?</h1>
  <dl>
    <dt>Browser</dt><dd>{{ ($alert['label']) }}</dd>
    <dt>IP address</dt><dd>{{ ($alert['ip_address']) }}</dd>
    <dt>Signed in with</dt><dd>{{ ($alert['method']) }}</dd>
    <dt>Time</dt><dd>{{ ($alert['when_text']) }}</dd>
  </dl>
  <p>If it was not you, press the button. Every browser signed in to your account is signed out, trusted browsers are removed, and then you reset your password.</p>
  <form method="post">
    @csrf
    <input type="hidden" name="alert" value="{{ ($alertId) }}">
    <input type="hidden" name="key" value="{{ ($key) }}">
    <button class="ui-button ui-button-danger" type="submit">It wasn't me: sign out everywhere</button>
  </form>
  <p class="muted">If it was you, just close this page.</p>
@elseif ($state === 'done')
  <h1>Your account is signed out everywhere</h1>
  <p>Whoever signed in can no longer use your account in that browser. Because they knew your password, <strong>change it now</strong>.</p>
  <p><a class="ui-button ui-button-primary" href="/shared/user/forgot-password.php">Reset my password</a></p>
  <p class="muted">Then sign in again. Consider turning on two-factor authentication or adding a passkey in Sign-in &amp; security.</p>
@elseif ($state === 'used')
  <h1>Already done</h1>
  <p>This link was already used: your account was signed out everywhere. If you have not yet, reset your password.</p>
  <p><a class="ui-button ui-button-primary" href="/shared/user/forgot-password.php">Reset my password</a></p>
@else
  <h1>This link no longer works</h1>
  <p>Links in sign-in emails work once, for 7 days. If you think someone else is using your account, reset your password now and then sign out other sessions in Sign-in &amp; security.</p>
  <p><a class="ui-button ui-button-primary" href="/shared/user/forgot-password.php">Reset my password</a></p>
@endif
</main>
</body>
</html>
