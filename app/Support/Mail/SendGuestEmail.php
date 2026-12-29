<?php

namespace App\Support\Mail;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * One email to a guest, an applicant or a staff account, sent by the queue worker (php artisan queue:work), so the page that asks for it
 * never waits for the mail server and never fails with it. A failed send is tried again after 30 seconds, 2 minutes and
 * 10 minutes; when the last try fails, staff get the StaffNote in their bell. An account link has no StaffNote: the
 * person can ask for a new one, so a lost one is only logged.
 *
 * The email may hold a private link, so it is encrypted while it waits, and it is not left in failed_jobs: the last
 * failure ends the job. An email with a topic is dropped when a newer one with the same topic was queued, so a late
 * retry never sends a guest an old code. With QUEUE_CONNECTION=sync it runs inside the request, with one try.
 */
final class SendGuestEmail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public string $to,
        public string $subject,
        public string $html,
        public ?StaffNote $ifNotSent,
        public ?string $text = null,
        public ?string $topic = null,
        public string $version = '',
    ) {}

    /** Queue the email once the data it is about is saved. An open transaction that is undone sends nothing. */
    public static function later(string $to, string $subject, string $html, ?StaffNote $ifNotSent, ?string $text = null, ?string $topic = null): void
    {
        $email = new self($to, $subject, $html, $ifNotSent, $text, $topic, (string) Str::uuid());
        DB::afterCommit(static function () use ($email): void {
            try {
                if ($email->topic !== null) {
                    Cache::put(self::key($email->topic), $email->version, now()->addDay());
                }
                app(Dispatcher::class)->dispatch($email);
            } catch (Throwable $error) {
                $email->failed($error);
            }
        });
    }

    /** What an email that still waits says is no longer true: do not send it. */
    public static function cancel(string $topic): void
    {
        DB::afterCommit(static fn () => Cache::put(self::key($topic), 'cancelled', now()->addDay()));
    }

    private static function key(string $topic): string
    {
        return 'guest-email:'.$topic;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(): void
    {
        if ($this->topic !== null && ! in_array(Cache::get(self::key($this->topic)), [null, $this->version], true)) {
            return;
        }
        try {
            Mail::html($this->html, function ($message): void {
                $message->to($this->to)->subject($this->subject);
                if ($this->text !== null) {
                    $message->text($this->text);
                }
            });
        } catch (Throwable $error) {
            $inline = ($this->job?->getConnectionName() ?? config('queue.default')) === 'sync';
            if (! $inline && $this->attempts() < $this->tries) {
                throw $error;
            }
            $this->failed($error);
        }
    }

    /** Not sent, and not tried again: tell staff, who can reach the person another way. */
    public function failed(?Throwable $error): void
    {
        Log::warning('A queued email was not sent; the action itself is saved.',
            ['about' => $this->ifNotSent->source ?? 'account email', 'id' => $this->ifNotSent?->sourceId, 'exception' => $error]);
        $this->ifNotSent?->send();
    }
}
