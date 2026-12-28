<?php

namespace App\Core1\Hotel;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends one stay's final bill (queued by BillEmail::queue()). A failed send is tried again after 30 seconds, 2 minutes
 * and 10 minutes. With QUEUE_CONNECTION=sync it runs inside the check-out, so there an error is only recorded.
 */
final class SendBillEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(public string $reservationId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(BillEmail $email): void
    {
        try {
            $email->send($this->reservationId);
        } catch (Throwable $error) {
            if (($this->job?->getConnectionName() ?? config('queue.default')) !== 'sync') {
                throw $error;
            }
            Log::warning('Bill email failed; the check-out is saved.', ['reservation_id' => $this->reservationId, 'exception' => $error]);
            $email->failed($this->reservationId);
        }
    }

    public function failed(?Throwable $error): void
    {
        app(BillEmail::class)->failed($this->reservationId);
    }
}
