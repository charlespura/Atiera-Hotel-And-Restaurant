<?php

namespace App\Http\Controllers\Booking;

use App\Core1\Booking\BookingSite;
use App\Core1\Hotel\LostFoundService;
use App\Exceptions\RuleViolation;
use App\Support\Lookups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Lost something?" on the guest website (legacy public/booking/lost-found.php): a guest reports a lost item (a CORE1
 * Lost & Found inquiry, reference number by email) and checks its status with the reference and their email. No
 * item details from storage are shown; the desk contacts the guest with a claim code when it finds a match.
 */
final class LostFoundController
{
    private const BASE = '/booking/lost-found.php';

    private const FIELDS = ['guest_name', 'email', 'phone', 'res_no', 'category', 'description', 'lost_place', 'lost_on'];

    public function __invoke(Request $request, BookingSite $site, LostFoundService $lostFound): Response|RedirectResponse
    {
        $session = $request->session();
        if ($request->isMethod('post')) {
            $in = fn (string $key): string => trim(is_string($value = $request->input($key)) ? $value : '');
            if ($in('website') !== '') { // honeypot: a bot filled the hidden field
                return redirect(self::BASE.'?view=done');
            }
            $action = $in('action');
            if ($action === 'report') {
                if ($site->rateLimited('lost_found', 3, 3600)) {
                    $site->flash('danger', 'Too many reports from this device. Please call the front desk instead.');

                    return redirect(self::BASE);
                }
                try {
                    $phone = $in('phone') !== '' ? BookingSite::mobile($in('phone')) : '';
                    if ($phone === null) {
                        throw new RuleViolation(__('Check your mobile number. :value1', ['value1' => BookingSite::MOBILE_HINT]));
                    }
                    $inquiry = $lostFound->createInquiry([
                        'guest_name' => $in('guest_name'), 'email' => $in('email'), 'phone' => $phone, 'res_no' => $in('res_no'),
                        'category' => $in('category'), 'description' => $in('description'), 'lost_place' => $in('lost_place'), 'lost_on' => $in('lost_on'),
                    ], 'Guest website', null);
                    $session->put('lost_found_ref', $inquiry['ref_no']);

                    return redirect(self::BASE.'?view=done');
                } catch (RuleViolation $error) {
                    $site->flash('danger', $error->getMessage());
                    $session->put('lost_found_form', array_intersect_key($request->only(self::FIELDS), array_flip(self::FIELDS)));

                    return redirect(self::BASE);
                }
            }
            if ($action === 'status') {
                if ($site->rateLimited('lost_found_status', 10, 600)) {
                    $site->flash('danger', 'Too many tries. Please wait a few minutes.');
                } elseif ($status = $lostFound->guestStatus($in('ref_no'), $in('email'))) {
                    $session->put('lost_found_status', $status);
                } else {
                    $site->flash('warning', 'We could not find a report with that reference number and email address.');
                }

                return redirect(self::BASE.'?view=status');
            }

            return redirect(self::BASE);
        }

        $view = in_array($request->query('view'), ['status', 'done'], true) ? $request->query('view') : 'report';

        return BookingPage::render('lost-found', [
            'view' => $view,
            'form' => (array) $session->pull('lost_found_form', []) + ['lost_on' => date('Y-m-d')] + array_fill_keys(self::FIELDS, ''),
            'reference' => $session->get('lost_found_ref'),
            'status' => $session->pull('lost_found_status'),
            'categories' => Lookups::types('lost_item_category'),
            'phone' => $site->info()['phone'],
            'today' => date('Y-m-d'),
            'yearAgo' => date('Y-m-d', strtotime('-1 year')),
            'example' => 'LQ-'.date('Y').'-0001',
        ]);
    }
}
