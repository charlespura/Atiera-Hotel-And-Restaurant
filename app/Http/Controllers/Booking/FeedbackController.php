<?php

namespace App\Http\Controllers\Booking;

use App\Core1\Booking\BookingSite;
use App\Support\Db;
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
    public function __invoke(Request $request, BookingSite $site, Notifier $notifier): Response|RedirectResponse
    {
        $token = (string) preg_replace('/[^a-f0-9]/', '', is_string($t = $request->input('t')) ? $t : '');
        $stay = strlen($token) === 32 ? Db::one("SELECT r.reservation_id, r.res_no, r.guest_id, r.arrival, r.departure, g.first_name, t.name AS type_name,
                                                        (SELECT 1 FROM hotel_feedback f WHERE f.reservation_id = r.reservation_id) AS answered
                                                   FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id JOIN hotel_room_types t ON t.type_id = r.type_id
                                                  WHERE r.feedback_token = ? AND r.status = 'Checked out'", [$token]) : null;

        if ($request->isMethod('post')) {
            $rating = (int) $request->input('rating');
            $comments = mb_substr(trim((string) $request->input('comments', '')), 0, 2000);
            if ($stay && ! $stay['answered'] && $rating >= 1 && $rating <= 5 && ! $site->rateLimited('feedback', 5, 600)) {
                Db::exec("INSERT INTO hotel_feedback (feedback_id, reservation_id, guest_id, rating, comments, source)
                          SELECT ?, ?, ?, ?, ?, 'Guest' WHERE NOT EXISTS (SELECT 1 FROM hotel_feedback WHERE reservation_id = ?)",
                    [(string) Str::uuid(), $stay['reservation_id'], $stay['guest_id'], $rating, $comments !== '' ? $comments : null, $stay['reservation_id']]);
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
