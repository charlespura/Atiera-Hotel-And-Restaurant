<?php

namespace App\Hr4\Diagnostics;

use App\Support\Db;
use App\Support\Mail\StaffNote;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails one referral slip to the clinic (queued by Diagnostics::emailReferral()). A failed send is tried again after
 * 30 seconds, 2 minutes and 10 minutes; when the last try fails, the HR approvers are told in their bell, so they can
 * send the slip themselves. It names a patient and a check-up, so it is encrypted while it waits.
 */
final class SendReferralEmail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     */
    public function __construct(
        public string $requestId,
        public string $file,
        public string $refNo,
        public string $patient,
        public ?string $departmentId,
        public array $to,
        public array $cc,
        public string $subject,
        public string $html,
    ) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(Diagnostics $diagnostics): void
    {
        // A new date or clinic makes a new slip, with its own email: never send the clinic the slip it replaced.
        if (Db::val('SELECT referral_file FROM diag_requests WHERE request_id = ?', [$this->requestId]) !== $this->file) {
            return;
        }
        Mail::html($this->html, function ($message) use ($diagnostics): void {
            $message->to($this->to)->subject($this->subject)
                ->attach($diagnostics->privatePath($this->file), ['as' => 'REF-'.$this->refNo.'.pdf', 'mime' => 'application/pdf']);
            if ($this->cc) {
                $message->cc($this->cc);
            }
        });
    }

    public function failed(?Throwable $error): void
    {
        Log::warning('A referral email was not sent; the request itself is saved.', ['request_id' => $this->requestId, 'exception' => $error]);
        (new StaffNote('diagnostic.approve', $this->departmentId, 'diag_requests', $this->requestId, 'Referral email not sent: '.$this->refNo,
            'The referral slip of '.$this->patient.' could not be emailed to '.implode(', ', $this->to).'. Open the request, download the slip and send it to the clinic yourself.'))->send();
    }
}
