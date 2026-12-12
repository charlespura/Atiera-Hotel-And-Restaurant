<?php

namespace App\Http\Controllers\Booking;

use App\Core1\Booking\BookingSite;
use App\Core1\Hotel\HotelOperations;
use App\Core2\Restaurant\QrGuestService;
use App\Fin\Financials\BudgetGuard;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The guest website's landing page (legacy public/booking/index.php): the stay planner and room types with the price
 * for the whole stay, a room request (the front desk confirms it in CORE1 → Reservations), a table request (CORE2 →
 * Tables), and "My booking" (a RES-… or TBL-… request by reference and email). Nothing is charged online. Spam
 * protection: a hidden honeypot field and attempt limits on every form.
 */
final class HomeController
{
    private const BASE = '/booking/index.php';

    public function __invoke(Request $request, BookingSite $site, HotelOperations $hotel, BudgetGuard $numbers, Notifier $notifier): View|RedirectResponse
    {
        $session = $request->session();
        $in = fn (string $key, string $default = ''): string => is_scalar($value = $request->input($key)) ? trim((string) $value) : $default;
        $date = static function (string $value): ?string {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

            return $parsed && $parsed->format('Y-m-d') === $value ? $value : null;
        };
        $self = static fn (array $query = []): string => url(self::BASE).($query ? '?'.http_build_query($query) : '');
        $today = date('Y-m-d');
        $arrival = $date($in('arrival')) ?: date('Y-m-d', strtotime('+1 day'));
        $departure = $date($in('departure')) ?: date('Y-m-d', strtotime($arrival.' +1 day'));
        $guests = max(1, min(12, (int) $in('guests', '2')));
        $info = $site->info();
        $customer = $site->customer();

        if ($request->isMethod('post')) {
            $action = $in('action');
            if ($action === 'request') {
                return $this->requestRoom($request, $site, $hotel, $numbers, $notifier, $in, $self, $customer, $arrival, $departure, $guests, $today);
            }
            if ($action === 'table') {
                return $this->requestTable($request, $site, $numbers, $notifier, $in, $date, $self, $customer, $info);
            }
            if ($action === 'lookup') {
                if ($site->rateLimited('booking_lookup', 10, 600)) {
                    $site->flash('danger', 'Too many attempts. Please wait a few minutes.');

                    return redirect($self(['status' => 1]));
                }
                $ref = strtoupper($in('res_no'));
                $email = mb_strtolower($in('email'));
                $found = str_starts_with($ref, 'TBL-')
                    ? Db::one("SELECT b.booking_no AS ref, 'table' AS kind, b.status, b.reserved_at, b.party_size, b.review_note, o.name AS outlet_name
                                 FROM rest_table_bookings b JOIN rest_outlets o ON o.outlet_id = b.outlet_id WHERE b.booking_no = ? AND b.email = ?", [$ref, $email])
                    : Db::one("SELECT r.res_no AS ref, 'room' AS kind, r.status, r.arrival, r.departure, r.stay_total, t.name AS type_name FROM hotel_reservations r
                                 JOIN hotel_guests g ON g.guest_id = r.guest_id JOIN hotel_room_types t ON t.type_id = r.type_id WHERE r.res_no = ? AND g.email = ?", [$ref, $email]);
                $session->put('booking_lookup', $found ?: false);

                return redirect($self(['status' => 1]));
            }

            return redirect($self());
        }

        $nights = static fn (string $from, string $to): int => $hotel->nights($from, $to);
        $searched = $request->query('arrival', '') !== '' || $request->query('departure', '') !== '';
        $validDates = $arrival >= $today && $departure > $arrival && $hotel->nights($arrival, $departure) <= 30;
        $rooms = [];
        foreach (Db::all('SELECT * FROM hotel_room_types WHERE is_active = 1 ORDER BY sort_order, base_rate') as $type) {
            $room = $type + ['photos' => BookingSite::roomPhotos($type), 'state' => 'browse', 'free' => null, 'quote' => null];
            if ($searched && $validDates) {
                $room['free'] = $hotel->available((string) $type['type_id'], $arrival, $departure);
                if ($guests > (int) $type['max_guests']) {
                    $room['state'] = 'too_small';
                } elseif ($room['free'] < 1) {
                    $room['state'] = 'full';
                } else {
                    $room['state'] = 'open';
                    $room['quote'] = $hotel->quote((string) $type['type_id'], $arrival, $departure, $guests);
                }
            }
            $rooms[] = $room;
        }
        if ($searched && $validDates) {
            usort($rooms, static fn ($a, $b) => ($a['state'] !== 'open') <=> ($b['state'] !== 'open'));
        }
        $typeId = (string) $request->query('type', '');
        $chosen = $typeId !== '' ? (array_values(array_filter($rooms, static fn ($r) => $r['type_id'] === $typeId))[0] ?? null) : null;
        if ($chosen && $validDates && ! $chosen['quote']) {
            $free = $hotel->available((string) $chosen['type_id'], $arrival, $departure);
            $chosen['quote'] = $free > 0 && $guests <= (int) $chosen['max_guests'] ? $hotel->quote((string) $chosen['type_id'], $arrival, $departure, $guests) : null;
        }
        $hero = array_slice(BookingSite::photos('site', 'hero'), 0, 3);
        $heroFallback = ['hero-room.jpg', 'hero-dining.jpg', 'events-ballroom.jpg'];
        for ($i = count($hero); $i < 3; $i++) {
            $hero[] = ['url' => QrGuestService::photoUrl('asset:'.$heroFallback[$i]), 'caption' => ''];
        }
        $outlets = BookingSite::outlets();
        $bookingDone = $session->get('booking_done');
        $tableDone = $session->get('table_done');
        $view = match (true) {
            $request->query('done', '') !== '' && ! empty($bookingDone) => 'done',
            $request->query('table_done', '') !== '' && ! empty($tableDone) => 'table_done',
            $request->query('status', '') !== '' => 'status',
            $chosen !== null => 'request',
            default => 'home',
        };

        return view('booking.index', [
            'view' => $view,
            'titles' => ['done' => 'Request sent', 'table_done' => 'Table request sent', 'status' => 'My booking', 'request' => $chosen['name'] ?? 'Book', 'home' => 'Stay and dine'],
            'self' => $self,
            'customer' => $customer,
            'info' => $info,
            'icon' => self::icon(...),
            'peso' => static fn ($value): string => '₱'.number_format((float) $value, fmod((float) $value, 1.0) == 0.0 ? 0 : 2),
            'time12' => static fn (string $t): string => date('g:i A', strtotime("2000-01-01 $t")),
            'bookingDone' => $bookingDone,
            'tableDone' => $tableDone,
            'lookup' => $view === 'status' ? $session->pull('booking_lookup') : null,
            'today' => $today,
            'arrival' => $arrival,
            'departure' => $departure,
            'guests' => $guests,
            'nights' => $nights,
            'searched' => $searched,
            'validDates' => $validDates,
            'editingDates' => $request->query('edit_dates') === '1',
            'rooms' => $rooms,
            'chosen' => $chosen,
            'hero' => $hero,
            'eventPhotos' => BookingSite::photos('site', 'events') ?: [['url' => QrGuestService::photoUrl('asset:events-ballroom.jpg'), 'caption' => 'Function hall'],
                ['url' => QrGuestService::photoUrl('asset:events-wedding.jpg'), 'caption' => '']],
            'outlets' => $outlets,
            'bookable' => array_values(array_filter($outlets, static fn ($o) => $o['takes_bookings'] && BookingSite::tableSlots($o))),
            'menu' => Db::all("SELECT m.name, m.category, m.price, m.description FROM rest_menu_items m
                                LEFT JOIN hr_configurable_types ct ON ct.group_key = 'restaurant_category' AND ct.name = m.category
                               WHERE m.is_available = 1 ORDER BY COALESCE(ct.sort_order, 9999), m.category, m.name LIMIT 8"),
            'halls' => Db::all("SELECT name, capacity FROM facilities WHERE type = 'Hall' AND is_active = 1 ORDER BY capacity DESC"),
            'tableForm' => (array) $session->pull('table_form', []),
            'tagline' => explode(',', $info['tagline'], 2),
        ]);
    }

    private function requestRoom(Request $request, BookingSite $site, HotelOperations $hotel, BudgetGuard $numbers, Notifier $notifier, callable $in, callable $self,
        ?array $customer, string $arrival, string $departure, int $guests, string $today): RedirectResponse
    {
        $type = Db::one('SELECT * FROM hotel_room_types WHERE type_id = ? AND is_active = 1', [$in('type_id')]);
        $first = mb_substr(trim($customer['first_name'] ?? $in('first_name')), 0, 80);
        $last = mb_substr(trim($customer['last_name'] ?? $in('last_name')), 0, 80);
        // A signed-in guest's verified address owns the booking, even if the browser edits the form.
        $email = $customer['email'] ?? mb_strtolower($in('email'));
        $phone = BookingSite::mobile($in('phone'));
        $error = null;
        if ($in('website') !== '') {
            $error = 'Your request could not be sent.'; // honeypot filled in: a bot
        } elseif ($site->rateLimited('booking_request', 3, 900)) {
            $error = 'Too many requests. Please wait a few minutes, or call the hotel.';
        } elseif (! $type || $arrival < $today || $departure <= $arrival || $hotel->nights($arrival, $departure) > 30) {
            $error = 'Choose a room and valid dates (up to 30 nights, starting today or later).';
        } elseif ($first === '' || $last === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter your name and a valid email so we can confirm your booking.';
        } elseif ($phone === null) {
            $error = 'Enter a mobile number such as 09171234567 or +639171234567. For a number abroad, start with + and the country code.';
        } elseif ($guests > (int) $type['max_guests']) {
            $error = $type['name'].' sleeps up to '.(int) $type['max_guests'].' guests.';
        } elseif ($hotel->available((string) $type['type_id'], $arrival, $departure) < 1) {
            $error = 'Sorry, '.$type['name'].' was just booked for those dates. Please choose another room.';
        } elseif (! $request->filled('consent')) {
            $error = 'Please agree to how we use your information.';
        }
        if ($error) {
            $site->flash('danger', $error);

            return redirect($self(['arrival' => $arrival, 'departure' => $departure, 'guests' => $guests] + ($type ? ['type' => $type['type_id']] : [])));
        }
        $quote = $hotel->quote((string) $type['type_id'], $arrival, $departure, $guests);
        $id = (string) Str::uuid();
        $requests = mb_substr($in('special_requests'), 0, 500);
        $no = Db::tx(function () use ($hotel, $numbers, $id, $first, $last, $email, $phone, $type, $arrival, $departure, $guests, $quote, $requests): string {
            $guestId = $hotel->upsertGuest($first, $last, $email, $phone);
            $no = $numbers->nextNumber('RES');
            Db::exec("INSERT INTO hotel_reservations (reservation_id, res_no, guest_id, type_id, arrival, departure, adults, rate, stay_total, source, status, special_requests)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Online', 'Request', ?)",
                [$id, $no, $guestId, $type['type_id'], $arrival, $departure, $guests, $quote['rate'], $quote['total'], $requests !== '' ? $requests : null]);

            return $no;
        });
        $notifier->permission('reservation.manage', null, 'hotel_reservations', $id, 'Online booking request '.$no,
            "$first $last asks for ".$type['name'].' from '.Format::date($arrival, 'M j').' to '.Format::date($departure, 'M j').' ('.Format::money($quote['total']).').');
        if (! app()->environment('local')) {
            BookingSite::mail($email, "We received your booking request $no",
                '<p>Dear '.e($first).',</p><p>Thank you. We received your request for a '.e($type['name']).' from '.Format::date($arrival).' to '.Format::date($departure)
                .' ('.Format::money($quote['total']).', VAT included). Our front desk will confirm it and send the deposit details.</p><p>Reference: <strong>'.e($no).'</strong></p><p>ATIERA Hotel &amp; Restaurant</p>');
        }
        $request->session()->put('booking_done', ['no' => $no, 'room' => $type['name'], 'arrival' => $arrival, 'departure' => $departure, 'total' => $quote['total'], 'email' => $email]);

        return redirect($self(['done' => 1]));
    }

    private function requestTable(Request $request, BookingSite $site, BudgetGuard $numbers, Notifier $notifier, callable $in, callable $date, callable $self,
        ?array $customer, array $info): RedirectResponse
    {
        $outlet = Db::one('SELECT * FROM rest_outlets WHERE outlet_id = ? AND is_active = 1 AND show_online = 1 AND takes_bookings = 1', [$in('outlet_id')]);
        $day = $date($in('table_date'));
        $time = $in('table_time');
        $party = (int) $in('party_size');
        $name = mb_substr($in('guest_name'), 0, 120);
        // Keep signed-in table requests on the verified account so they appear in My booking.
        $email = $customer['email'] ?? mb_strtolower($in('email'));
        $phoneInput = mb_substr($in('phone'), 0, 40);
        $phone = BookingSite::mobile($phoneInput);
        $at = $outlet && $day && in_array($time, BookingSite::tableSlots($outlet), true) ? "$day $time:00" : null;
        $notes = mb_substr($in('notes'), 0, 255);
        $error = null;
        if ($in('website') !== '') {
            $error = 'Your request could not be sent.';
        } elseif ($site->rateLimited('table_request', 3, 900)) {
            $error = 'Too many requests. Please wait a few minutes, or call us.';
        } elseif (! $outlet) {
            $error = 'Choose the restaurant.';
        } elseif (! $at) {
            $error = 'Choose a date and one of the times '.$outlet['name'].' takes bookings.';
        } elseif (strtotime($at) < time() + 3600) {
            $error = 'Choose a time at least one hour from now. For today, you can also call us.';
        } elseif ($day > date('Y-m-d', strtotime('+60 days'))) {
            $error = 'Tables can be requested up to 60 days ahead.';
        } elseif ($party < 1 || $party > $info['max_party']) {
            $error = 'For more than '.$info['max_party'].' guests, please call us or ask about an event.';
        } elseif ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter your name and a valid email so we can confirm your table.';
        } elseif ($phone === null) {
            $error = 'Enter a mobile number such as 09171234567 or +639171234567. For a number abroad, start with + and the country code.';
        } elseif (! $request->filled('consent')) {
            $error = 'Please agree to how we use your information.';
        }
        if ($error) {
            $request->session()->put('table_form', ['outlet_id' => $in('outlet_id'), 'table_date' => (string) $day, 'table_time' => $time, 'party_size' => $party,
                'guest_name' => $name, 'email' => $email, 'phone' => $phoneInput, 'notes' => $notes]);
            $site->flash('danger', $error);

            return redirect($self().'#dine');
        }
        $id = (string) Str::uuid();
        $no = $numbers->nextNumber('TBL');
        Db::exec("INSERT INTO rest_table_bookings (booking_id, booking_no, outlet_id, guest_name, phone, email, party_size, reserved_at, status, source, notes)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Requested', 'Online', ?)", [$id, $no, $outlet['outlet_id'], $name, $phone, $email, $party, $at, $notes !== '' ? $notes : null]);
        $notifier->permission('table.manage', null, 'rest_table_bookings', $id, 'Online table request '.$no,
            "$name, $party guest(s), ".date('D M j, g:i A', strtotime($at)).' at '.$outlet['name'].'.');
        if (! app()->environment('local')) {
            BookingSite::mail($email, "We received your table request $no",
                '<p>Dear '.e($name).',</p><p>Thank you. We received your request for a table for '.$party.' at '.e($outlet['name']).' on '
                .date('l, F j \a\t g:i A', strtotime($at)).'. We will confirm it by email.</p><p>Reference: <strong>'.e($no).'</strong></p><p>ATIERA Hotel &amp; Restaurant</p>');
        }
        $request->session()->put('table_done', ['no' => $no, 'outlet' => $outlet['name'], 'at' => $at, 'party' => $party, 'email' => $email]);

        return redirect($self(['table_done' => 1]));
    }

    /** The landing page's small line icons (legacy $icon). */
    public static function icon(string $name): string
    {
        return match ($name) {
            'flame' => '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2c1 3.5-1.5 5-1.5 8a3 3 0 0 0 6 0c0-1-.4-2-1-2.8C19 9 20 12 20 14a8 8 0 0 1-16 0c0-4.5 4-7 8-12z"/></svg>',
            'clock' => '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
            'guests' => '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M21.5 20a6.5 6.5 0 0 0-4-6"/></svg>',
            'pin' => '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/></svg>',
            'phone' => '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h4l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v4a2 2 0 0 1-2 2A17 17 0 0 1 3 5a2 2 0 0 1 2-2z"/></svg>',
            'key' => '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M17 6l3 3M14 9l2 2"/></svg>',
            default => '',
        };
    }
}
