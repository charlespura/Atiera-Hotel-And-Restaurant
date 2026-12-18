{{-- "Export ready" (legacy hr_export_ready() in app/System/export.php): the one-time password, shown once, and the download. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ __('Export ready | ATIERA') }}</title>
@include('partials.page-assets')
@verbatim
<style>
  body{background:var(--app-bg,#f3f6fa);color:var(--text);font-family:inherit;display:flex;justify-content:center;padding:48px 16px}
  .export-box{max-width:560px;width:100%;background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:28px}
  .export-box h1{font-size:22px;font-weight:700;margin:0 0 12px}.export-box p{margin:12px 0;line-height:1.5}
  .export-password{margin:18px 0;padding:16px;border-radius:12px;background:var(--accent-soft);border:1px solid var(--accent);display:grid;gap:10px;justify-items:start}
  .export-password span{font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--muted)}
  .export-password strong{font-family:ui-monospace,Menlo,Consolas,monospace;font-size:26px;letter-spacing:.08em;color:var(--text);word-break:break-all}
  .export-warning{padding:12px;border-radius:10px;background:var(--surface-muted)}.export-note{font-size:13px;color:var(--muted)}
  .export-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:16px}
</style>
@endverbatim
</head>
<body>
<main class="export-box">
  <h1>{{ __('Your export is ready') }}</h1>
  <dl class="hr-kv">
    <dt>{{ __('Report') }}</dt><dd>{{ $ctx['label'] }}</dd>
    <dt>{{ __('Export ID') }}</dt><dd><code>{{ $ctx['id'] }}</code></dd>
    <dt>{{ __('File') }}</dt><dd>{{ $fileName }}</dd>
  </dl>
  <div class="export-password">
    <span>{{ __('One-time password for this file') }}</span>
    <strong id="export-password">{{ $ctx['password'] }}</strong>
    <button class="ui-button ui-button-secondary" type="button" id="copy-password">{{ __('Copy password') }}</button>
  </div>
  <p class="export-warning">{{ __('This password is shown only once and opens only this file. Send the file and password separately, for example by email and chat. If lost, an admin can look it up in Settings → Export protection.') }}</p>
  @if ($inner)
    <p class="export-note">{{ __('The :type file is in a ZIP locked with AES-256. Open it with 7-Zip or WinRAR on Windows, or The Unarchiver or Keka on Mac. Built-in ZIP tools cannot open AES-locked files.', ['type' => $inner]) }}</p>
  @else
    <p class="export-note">{{ __('Any PDF reader asks for this password when the file is opened.') }}</p>
  @endif
  <div class="export-actions"><a class="ui-button ui-button-primary" href="{{ $download }}">{{ __('Download file') }}</a>
    <button class="ui-button ui-button-secondary" type="button" onclick="window.close(); history.back();">{{ __('Close') }}</button></div>
  <p class="export-note">{{ __('The download link works for :hours hours, only for you.', ['hours' => $hours]) }}</p>
</main>
<script>
document.getElementById("copy-password").addEventListener("click", function () {
  var text = document.getElementById("export-password").textContent, button = this;
  (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () { button.textContent = @json(__('Copied')); },
    function () { var r = document.createRange(); r.selectNodeContents(document.getElementById("export-password")); getSelection().removeAllRanges(); getSelection().addRange(r); });
});
</script>
</body>
</html>
