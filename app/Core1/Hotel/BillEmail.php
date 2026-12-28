<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Mail\StayBillMail;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Notifications\Notifier;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The thank-you email at check-out, with the final bill attached. Making the PDF and talking to the mail server is left to
 * the queue worker (SendBillEmail), so the front desk never waits, and a mail problem never stops a check-out. What
 * became of each email is kept in hotel_bill_emails and shown on the stay.
 */
final class BillEmail
{
    /** Minutes after which an email that still waits probably has no queue worker running to send it. */
    private const LATE_MINUTES = 10;

    public function __construct(
        private HotelOperations $hotel,
        private StayBill $bills,
        private StayBillPdf $pdf,
        private Notifier $notifier,
        private AuditTrail $audit,
    ) {}

    /**
     * Queue the email of a stay that just checked out. Local development emails no guest, like the other guest emails.
     *
     * @param  array<string, mixed>  $res
     * @return bool true when the email is on its way
     */
    public function queue(array $res): bool
    {
        $id = (string) $res['reservation_id'];
        $email = trim((string) ($res['guest_email'] ?? ''));
        if ($email === '' || app()->isLocal()) {
            return false;
        }
        try {
            Db::exec("INSERT INTO hotel_bill_emails (reservation_id, email, status, queued_at) VALUES (?, ?, 'Waiting', ?)
                ON DUPLICATE KEY UPDATE email = VALUES(email), status = 'Waiting', queued_at = VALUES(queued_at), sent_at = NULL", [$id, mb_substr($email, 0, 128), date('Y-m-d H:i:s')]);
            app(Dispatcher::class)->dispatch(new SendBillEmail($id));

            return $this->state($id)['status'] !== 'Failed';
        } catch (Throwable $exception) {
            Log::warning('The bill email could not be queued; the check-out is saved.', ['reservation_id' => $id, 'exception' => $exception]);
            $this->failed($id);

            return false;
        }
    }

    /** Try a failed email again. */
    public function again(string $reservationId): bool
    {
        $res = $this->hotel->findReservation($reservationId);
        if ($res === null || $res['status'] !== 'Checked out' || $this->state($reservationId)['status'] !== 'Failed') {
            throw new RuleViolation(__('Only a bill email that was not sent can be sent again.'));
        }

        return $this->queue($res);
    }

    /** Make the bill as it is now and send it (the queue worker calls this). An email that was sent stays sent once. */
    public function send(string $reservationId): void
    {
        $email = Db::one("SELECT email FROM hotel_bill_emails WHERE reservation_id = ? AND status <> 'Sent'", [$reservationId]);
        if ($email === null) {
            return;
        }
        $paper = $this->bills->emailCopy($reservationId);
        Mail::to($email['email'])->send(new StayBillMail(
            (string) $paper['stay']['guest_name'],
            (string) $paper['hotel']['name'],
            rtrim((string) config('app.url'), '/').'/booking/feedback.php?t='.$paper['stay']['feedback_token'],
            'Bill-'.preg_replace('/[^A-Za-z0-9-]+/', '-', (string) $paper['stay']['res_no']).'.pdf',
            $this->pdf->make($paper),
        ));
        Db::exec("UPDATE hotel_bill_emails SET status = 'Sent', sent_at = ? WHERE reservation_id = ?", [date('Y-m-d H:i:s'), $reservationId]);
        $this->audit->log('core1.bill.email', ['res_no' => $paper['stay']['res_no'], 'total' => $paper['bill']['total']]);
    }

    /** Every try failed: say so on the stay and tell the front desk. */
    public function failed(string $reservationId): void
    {
        try {
            Db::exec("UPDATE hotel_bill_emails SET status = 'Failed' WHERE reservation_id = ? AND status = 'Waiting'", [$reservationId]);
            $res = $this->hotel->findReservation($reservationId);
            $this->notifier->permission('frontdesk.manage', null, 'hotel_reservations', $reservationId, 'Bill email not sent',
                'The final bill of '.($res['guest_name'] ?? '').' ('.($res['res_no'] ?? '').') could not be emailed. Open the stay at the front desk to send it again or print it.');
        } catch (Throwable $exception) {
            Log::warning('The failed bill email could not be recorded.', ['reservation_id' => $reservationId, 'exception' => $exception]);
        }
    }

    /** @return array{email: string, status: string, late: bool} what became of the email; status '' when there was none */
    public function state(string $reservationId): array
    {
        $row = Db::one('SELECT email, status, queued_at FROM hotel_bill_emails WHERE reservation_id = ?', [$reservationId]);

        return [
            'email' => (string) ($row['email'] ?? ''),
            'status' => (string) ($row['status'] ?? ''),
            'late' => ($row['status'] ?? '') === 'Waiting' && strtotime((string) $row['queued_at']) < now()->subMinutes(self::LATE_MINUTES)->getTimestamp(),
        ];
    }
}
