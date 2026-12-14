{{-- "Sign out?" for an old link to /logout.php (legacy app_csrf_notice_page()): only a POST with the form token signs out. --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Sign out? | ATIERA</title>
<style>
:root { color-scheme: light dark; --bg: #f4f6fa; --card: #ffffff; --text: #1b2433; --muted: #5b6577; --line: #dde2ea; }
@media (prefers-color-scheme: dark) { :root { --bg: #0f1522; --card: #182133; --text: #e8edf5; --muted: #a3adbf; --line: #2a3650; } }
body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 16px; background: var(--bg); color: var(--text); font: 16px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; }
main { width: 100%; max-width: 440px; background: var(--card); border: 1px solid var(--line); border-radius: 14px; padding: 28px; }
h1 { margin: 0 0 8px; font-size: 22px; } p { margin: 0 0 20px; color: var(--muted); }
.actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; } .actions form { margin: 0; display: flex; }
.actions a, .actions button { box-sizing: border-box; display: inline-flex; align-items: center; justify-content: center; height: 44px; margin: 0; padding: 0 18px; border-radius: 8px; border: 1px solid var(--line); background: var(--card); color: var(--text); font: 600 13px/1.4 system-ui, sans-serif; text-decoration: none; cursor: pointer; }
.actions .primary { background: #244b85; border-color: #244b85; color: #fff; }
</style>
</head>
<body>
<main>
  <h1>Sign out?</h1>
  <p>You are still signed in. Choose Sign out to end this session on this browser.</p>
  <div class="actions">
    <form method="post" action="/logout.php">@csrf<button type="submit" class="primary">Sign out</button></form>
    <a href="{{ route('shared.dashboard', absolute: false) }}">Stay signed in</a>
  </div>
</main>
</body>
</html>
