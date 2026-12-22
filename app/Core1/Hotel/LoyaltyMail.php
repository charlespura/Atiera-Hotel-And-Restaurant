<?php

namespace App\Core1\Hotel;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Emails to loyalty members. Local development sends nothing, like the other guest emails. */
final class LoyaltyMail
{
    /**
     * @param  list<string>  $paragraphs
     * @return bool false (and logged) when the email could not be sent
     */
    public function send(string $to, string $subject, array $paragraphs): bool
    {
        if (app()->isLocal()) {
            return true;
        }
        $html = implode('', array_map(static fn (string $p): string => '<p>'.e($p).'</p>', $paragraphs))
            .'<p style="color:#68758b;font-size:13px">ATIÉRA Hotel &amp; Restaurant · Loyalty</p>';
        try {
            Mail::html($html, static function ($message) use ($to, $subject): void {
                $message->to($to)->subject($subject);
            });

            return true;
        } catch (Throwable $exception) {
            Log::warning('Loyalty email failed.', ['exception' => $exception]);

            return false;
        }
    }
}
