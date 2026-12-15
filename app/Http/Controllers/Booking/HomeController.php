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
use Symfony\Component\HttpFoundation\Response;

/**
 * The guest website's landing page (legacy public/booking/index.php): the stay planner and room types with the price
 * for the whole stay, a room request (the front desk confirms it in CORE1 → Reservations), a table request (CORE2 →
 * Tables), and "My booking" (a RES-… or TBL-… request by reference and email). Nothing is charged online. Spam
 * protection: a hidden honeypot field and attempt limits on every form.
 */
final class HomeController
{
    private const BASE = '/booking/index.php';

    public function __invoke(Request $request, BookingSite $site, HotelOperations $hotel, BudgetGuard $numbers, Notifier $notifier): Response|RedirectResponse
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

        $peso = static fn ($value): string => '₱'.number_format((float) $value, fmod((float) $value, 1.0) == 0.0 ? 0 : 2);
        $photos = static fn (array $list): array => array_map(static fn (array $p): array => ['url' => $p['url'], 'caption' => (string) ($p['caption'] ?? '')], array_values($list));
        $roomOut = static fn (array $r): array => [
            'type_id' => $r['type_id'], 'name' => $r['name'], 'description' => (string) ($r['description'] ?? ''),
            'amenities' => array_values(array_filter(array_map('trim', explode('·', (string) ($r['amenities'] ?? ''))))),
            'max_guests' => (int) $r['max_guests'], 'photos' => $photos($r['photos']), 'state' => $r['state'], 'free' => $r['free'],
            'base_text' => $peso($r['base_rate']),
            'quote' => $r['quote'] ? ['rate_text' => $peso($r['quote']['rate']), 'total_text' => $peso($r['quote']['total']), 'nights' => (int) $r['quote']['nights']] : null,
        ];
        $lookup = $view === 'status' ? $session->pull('booking_lookup') : null;
        if (is_array($lookup)) {
            $off = in_array($lookup['status'], ['Cancelled', 'No-show'], true);
            $lookup = $lookup['kind'] === 'room' ? [
                'kind' => 'room', 'ref' => $lookup['ref'], 'name' => $lookup['type_name'],
                'when' => Format::date($lookup['arrival'], 'D, M j').' to '.Format::date($lookup['departure'], 'D, M j, Y').' · '.$peso($lookup['stay_total']), 'off' => $off,
                'status_text' => match ($lookup['status']) {
                    'Request' => 'Waiting for confirmation', 'Confirmed' => 'Confirmed', 'Checked in' => 'In house', 'Checked out' => 'Completed', default => $lookup['status']
                },
                'note' => null,
            ] : [
                'kind' => 'table', 'ref' => $lookup['ref'], 'name' => $lookup['outlet_name'],
                'when' => date('D, M j, Y · g:i A', strtotime($lookup['reserved_at'])).' · '.(int) $lookup['party_size'].' guest(s)', 'off' => $off,
                'status_text' => match ($lookup['status']) {
                    'Requested' => 'Waiting for the restaurant', 'Booked' => 'Confirmed', 'Seated' => 'Completed', 'Cancelled' => 'Not available', default => $lookup['status']
                },
                'note' => $lookup['status'] === 'Cancelled' ? ($lookup['review_note'] ?: null) : null,
            ];
        }
        $bookable = array_values(array_filter($outlets, static fn ($o) => $o['takes_bookings'] && BookingSite::tableSlots($o)));
        $eventPhotos = BookingSite::photos('site', 'events') ?: [['url' => QrGuestService::photoUrl('asset:events-ballroom.jpg'), 'caption' => 'Function hall'],
            ['url' => QrGuestService::photoUrl('asset:events-wedding.jpg'), 'caption' => '']];
        $tagline = explode(',', $info['tagline'], 2);

