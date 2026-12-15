<?php

namespace App\Console\Commands;

use App\Mail\NotificationMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one plain test email so the SMTP settings in .env can be checked (php artisan mail:test you@gmail.com),
 * and shows the link a notification email's button would open, with a warning when APP_URL looks wrong.
 */
final class MailTestCommand extends Command
{
    protected $signature = 'mail:test {to : Address to send the test email to}';

    protected $description = 'Send a test email with the current MAIL_* settings';

    public function handle(): int
    {
        $to = (string) $this->argument('to');
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->error("'$to' is not a valid email address.");

            return self::FAILURE;
        }
        $mailer = (string) config('mail.default');
        $smtp = (array) config('mail.mailers.smtp');
        $this->line('Mailer:  '.$mailer);
        $this->line('Host:    '.($smtp['host'] ?? '-').':'.($smtp['port'] ?? '-'));
        $this->line('User:    '.($smtp['username'] ?? '-'));
        $this->line('From:    '.config('mail.from.address').' ('.config('mail.from.name').')');
        if ($mailer === 'log') {
            $this->warn('MAIL_MAILER is "log": the email only goes to storage/logs, nothing is really sent. Set MAIL_MAILER=smtp.');
        }
        $app = (string) config('app.name');
        try {
            Mail::raw("This is a test email from $app.\n\nIf you can read this, your mail settings work.\nSent: ".now()->format('F j, Y g:i A'), static function ($message) use ($to, $app): void {
                $message->to($to)->subject("[$app] Test email");
            });
        } catch (Throwable $error) {
            $this->error('Sending failed: '.$error->getMessage());

            return self::FAILURE;
        }
        $this->info("Sent to $to. Check the inbox (and Spam).");
        $this->checkLink();

        return self::SUCCESS;
    }

    /** Prints the link notification emails use and warns when APP_URL does not reach the running Atiera. */
    private function checkLink(): void
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        $this->line('');
        $this->line('APP_URL: '.($appUrl !== '' ? $appUrl : '(empty)'));
        $this->line('Email button link: '.NotificationMail::openUrl(123).'  (example for notification 123)');
        $parts = parse_url($appUrl);
        if ($appUrl === '' || ! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            $this->warn('Warning: APP_URL is not a full address (like https://atiera.example.com). Email buttons will not open.');

            return;
        }
        if (in_array(strtolower($parts['host']), ['localhost', '127.0.0.1', '::1', '[::1]'], true)) {
            $this->warn('Warning: APP_URL points to this computer ('.$parts['host'].'). The button only opens on this computer, not on a phone or for other people.');
        }
        if (preg_match('#/public/?$#i', (string) ($parts['path'] ?? '')) === 1) {
            $this->warn('Warning: APP_URL ends in /public. Point the web server at the public folder and drop /public from APP_URL.');
        }
        try {
            $response = Http::timeout(5)->get($appUrl.'/up');
            $answered = $response->successful();
            $status = (string) $response->status();
        } catch (Throwable $error) {
            $answered = false;
            $status = $error->getMessage();
        }
        if ($answered) {
            $this->info('Atiera answered at APP_URL, so the button opens the running server.');
        } else {
            $this->warn("Warning: Atiera did not answer at $appUrl/up ($status). APP_URL does not match the running server, so the email button will not open it.");
            $this->warn('Set APP_URL in .env to the address you open Atiera at, then run php artisan config:clear and restart php artisan queue:work.');
        }
    }
}
