<!DOCTYPE html>
{{-- Verify a document (legacy public/verify/document.php): public, no sign-in. --}}
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Verify a document | ATIERA Hotel &amp; Restaurant</title>
<link rel="icon" href="/favicon.ico" sizes="any">
<style>
  :root { --bg: #f4f6fa; --card: #fff; --text: #17243b; --muted: #5c6c82; --border: #dce3ed; --accent: #244b85; }
  @media (prefers-color-scheme: dark) { :root { --bg: #0c1220; --card: #151e2f; --text: #e6edf7; --muted: #a6b4c8; --border: #2a384d; --accent: #94b9f4; } }
  * { box-sizing: border-box; }
  body { margin: 0; background: var(--bg); color: var(--text); font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
  main { max-width: 560px; margin: 0 auto; padding: 32px 16px; }
  .brand { text-align: center; margin-bottom: 16px; }
  .card { background: var(--card); border: 1px solid var(--border); border-radius: 14px; padding: 22px; }
  h1 { font-size: 20px; margin: 0 0 6px; }
  .muted { color: var(--muted); margin-top: 0; }
  label { display: grid; gap: 6px; font-weight: 600; margin: 16px 0 12px; }
  input { font: inherit; padding: 10px 12px; border: 1px solid var(--border); border-radius: 8px; background: var(--card); color: var(--text); }
  button { font: inherit; font-weight: 600; padding: 10px 16px; border: 0; border-radius: 8px; background: #244b85; color: #fff; cursor: pointer; }
  .alert { margin-top: 16px; padding: 12px 14px; border-radius: 10px; border: 1px solid; }
  .ok { background: #eaf7ef; color: #20653d; border-color: #b7e3c6; }
  .warn { background: #fff5dc; color: #805b10; border-color: #f0dca6; }
  .bad { background: #fdecec; color: #9b1c1c; border-color: #f3bcbc; }
</style>
</head>
<body>
<main>
  <p class="brand"><img src="/picture/logo2.png" alt="" width="48" height="48"><br><strong>ATIERA Hotel &amp; Restaurant</strong></p>
  <section class="card">
    <h1>Verify a document</h1>
    <p class="muted">Enter the verification code printed at the bottom of a Certificate of Employment or payslip copy.</p>
    <form method="get">
      <label>Verification code
        <input name="code" value="{{ $code }}" maxlength="12" required autocomplete="off" placeholder="10 characters, for example 3FA91C07BE">
      </label>
      <button type="submit">Verify</button>
    </form>
    @if ($limited)
      <div class="alert warn" role="status">Too many checks. Please wait a few minutes.</div>
    @elseif ($code !== '' && $result && $result['status'] === 'Ready')
      <div class="alert ok" role="status"><strong>Valid document.</strong>
        {{ $types[$result['doc_type']] }}@if ($result['period_name']) ({{ $result['period_name'] }})@endif issued to
        <strong>{{ $result['first_name'] }} {{ $result['last_name'] }}</strong>
        on {{ \Carbon\CarbonImmutable::parse($result['processed_at'])->format('F j, Y') }} by ATIERA Hotel &amp; Restaurant Human Resources.</div>
    @elseif ($code !== '')
      <div class="alert bad" role="status"><strong>Not found.</strong> No document was issued with this code. Check the code, or contact ATIERA Human Resources.</div>
    @endif
  </section>
</main>
</body>
</html>