        return BookingPage::render('home', [
            'view' => $view,
            'title' => ['done' => 'Request sent', 'table_done' => 'Table request sent', 'status' => 'My booking', 'request' => $chosen['name'] ?? 'Book', 'home' => 'Stay and dine'][$view],
            'customer' => $customer ? ['first_name' => $customer['first_name'], 'last_name' => $customer['last_name'], 'email' => $customer['email'], 'phone' => $customer['phone'] ?? ''] : null,
            'bookingDone' => $view === 'done' ? [
                'no' => $bookingDone['no'], 'room' => $bookingDone['room'], 'email' => $bookingDone['email'], 'total_text' => $peso($bookingDone['total']),
                'arrival_text' => Format::date($bookingDone['arrival'], 'D, M j'), 'departure_text' => Format::date($bookingDone['departure'], 'D, M j'),
            ] : null,
            'tableDone' => $view === 'table_done' ? [
                'no' => $tableDone['no'], 'outlet' => $tableDone['outlet'], 'party' => (int) $tableDone['party'], 'email' => $tableDone['email'],
                'at_text' => date('D, M j · g:i A', strtotime($tableDone['at'])),
            ] : null,
            'lookup' => $lookup,
            'today' => $today, 'tomorrow' => date('Y-m-d', strtotime('+1 day')), 'maxTableDate' => date('Y-m-d', strtotime('+60 days')),
            'arrival' => $arrival, 'departure' => $departure, 'guests' => $guests,
            'arrivalText' => Format::date($arrival, 'D, M j'), 'departureText' => Format::date($departure, 'D, M j'),
            'arrivalShort' => Format::date($arrival, 'M j'), 'departureShort' => Format::date($departure, 'M j'),
            'arrivalDay' => Format::date($arrival, 'D'), 'departureDay' => Format::date($departure, 'D'),
            'nights' => $hotel->nights($arrival, $departure),
            'searched' => $searched, 'validDates' => $validDates, 'editingDates' => $request->query('edit_dates') === '1',
            'rooms' => array_map($roomOut, $rooms),
            'chosen' => $chosen ? $roomOut($chosen) + ['total_text' => $chosen['quote'] ? $peso($chosen['quote']['total']) : null] : null,
            'hero' => $photos($hero),
            'eventPhotos' => $photos($eventPhotos),
            'region' => $info['address'] !== '' ? trim((string) array_slice(explode(',', $info['address']), -1)[0]) : '',
            'tagline' => [trim($tagline[0]), isset($tagline[1]) ? trim($tagline[1]) : null],
            'outlets' => array_map(static fn (array $o): array => [
                'outlet_id' => $o['outlet_id'], 'name' => $o['name'], 'description' => (string) ($o['description'] ?? ''), 'hours' => BookingSite::hours($o),
                'takes_bookings' => (bool) $o['takes_bookings'], 'photo' => $o['photos'][0]['url'] ?? QrGuestService::photoUrl('asset:hero-dining.jpg'),
            ], $outlets),
            'bookable' => array_map(static fn (array $o): array => ['outlet_id' => $o['outlet_id'], 'name' => $o['name'], 'slots' => BookingSite::tableSlots($o)], $bookable),
            'menu' => array_map(static fn (array $m): array => ['name' => $m['name'], 'category' => $m['category'], 'price_text' => $peso($m['price'])],
                Db::all("SELECT m.name, m.category, m.price FROM rest_menu_items m
                          LEFT JOIN hr_configurable_types ct ON ct.group_key = 'restaurant_category' AND ct.name = m.category
                         WHERE m.is_available = 1 ORDER BY COALESCE(ct.sort_order, 9999), m.category, m.name LIMIT 8")),
            'halls' => array_map(static fn (array $h): array => ['name' => $h['name'], 'capacity' => $h['capacity'] ? (int) $h['capacity'] : null],
                Db::all("SELECT name, capacity FROM facilities WHERE type = 'Hall' AND is_active = 1 ORDER BY capacity DESC")),
            'tableForm' => (array) $session->pull('table_form', []),
            'mobileHint' => BookingSite::MOBILE_HINT,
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
}
