<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Support\Mail\SendGuestEmail;

/**
 * The sign-in emails (legacy app/Services/Mail/*.php and the forgot-password and new-sign-in emails), sent with Laravel
 * Mail. The device code is sent at once, because the person waits for it and the page says when it failed. The others go
 * through the queue, so the page never waits for the mail server.
 */
final class AuthMail
{
    private const STYLE = 'body{font-family:Arial,sans-serif;line-height:1.6;color:#333}.container{max-width:600px;margin:0 auto;padding:20px}'
        .'.header{background:linear-gradient(135deg,#1b2f73 0%,#0f1c49 100%);color:#fff;padding:30px;text-align:center;border-radius:10px 10px 0 0}'
        .'.content{background:#f9f9f9;padding:30px;border-radius:0 0 10px 10px}.button{display:inline-block;background:#1b2f73;color:#fff;padding:12px 30px;text-decoration:none;border-radius:5px;font-weight:bold;margin:20px 0}'
        .'.code{font-size:16px;background:#f1f1f1;padding:15px;border-radius:5px;word-break:break-all;margin:20px 0;font-family:monospace}'
        .'.big{font-size:32px;font-weight:bold;letter-spacing:10px;color:#1b2f73;text-align:center;margin:30px 0;padding:20px;background:#fff;border-radius:8px;border:2px dashed #1b2f73}'
        .'.info{background:#fff;padding:15px;border-left:4px solid #4CAF50;margin:20px 0}.warning{color:#b54708;font-weight:bold}'
        .'.footer{margin-top:30px;padding-top:20px;border-top:1px solid #ddd;color:#777;font-size:12px;text-align:center}';

    private static function page(string $title, string $body): string
    {
        return '<!DOCTYPE html><html><head><style>'.self::STYLE.'</style></head><body><div class="container"><div class="header"><h1>'.$title
            .'</h1></div><div class="content">'.$body.'<div class="footer"><p>This is an automated message from ATIERA Hotel &amp; Restaurant.</p><p>Please do not reply to this email.</p></div></div></div></body></html>';
    }

    /** The 6-digit code for a browser this account has not trusted yet. */
    public static function deviceCode(string $email, string $code, string $device, int $minutes): bool
    {
        $days = LoginSecurity::DEVICE_DAYS;

        return LoginSecurity::mail($email, 'Device Verification Code', self::page('🔐 Device Verification Required',
            '<p>Hello,</p><p>A new sign-in attempt was detected from:</p><div class="info"><strong>Device:</strong> '.e($device).'<br><strong>Time:</strong> '
            .e(now()->format('Y-m-d H:i:s')).'<br><strong>IP address:</strong> '.e((string) request()->ip()).'</div>'
            ."<p>To verify this browser, enter this code. It will then be trusted for <strong>$days days</strong>.</p>"
            .'<div class="big">'.e($code)."</div><p class=\"warning\">⚠️ This code expires in $minutes minutes</p>"
            .'<p>If you did not try to sign in, ignore this email and change your password.</p>'));
    }

    /** The link that verifies a new account's email address. */
    public static function verifyEmail(string $email, string $username, string $link, int $hours = 24): void
    {
        SendGuestEmail::later($email, 'Verify Your Email Address', self::page('📧 Verify Your Email Address',
            '<p>Hello <strong>'.e($username).'</strong>,</p><p>To finish setting up your account, verify your email address:</p>'
            .'<div style="text-align:center"><a href="'.e($link).'" class="button">Verify Email Address</a></div><p>Or copy this link into your browser:</p>'
            .'<div class="code">'.e($link)."</div><p class=\"warning\">⚠️ This link expires in $hours hours</p><p>If you did not expect this, ignore this email.</p>"), null, topic: self::linkTopic($email));
    }

    /** "Forgot password": the one-hour reset link. */
    public static function passwordReset(string $email, string $username, string $link): void
    {
        SendGuestEmail::later($email, 'Password Reset Request - ATIERA', self::page('🔐 Password Reset Request',
            '<p>Hello <strong>'.e($username).'</strong>,</p><p>We received a request to reset your ATIERA password. If you did not ask for it, ignore this email.</p>'
            .'<div style="text-align:center"><a href="'.e($link).'" class="button">Reset Your Password</a></div><p>Or copy this link into your browser:</p>'
            .'<div class="code">'.e($link).'</div><p class="warning">⚠️ This link expires in 1 hour.</p>'), null, topic: self::linkTopic($email));
    }

    /** An account keeps one link at a time (verify or reset), so a newer email replaces one that still waits. */
    private static function linkTopic(string $email): string
    {
        return 'account-link:'.hash('sha256', mb_strtolower($email));
    }

    /** "New sign-in to your account", with the one-time "This wasn't me" button. */
    public static function newSignIn(string $email, string $name, string $label, string $ip, string $method, string $when, string $link): void
    {
        $row = static fn (string $k, string $v): string => '<tr><td style="padding:4px 12px 4px 0;color:#68758b">'.$k.'</td><td>'.e($v).'</td></tr>';

        SendGuestEmail::later($email, 'New sign-in to your ATIERA account',
            '<p>Hello '.e($name).',</p><p>Your ATIERA account was just signed in on a browser it has not used before.</p>'
            .'<table style="border-collapse:collapse;margin:12px 0">'.$row('Browser', $label).$row('IP address', $ip).$row('Signed in with', $method).$row('Time', $when).'</table>'
            .'<p>If this was you, you can ignore this email.</p>'
            .'<p><a href="'.e($link).'" style="display:inline-block;padding:10px 18px;background:#b42318;color:#fff;border-radius:8px;text-decoration:none">This wasn\'t me</a></p>'
            .'<p style="color:#68758b;font-size:13px">The button signs your account out everywhere. Then change your password. It works once, for 7 days.</p>', null);
    }
}
