<?php

namespace App\Http\Controllers\Booking;

use App\Core1\Booking\BookingQueries;
use App\Core1\Booking\BookingSite;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guest feedback after check-out (legacy public/booking/feedback.php). The link (?t=token) is given at check-out and
 * works once per stay; ratings appear in CORE1 → Guests → Feedback. A rating of 2 or less tells guest managers.
 */
final class FeedbackController
{
    public function __invoke(Request $request, BookingSite $site, Notifier $notifier, BookingQueries $queries): Response|RedirectResponse
    {
        $token = (string) preg_replace('/[^a-f0-9]/', '', is_string($t = $request->input('t')) ? $t : '');
        $stay = strlen($token) === 32 ? $queries->stayForFeedback($token) : null;

        if ($request->isMethod('post')) {
            $rating = (int) $request->input('rating');
            $comments = mb_substr(trim((string) $request->input('comments', '')), 0, 2000);
            if ($stay && ! $stay['answered'] && $rating >= 1 && $rating <= 5 && ! $site->rateLimited('feedback', 5, 600)) {
                $queries->saveFeedback((string) Str::uuid(), (string) $stay['reservation_id'], (string) $stay['guest_id'], $rating, $comments !== '' ? $comments : null);
                if ($rating <= 2) {
                    $notifier->permission('guest.manage', null, 'hotel_feedback', $stay['reservation_id'], 'Low guest rating ('.$rating.'/5)',
                        $stay['res_no'].': '.mb_substr($comments, 0, 200));
                }
                $site->flash('success', 'Thank you for your feedback.');
            } elseif (! $stay || $stay['answered']) {
                $site->flash('info', 'This feedback link was already used or has expired.');
            } else {
                $site->flash('danger', 'Please choose a rating from 1 to 5 stars.');
            }

            return redirect('/booking/feedback.php?'.http_build_query(['t' => $token]));
        }

        return BookingPage::render('feedback', ['token' => $token, 'stay' => $stay ? [
            'first_name' => $stay['first_name'], 'type_name' => $stay['type_name'], 'res_no' => $stay['res_no'], 'answered' => (bool) $stay['answered'],
            'arrival_text' => Format::date($stay['arrival']), 'departure_text' => Format::date($stay['departure']),
        ] : null]);
    }
}
