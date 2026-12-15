<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Sends one plain test email so the SMTP settings in .env can be checked (php artisan mail:test you@gmail.com). */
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

        return self::SUCCESS;
    }
}
