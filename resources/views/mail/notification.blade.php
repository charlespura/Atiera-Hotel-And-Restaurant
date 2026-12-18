{{-- One bell notification as an email (App\Mail\NotificationMail). Inline styles: mail apps drop <style> blocks. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $title }}</title>
</head>
<body style="margin:0; padding:0; background-color:#f1f5f9; font-family:Arial, Helvetica, sans-serif; color:#1e293b; line-height:1.6;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9; padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px; background-color:#ffffff; border:1px solid #e2e8f0; border-radius:10px;">
    <tr><td style="background-color:#183867; padding:18px 24px; border-radius:10px 10px 0 0;">
        <div style="color:#ffffff; font-size:18px; font-weight:bold; letter-spacing:1px;">ATIERA</div>
        <div style="color:#cbd5e1; font-size:12px;">{{ $appName }}</div>
    </td></tr>
    <tr><td style="padding:24px;">
        <p style="margin:0 0 6px 0; font-size:12px; color:#64748b; text-transform:uppercase; letter-spacing:0.5px;">{{ $module }}@if ($needsAction) &middot; <span style="color:#b45309;">{{ __('Action needed') }}</span>@endif</p>
        <h1 style="margin:0 0 14px 0; font-size:20px; color:#0f172a;">{{ $title }}</h1>
        <p style="margin:0 0 12px 0;">{{ __('Hi :name,', ['name' => $name]) }}</p>
        <p style="margin:0 0 20px 0;">{!! nl2br(e($body)) !!}</p>
        <table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="background-color:#244b85; border-radius:6px;">
            <a href="{{ $openUrl }}" style="display:inline-block; padding:11px 22px; color:#ffffff; text-decoration:none; font-weight:bold;">{{ $label }}</a>
        </td></tr></table>
        <p style="margin:20px 0 0 0; font-size:13px; color:#64748b;">{{ $date }} &middot; <a href="{{ $allUrl }}" style="color:#244b85;">{{ __('All notifications') }}</a></p>
    </td></tr>
    <tr><td style="padding:14px 24px; background-color:#f8fafc; border-top:1px solid #e2e8f0; border-radius:0 0 10px 10px; font-size:12px; color:#64748b;">
        {{ __('This is an automatic message from :app. Please do not reply. To change your emails, open Settings → Notification Preferences.', ['app' => $appName]) }}
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
