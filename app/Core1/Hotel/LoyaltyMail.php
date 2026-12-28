<?php

namespace App\Core1\Hotel;

use App\Support\Mail\SendGuestEmail;
use App\Support\Mail\StaffNote;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Emails to loyalty members. Local development sends nothing, like the other guest emails. */
final class LoyaltyMail
{
    /**
     * Send it now, for a caller that must know whether it went out: the points code the guest is waiting for at the
     * desk, and the emails of the daily job, which no page waits for.
     *
     * @param  list<string>  $paragraphs
     * @return bool false (and logged) when the email could not be sent
     */
    public function send(string $to, string $subject, array $paragraphs): bool
    {
        if (app()->isLocal()) {
            return true;
        }
        try {
            Mail::html(self::html($paragraphs), static function ($message) use ($to, $subject): void {
                $message->to($to)->subject($subject);
            });

            return true;
        } catch (Throwable $exception) {
            Log::warning('Loyalty email failed.', ['exception' => $exception]);

            return false;
        }
    }

    /**
     * Send it from the queue, so the page does not wait. $ifNotSent is the message staff get when it never goes out.
     *
     * @param  array<string, mixed>  $member
     * @param  list<string>  $paragraphs
     */
    public function later(array $member, string $subject, array $paragraphs, string $ifNotSent): void
    {
        if (app()->isLocal()) {
            return;
        }
        SendGuestEmail::later((string) $member['email'], $subject, self::html($paragraphs),
            new StaffNote('loyalty.enroll', null, 'loyalty_members', (string) $member['member_id'], 'Loyalty email not sent: '.$member['member_no'], $ifNotSent));
    }

    /** @param  list<string>  $paragraphs */
    private static function html(array $paragraphs): string
    {
        return implode('', array_map(static fn (string $p): string => '<p>'.e($p).'</p>', $paragraphs))
            .'<p style="color:#68758b;font-size:13px">ATIÉRA Hotel &amp; Restaurant · Loyalty</p>';
    }
}
