<?php
/**
 * Public website of ATIERA Hotel & Restaurant (no staff login).
 *   Landing page: the stay planner ("I'm arriving on … and leaving on … with … guests"), the room types with
 *   photos and the price for the whole stay (VAT included), the restaurants with a table request, events and
 *   contact details. Content comes from CORE1 (room types, photos, CORE1 → Website), CORE2 (outlets, menu)
 *   and ADM (halls).
 *   Room request: the guest sends a request; the front desk confirms it in CORE1 → Reservations (Online requests)
 *   and asks for the deposit. Nothing is charged online.
 *   Table request: the restaurant confirms or declines it in CORE2 → Tables (Online requests).
 *   My booking: look up a room (RES-…) or table (TBL-…) request with the reference and email.
 * Spam protection: a hidden honeypot field and a per-session rate limit on every form.
 */
require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
require_once dirname(__DIR__, 2) . '/app/Core1/Hotel/booking.php';

$today = date('Y-m-d');
$arrival = hr_date_in('arrival') ?: date('Y-m-d', strtotime('+1 day'));
$departure = hr_date_in('departure') ?: date('Y-m-d', strtotime($arrival . ' +1 day'));
$guests = max(1, min(12, (int) hr_in('guests', '2')));
$info = site_info();
$customer = booking_customer();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'request') {
        $type = hr_one('SELECT * FROM hotel_room_types WHERE type_id = ? AND is_active = 1', [hr_in('type_id')]);
        $first = mb_substr(trim($customer['first_name'] ?? hr_in('first_name')), 0, 80);
        $last = mb_substr(trim($customer['last_name'] ?? hr_in('last_name')), 0, 80);
        // A signed-in guest's verified address owns the booking, even if the browser edits the form.
        $email = $customer['email'] ?? mb_strtolower(trim(hr_in('email')));
        $phone = booking_mobile_normalize(hr_in('phone'));
        $error = null;
        if (hr_in('website') !== '') {
            $error = 'Your request could not be sent.'; // honeypot filled in: a bot
        } elseif (booking_rate_limited('booking_request', 3, 900)) {
            $error = 'Too many requests. Please wait a few minutes, or call the hotel.';
        } elseif (!$type || $arrival < $today || $departure <= $arrival || hotel_nights($arrival, $departure) > 30) {
            $error = 'Choose a room and valid dates (up to 30 nights, starting today or later).';
        } elseif ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter your name and a valid email so we can confirm your booking.';
        } elseif ($phone === null) {
            $error = 'Enter a mobile number such as 09171234567 or +639171234567. For a number abroad, start with + and the country code.';
        } elseif ($guests > (int) $type['max_guests']) {
            $error = $type['name'] . ' sleeps up to ' . (int) $type['max_guests'] . ' guests.';
        } elseif (hotel_available($type['type_id'], $arrival, $departure) < 1) {
            $error = 'Sorry, ' . $type['name'] . ' was just booked for those dates. Please choose another room.';
        } elseif (empty($_POST['consent'])) {
            $error = 'Please agree to how we use your information.';
        }
        if ($error) {
            hr_flash('danger', $error);
            hr_redirect(hr_self(['arrival' => $arrival, 'departure' => $departure, 'guests' => $guests] + ($type ? ['type' => $type['type_id']] : [])));
        }
        $quote = hotel_quote($type['type_id'], $arrival, $departure, $guests);
        $id = hr_uuid();
        $no = erp_tx(static function () use ($id, $first, $last, $email, $phone, $type, $arrival, $departure, $guests, $quote) {
            $guestId = hotel_guest_upsert($first, $last, $email, $phone);
            $no = erp_next_no('RES');
            hr_exec(
                "INSERT INTO hotel_reservations (reservation_id, res_no, guest_id, type_id, arrival, departure, adults, rate, stay_total, source, status, special_requests)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Online', 'Request', ?)",
                [$id, $no, $guestId, $type['type_id'], $arrival, $departure, $guests, $quote['rate'], $quote['total'], mb_substr(hr_in('special_requests'), 0, 500) ?: null]
            );
            return $no;
        });
        hr_notify_permission(
            'reservation.manage',
            null,
            'hotel_reservations',
            $id,
            'Online booking request ' . $no,
            "$first $last asks for " . $type['name'] . ' from ' . hr_date($arrival, 'M j') . ' to ' . hr_date($departure, 'M j') . ' (' . hr_money($quote['total']) . ').'
        );
        if (!hr_is_local()) {
            hr_send_mail(
                $email,
                "We received your booking request $no",
                '<p>Dear ' . hr_e($first) . ',</p><p>Thank you. We received your request for a ' . hr_e($type['name']) . ' from ' . hr_date($arrival) . ' to ' . hr_date($departure)
                . ' (' . hr_money($quote['total']) . ', VAT included). Our front desk will confirm it and send the deposit details.</p><p>Reference: <strong>' . hr_e($no) . '</strong></p><p>ATIERA Hotel &amp; Restaurant</p>'
            );
        }
        $_SESSION['booking_done'] = ['no' => $no, 'room' => $type['name'], 'arrival' => $arrival, 'departure' => $departure, 'total' => $quote['total'], 'email' => $email];
        hr_redirect(hr_self(['done' => 1]));
    }
    if ($action === 'table') {
        $outlet = hr_one('SELECT * FROM rest_outlets WHERE outlet_id = ? AND is_active = 1 AND show_online = 1 AND takes_bookings = 1', [hr_in('outlet_id')]);
        $date = hr_date_in('table_date');
        $time = hr_in('table_time');
        $party = (int) hr_in('party_size');
        $name = mb_substr(trim(hr_in('guest_name')), 0, 120);
        // Keep signed-in table requests on the verified account so they appear in My booking.
        $email = $customer['email'] ?? mb_strtolower(trim(hr_in('email')));
        $phoneInput = mb_substr(trim(hr_in('phone')), 0, 40);
        $phone = booking_mobile_normalize($phoneInput);
        $at = $outlet && $date && in_array($time, site_table_slots($outlet), true) ? "$date $time:00" : null;
        $error = null;
        if (hr_in('website') !== '') {
            $error = 'Your request could not be sent.';
        } elseif (booking_rate_limited('table_request', 3, 900)) {
            $error = 'Too many requests. Please wait a few minutes, or call us.';
        } elseif (!$outlet) {
            $error = 'Choose the restaurant.';
        } elseif (!$at) {
            $error = 'Choose a date and one of the times ' . $outlet['name'] . ' takes bookings.';
        } elseif (strtotime($at) < time() + 3600) {
            $error = 'Choose a time at least one hour from now. For today, you can also call us.';
        } elseif ($date > date('Y-m-d', strtotime('+60 days'))) {
            $error = 'Tables can be requested up to 60 days ahead.';
        } elseif ($party < 1 || $party > $info['max_party']) {
            $error = 'For more than ' . $info['max_party'] . ' guests, please call us or ask about an event.';
        } elseif ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter your name and a valid email so we can confirm your table.';
        } elseif ($phone === null) {
            $error = 'Enter a mobile number such as 09171234567 or +639171234567. For a number abroad, start with + and the country code.';
        } elseif (empty($_POST['consent'])) {
            $error = 'Please agree to how we use your information.';
        }
        if ($error) {
            $_SESSION['table_form'] = ['outlet_id' => hr_in('outlet_id'), 'table_date' => (string) $date, 'table_time' => $time, 'party_size' => $party,
                'guest_name' => $name, 'email' => $email, 'phone' => $phoneInput, 'notes' => mb_substr(hr_in('notes'), 0, 255)];
            hr_flash('danger', $error);
            hr_redirect(hr_self() . '#dine');
        }
        $id = hr_uuid();
        $no = erp_next_no('TBL');
        hr_exec(
            "INSERT INTO rest_table_bookings (booking_id, booking_no, outlet_id, guest_name, phone, email, party_size, reserved_at, status, source, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Requested', 'Online', ?)",
            [$id, $no, $outlet['outlet_id'], $name, $phone, $email, $party, $at, mb_substr(hr_in('notes'), 0, 255) ?: null]
        );
        hr_notify_permission(
            'table.manage',
            null,
            'rest_table_bookings',
            $id,
            'Online table request ' . $no,
            "$name, $party guest(s), " . date('D M j, g:i A', strtotime($at)) . ' at ' . $outlet['name'] . '.'
        );
        if (!hr_is_local()) {
            hr_send_mail(
                $email,
                "We received your table request $no",
                '<p>Dear ' . hr_e($name) . ',</p><p>Thank you. We received your request for a table for ' . $party . ' at ' . hr_e($outlet['name']) . ' on '
                . date('l, F j \a\t g:i A', strtotime($at)) . '. We will confirm it by email.</p><p>Reference: <strong>' . hr_e($no) . '</strong></p><p>ATIERA Hotel &amp; Restaurant</p>'
            );
        }
        $_SESSION['table_done'] = ['no' => $no, 'outlet' => $outlet['name'], 'at' => $at, 'party' => $party, 'email' => $email];
        hr_redirect(hr_self(['table_done' => 1]));
    }
    if ($action === 'lookup') {
        if (booking_rate_limited('booking_lookup', 10, 600)) {
            hr_flash('danger', 'Too many attempts. Please wait a few minutes.');
            hr_redirect(hr_self(['status' => 1]));
        }
        $ref = strtoupper(trim(hr_in('res_no')));
        $email = mb_strtolower(trim(hr_in('email')));
        if (str_starts_with($ref, 'TBL-')) {
            $found = hr_one("SELECT b.booking_no AS ref, 'table' AS kind, b.status, b.reserved_at, b.party_size, b.review_note, o.name AS outlet_name
                               FROM rest_table_bookings b JOIN rest_outlets o ON o.outlet_id = b.outlet_id WHERE b.booking_no = ? AND b.email = ?", [$ref, $email]);
        } else {
            $found = hr_one("SELECT r.res_no AS ref, 'room' AS kind, r.status, r.arrival, r.departure, r.stay_total, t.name AS type_name FROM hotel_reservations r
                               JOIN hotel_guests g ON g.guest_id = r.guest_id JOIN hotel_room_types t ON t.type_id = r.type_id WHERE r.res_no = ? AND g.email = ?", [$ref, $email]);
        }
        $_SESSION['booking_lookup'] = $found ?: false;
        hr_redirect(hr_self(['status' => 1]));
    }
    hr_redirect(hr_self());
}

/* ---------- Data for the page ---------- */
$peso = static fn ($value): string => '₱' . number_format((float) $value, fmod((float) $value, 1.0) == 0.0 ? 0 : 2);
$time12 = static fn (string $t): string => date('g:i A', strtotime("2000-01-01 $t"));
$searched = hr_get('arrival') !== '' || hr_get('departure') !== '';
$validDates = $arrival >= $today && $departure > $arrival && hotel_nights($arrival, $departure) <= 30;
$editingDates = hr_get('edit_dates') === '1';
$rooms = [];
foreach (hr_all('SELECT * FROM hotel_room_types WHERE is_active = 1 ORDER BY sort_order, base_rate') as $type) {
    $room = $type + ['photos' => site_room_photos($type), 'state' => 'browse', 'free' => null, 'quote' => null];
    if ($searched && $validDates) {
        $room['free'] = hotel_available($type['type_id'], $arrival, $departure);
        if ($guests > (int) $type['max_guests']) {
            $room['state'] = 'too_small';
        } elseif ($room['free'] < 1) {
            $room['state'] = 'full';
        } else {
            $room['state'] = 'open';
            $room['quote'] = hotel_quote($type['type_id'], $arrival, $departure, $guests);
        }
    }
    $rooms[] = $room;
}
if ($searched && $validDates) {
    usort($rooms, static fn ($a, $b) => ($a['state'] !== 'open') <=> ($b['state'] !== 'open'));
}
$chosen = hr_get('type') !== '' ? (array_values(array_filter($rooms, static fn ($r) => $r['type_id'] === hr_get('type')))[0] ?? null) : null;
if ($chosen && $validDates && !$chosen['quote']) {
    $free = hotel_available($chosen['type_id'], $arrival, $departure);
    $chosen['quote'] = $free > 0 && $guests <= (int) $chosen['max_guests'] ? hotel_quote($chosen['type_id'], $arrival, $departure, $guests) : null;
}
$hero = array_slice(site_photos('site', 'hero'), 0, 3);
$heroFallback = ['hero-room.jpg', 'hero-dining.jpg', 'events-ballroom.jpg'];
for ($i = count($hero); $i < 3; $i++) {
    $hero[] = ['url' => site_photo_url('asset:' . $heroFallback[$i]), 'caption' => ''];
}
$eventPhotos = site_photos('site', 'events') ?: [['url' => site_photo_url('asset:events-ballroom.jpg'), 'caption' => 'Function hall'], ['url' => site_photo_url('asset:events-wedding.jpg'), 'caption' => '']];
$outlets = site_outlets();
$bookable = array_values(array_filter($outlets, static fn ($o) => $o['takes_bookings'] && site_table_slots($o)));
$menu = hr_all("SELECT m.name, m.category, m.price, m.description FROM rest_menu_items m
                 LEFT JOIN hr_configurable_types ct ON ct.group_key = 'restaurant_category' AND ct.name = m.category
                WHERE m.is_available = 1 ORDER BY COALESCE(ct.sort_order, 9999), m.category, m.name LIMIT 8");
$halls = hr_all("SELECT name, capacity FROM facilities WHERE type = 'Hall' AND is_active = 1 ORDER BY capacity DESC");
$tableForm = $_SESSION['table_form'] ?? [];
unset($_SESSION['table_form']);
$tagline = explode(',', $info['tagline'], 2);
$icon = static fn (string $name): string => match ($name) {
    'flame' => '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2c1 3.5-1.5 5-1.5 8a3 3 0 0 0 6 0c0-1-.4-2-1-2.8C19 9 20 12 20 14a8 8 0 0 1-16 0c0-4.5 4-7 8-12z"/></svg>',
    'clock' => '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
    'guests' => '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M21.5 20a6.5 6.5 0 0 0-4-6"/></svg>',
    'pin' => '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/></svg>',
    'phone' => '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h4l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v4a2 2 0 0 1-2 2A17 17 0 0 1 3 5a2 2 0 0 1 2-2z"/></svg>',
    'key' => '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M17 6l3 3M14 9l2 2"/></svg>',
    default => '',
};
$view = match (true) {
    hr_get('done') !== '' && !empty($_SESSION['booking_done']) => 'done',
    hr_get('table_done') !== '' && !empty($_SESSION['table_done']) => 'table_done',
    hr_get('status') !== '' => 'status',
    $chosen !== null => 'request',
    default => 'home',
};
$titles = ['done' => 'Request sent', 'table_done' => 'Table request sent', 'status' => 'My booking', 'request' => $chosen['name'] ?? 'Book', 'home' => 'Stay and dine'];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php booking_head($titles[$view]); ?></head>
<body class="site">
<?php booking_open(); ?>

<?php if ($view === 'done'): $d = $_SESSION['booking_done']; ?>
  <section class="site-wrap site-panel site-done">
    <span class="site-done-mark"><?= $icon('flame') ?></span>
    <p class="site-eyebrow">Request sent</p>
    <h1>Thank you. Your room is on hold for review.</h1>
    <div class="site-ticket"><span>Reference</span><strong><?= hr_e($d['no']) ?></strong><small><?= hr_e($d['room']) ?> · <?= hr_date($d['arrival'], 'D, M j') ?> to <?= hr_date($d['departure'], 'D, M j') ?> · <?= $peso($d['total']) ?></small></div>
    <ol class="site-steps">
      <li><strong>We check your dates.</strong> The front desk confirms your room, usually within the day.</li>
      <li><strong>You get an email</strong> at <?= hr_e($d['email']) ?> with the deposit details (<?= $info['deposit_nights'] ?> night(s)). Nothing was charged today.</li>
      <li><strong>We welcome you</strong> from <?= hr_e($time12($info['checkin'])) ?> on your arrival day.</li>
    </ol>
    <p class="site-actions"><a class="ui-button ui-button-secondary site-btn" href="<?= hr_e($customer ? app_url('/booking/account.php') : hr_self(['status' => 1])) ?>">Check my booking</a><a class="ui-button ui-button-primary site-btn" href="<?= hr_e(hr_self()) ?>#dine">Reserve a table too</a><?php if (!$customer): ?><a class="ui-button ui-button-secondary site-btn" href="<?= hr_e(app_url('/booking/account.php?tab=register')) ?>">Create account to track bookings</a><?php endif; ?></p>
  </section>

<?php elseif ($view === 'table_done'): $d = $_SESSION['table_done']; ?>
  <section class="site-wrap site-panel site-done">
    <span class="site-done-mark"><?= $icon('flame') ?></span>
    <p class="site-eyebrow">Table request sent</p>
    <h1>We'll save you a seat.</h1>
    <div class="site-ticket"><span>Reference</span><strong><?= hr_e($d['no']) ?></strong><small><?= hr_e($d['outlet']) ?> · <?= date('D, M j · g:i A', strtotime($d['at'])) ?> · <?= (int) $d['party'] ?> guest(s)</small></div>
    <ol class="site-steps">
      <li><strong>The restaurant checks the time</strong> and confirms your table by email at <?= hr_e($d['email']) ?>.</li>
      <li><strong>Plans changed?</strong> Call us at <?= hr_e($info['phone']) ?> and give your reference.</li>
    </ol>
    <p class="site-actions"><a class="ui-button ui-button-secondary site-btn" href="<?= hr_e($customer ? app_url('/booking/account.php') : hr_self(['status' => 1])) ?>">Check my booking</a><a class="ui-button ui-button-primary site-btn" href="<?= hr_e(hr_self()) ?>#stay">See our rooms</a><?php if (!$customer): ?><a class="ui-button ui-button-secondary site-btn" href="<?= hr_e(app_url('/booking/account.php?tab=register')) ?>">Create account to track bookings</a><?php endif; ?></p>
  </section>

<?php elseif ($view === 'status'): $lookup = $_SESSION['booking_lookup'] ?? null;
    unset($_SESSION['booking_lookup']); ?>
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">My booking</p>
    <h1>Check a room or table request</h1>
    <?php if ($lookup && $lookup['kind'] === 'room'): ?>
      <div class="site-result"><strong><?= hr_e($lookup['ref']) ?></strong> · <?= hr_e($lookup['type_name']) ?><br><?= hr_date($lookup['arrival'], 'D, M j') ?> to <?= hr_date($lookup['departure'], 'D, M j, Y') ?> · <?= $peso($lookup['stay_total']) ?>
        <span class="site-chip <?= in_array($lookup['status'], ['Cancelled', 'No-show'], true) ? 'site-chip-off' : 'site-chip-ok' ?>"><?= hr_e(match ($lookup['status']) {
            'Request' => 'Waiting for confirmation', 'Confirmed' => 'Confirmed', 'Checked in' => 'In house', 'Checked out' => 'Completed', default => $lookup['status']
        }) ?></span></div>
    <?php elseif ($lookup && $lookup['kind'] === 'table'): ?>
      <div class="site-result"><strong><?= hr_e($lookup['ref']) ?></strong> · <?= hr_e($lookup['outlet_name']) ?><br><?= date('D, M j, Y · g:i A', strtotime($lookup['reserved_at'])) ?> · <?= (int) $lookup['party_size'] ?> guest(s)
        <span class="site-chip <?= in_array($lookup['status'], ['Cancelled', 'No-show'], true) ? 'site-chip-off' : 'site-chip-ok' ?>"><?= hr_e(match ($lookup['status']) {
            'Requested' => 'Waiting for the restaurant', 'Booked' => 'Confirmed', 'Seated' => 'Completed', 'Cancelled' => 'Not available', default => $lookup['status']
        }) ?></span>
        <?php if ($lookup['status'] === 'Cancelled' && $lookup['review_note']): ?><br><small><?= hr_e($lookup['review_note']) ?></small><?php endif; ?></div>
    <?php elseif ($lookup === false): ?><div class="hr-alert hr-alert-warning">We could not find a booking with that reference and email.</div><?php endif; ?>
    <form method="post" class="site-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="lookup">
      <label class="site-field"><span>Reference number</span><input name="res_no" required maxlength="20" placeholder="RES-2026-0001 or TBL-2026-0001" autocomplete="off"></label>
      <label class="site-field"><span>Email used for the booking</span><input type="email" name="email" required maxlength="128" autocomplete="email"></label>
      <button class="ui-button ui-button-primary site-btn" type="submit">Check</button></form>
  </section>

<?php elseif ($view === 'request'): ?>
  <section class="site-wrap site-request">
    <p><a class="site-back" href="<?= hr_e(hr_self(['arrival' => $arrival, 'departure' => $departure, 'guests' => $guests])) ?>#stay">← All rooms</a></p>
    <div class="site-request-grid">
      <div>
        <div class="site-gallery" data-gallery>
          <img class="site-gallery-main" src="<?= hr_e($chosen['photos'][0]['url']) ?>" alt="<?= hr_e($chosen['photos'][0]['caption'] ?: $chosen['name']) ?>" data-gallery-main>
          <?php if (count($chosen['photos']) > 1): ?><div class="site-gallery-thumbs">
            <?php foreach ($chosen['photos'] as $i => $p): ?><button type="button" class="<?= $i === 0 ? 'is-active' : '' ?>" data-src="<?= hr_e($p['url']) ?>" data-alt="<?= hr_e($p['caption'] ?: $chosen['name']) ?>" aria-label="Photo <?= $i + 1 ?>"><img src="<?= hr_e($p['url']) ?>" alt="" loading="lazy"></button><?php endforeach; ?>
          </div><?php endif; ?>
        </div>
        <h1 class="site-request-title"><?= hr_e($chosen['name']) ?></h1>
        <p class="site-lead"><?= hr_e($chosen['description'] ?? '') ?></p>
        <ul class="site-tags"><?php foreach (array_filter(array_map('trim', explode('·', (string) ($chosen['amenities'] ?? '')))) as $a): ?><li><?= hr_e($a) ?></li><?php endforeach; ?><li><?= $icon('guests') ?> Up to <?= (int) $chosen['max_guests'] ?> guests</li></ul>
      </div>
      <aside class="site-panel site-request-form">
        <?php if ($editingDates || !$validDates || !$chosen['quote']): ?>
          <h2>Choose your dates</h2>
          <p class="site-muted"><?= $editingDates ? 'Update your arrival, departure or guest count, then check availability.' : (!$validDates ? 'Choose an arrival from today and a departure after it (up to 30 nights).' : ($guests > (int) $chosen['max_guests'] ? 'This room sleeps up to ' . (int) $chosen['max_guests'] . ' guests.' : 'This room is fully booked for those dates.')) ?></p>
          <form method="get" class="site-form"><input type="hidden" name="type" value="<?= hr_e($chosen['type_id']) ?>">
            <div class="site-row"><label class="site-field"><span>Arrival</span><input type="date" name="arrival" min="<?= $today ?>" value="<?= hr_e($arrival) ?>" required data-arrival></label>
              <label class="site-field"><span>Departure</span><input type="date" name="departure" value="<?= hr_e($departure) ?>" required data-departure></label></div>
            <label class="site-field"><span>Guests</span><input type="number" name="guests" min="1" max="12" value="<?= $guests ?>"></label>
            <button class="ui-button ui-button-primary site-btn" type="submit">Check these dates</button></form>
        <?php else: $q = $chosen['quote']; ?>
          <div class="site-summary">
            <div><span>Arrive</span><strong><?= hr_date($arrival, 'M j') ?></strong><small><?= hr_date($arrival, 'D') ?> · from <?= hr_e($time12($info['checkin'])) ?></small></div>
            <div><span>Leave</span><strong><?= hr_date($departure, 'M j') ?></strong><small><?= hr_date($departure, 'D') ?> · by <?= hr_e($time12($info['checkout'])) ?></small></div>
            <div><span>Total</span><strong><?= $peso($q['total']) ?></strong><small><?= (int) $q['nights'] ?> night(s) · <?= $guests ?> guest(s)</small></div>
          </div>
          <p class="site-muted site-small">VAT included. Nothing is charged now: we confirm by email and ask for a deposit of <?= $info['deposit_nights'] ?> night(s). <a href="<?= hr_e(hr_self(['arrival' => $arrival, 'departure' => $departure, 'guests' => $guests, 'type' => $chosen['type_id'], 'edit_dates' => 1])) ?>">Change dates</a></p>
          <form method="post" class="site-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="request"><input type="hidden" name="type_id" value="<?= hr_e($chosen['type_id']) ?>">
            <input type="hidden" name="arrival" value="<?= hr_e($arrival) ?>"><input type="hidden" name="departure" value="<?= hr_e($departure) ?>"><input type="hidden" name="guests" value="<?= $guests ?>">
            <div class="site-row">
              <label class="site-field"><span>First name *</span><input name="first_name" required maxlength="80" autocomplete="given-name" value="<?= hr_e($customer['first_name'] ?? '') ?>" <?= $customer ? 'readonly' : '' ?>></label>
              <label class="site-field"><span>Last name *</span><input name="last_name" required maxlength="80" autocomplete="family-name" value="<?= hr_e($customer['last_name'] ?? '') ?>" <?= $customer ? 'readonly' : '' ?>></label>
            </div>
            <label class="site-field"><span>Email *</span><input type="email" name="email" required maxlength="128" autocomplete="email" value="<?= hr_e($customer['email'] ?? '') ?>" <?= $customer ? 'readonly' : '' ?>></label>
            <label class="site-field"><span>Mobile number *</span><input name="phone" required <?= booking_mobile_attrs() ?> value="<?= hr_e($customer['phone'] ?? '') ?>"><small class="site-muted"><?= hr_e(BOOKING_MOBILE_HINT) ?></small></label>
            <label class="site-field"><span>Special requests</span><textarea name="special_requests" rows="2" maxlength="500" placeholder="Arrival time, airport pickup, extra bed…"></textarea></label>
            <label class="site-honey" aria-hidden="true"><span>Website</span><input name="website" tabindex="-1" autocomplete="off"></label>
            <label class="site-check"><input type="checkbox" name="consent" value="1" required> <span>I agree that ATIERA uses my details to handle this booking (Data Privacy Act of 2012).</span></label>
            <button class="ui-button ui-button-primary site-btn site-btn-wide" type="submit">Send booking request</button>
            <?php if (!$customer): ?><p class="site-muted site-small">Want to see all your bookings in one place? <a href="<?= hr_e(app_url('/booking/account.php?tab=register')) ?>">Create an optional guest account</a>.</p><?php endif; ?>
          </form>
        <?php endif; ?>
      </aside>
    </div>
  </section>

<?php else: ?>
  <!-- Hero: the stay planner and a collage -->
  <section class="site-hero">
    <div class="site-wrap site-hero-grid">
      <div class="site-hero-copy">
        <p class="site-eyebrow"><?= $icon('flame') ?> Hotel &amp; Restaurant<?= $info['address'] !== '' ? ' · ' . hr_e(trim((string) array_slice(explode(',', $info['address']), -1)[0])) : '' ?></p>
        <h1><?= hr_e(trim($tagline[0])) ?><?php if (isset($tagline[1])): ?>,<br><em><?= hr_e(trim($tagline[1])) ?></em><?php endif; ?></h1>
        <?php if ($info['intro'] !== ''): ?><p class="site-lead"><?= hr_e($info['intro']) ?></p><?php endif; ?>
        <form method="get" action="#stay" class="site-plan" id="plan">
          <p class="site-plan-label"><span>Plan your stay</span><span>Prices include VAT</span></p>
          <p class="site-plan-sentence">
            I'm arriving on <label><span class="sr-only">Arrival date</span><input type="date" name="arrival" min="<?= $today ?>" value="<?= hr_e($arrival) ?>" required data-arrival></label>
            and leaving on <label><span class="sr-only">Departure date</span><input type="date" name="departure" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= hr_e($departure) ?>" required data-departure></label>,
            with <label><span class="sr-only">Guests</span><select name="guests"><?php for ($g = 1; $g <= 6; $g++): ?><option value="<?= $g ?>" <?= $g === $guests ? 'selected' : '' ?>><?= $g ?></option><?php endfor; ?></select></label> <?= $guests === 1 ? 'guest' : 'guests' ?>.
          </p>
          <button class="ui-button ui-button-primary site-btn" type="submit">See rooms and prices <span aria-hidden="true">→</span></button>
          <p class="site-plan-foot">Nothing is charged online · We confirm by email · <a href="#dine">Booking a table instead?</a></p>
        </form>
      </div>
      <div class="site-hero-art" aria-hidden="true">
        <figure class="site-arch"><img src="<?= hr_e($hero[0]['url']) ?>" alt="" fetchpriority="high"></figure>
        <figure><img src="<?= hr_e($hero[1]['url']) ?>" alt=""></figure>
        <figure><img src="<?= hr_e($hero[2]['url']) ?>" alt="" loading="lazy"></figure>
        <p class="site-hero-badge"><?= $icon('key') ?> Check-in <?= hr_e($time12($info['checkin'])) ?> · Check-out <?= hr_e($time12($info['checkout'])) ?></p>
      </div>
    </div>
    <?php if ($info['highlights']): ?><ul class="site-wrap site-marks"><?php foreach ($info['highlights'] as $h): ?><li><?= $icon('flame') ?><?= hr_e($h) ?></li><?php endforeach; ?></ul><?php endif; ?>
  </section>

  <!-- Rooms -->
  <section class="site-section" id="stay">
    <div class="site-wrap">
      <div class="site-sec-head">
        <div><p class="site-eyebrow">Stay</p><h2>Rooms</h2></div>
        <?php if ($searched && $validDates): ?>
          <p class="site-search-note"><?= hr_date($arrival, 'D, M j') ?> → <?= hr_date($departure, 'D, M j') ?> · <?= hotel_nights($arrival, $departure) ?> night(s) · <?= $guests ?> guest(s) <a href="#plan">Change</a></p>
        <?php elseif ($searched): ?>
          <p class="site-search-note site-warn">Choose an arrival from today and a departure after it (up to 30 nights). <a href="#plan">Change dates</a></p>
        <?php else: ?>
          <p class="site-search-note">Prices are per night, VAT included. <a href="#plan">Add your dates</a> to see what's free.</p>
        <?php endif; ?>
      </div>
      <div class="site-rooms">
      <?php foreach ($rooms as $r): $q = $r['quote']; ?>
        <article class="site-room <?= in_array($r['state'], ['full', 'too_small'], true) ? 'is-unavailable' : '' ?>">
          <div class="site-room-media" data-gallery>
            <img src="<?= hr_e($r['photos'][0]['url']) ?>" alt="<?= hr_e($r['photos'][0]['caption'] ?: $r['name']) ?>" loading="lazy" data-gallery-main>
            <?php if (count($r['photos']) > 1): ?><div class="site-room-thumbs">
              <?php foreach (array_slice($r['photos'], 0, 4) as $i => $p): ?><button type="button" class="<?= $i === 0 ? 'is-active' : '' ?>" data-src="<?= hr_e($p['url']) ?>" data-alt="<?= hr_e($p['caption'] ?: $r['name']) ?>" aria-label="<?= hr_e($r['name']) ?>, photo <?= $i + 1 ?>"><img src="<?= hr_e($p['url']) ?>" alt="" loading="lazy"></button><?php endforeach; ?>
            </div><?php endif; ?>
          </div>
          <div class="site-room-body">
            <div>
              <h3><?= hr_e($r['name']) ?></h3>
              <p><?= hr_e($r['description'] ?? '') ?></p>
              <ul class="site-tags"><?php foreach (array_slice(array_filter(array_map('trim', explode('·', (string) ($r['amenities'] ?? '')))), 0, 4) as $a): ?><li><?= hr_e($a) ?></li><?php endforeach; ?><li><?= $icon('guests') ?> <?= (int) $r['max_guests'] ?></li></ul>
            </div>
            <div class="site-stamp"><small><?= $q ? 'about' : 'from' ?></small><strong><?= $peso($q ? $q['rate'] : $r['base_rate']) ?></strong><small>a night</small></div>
            <div class="site-room-foot">
              <?php if ($r['state'] === 'open'): ?>
                <p><span class="site-chip <?= $r['free'] <= 2 ? 'site-chip-warn' : 'site-chip-ok' ?>"><?= $r['free'] <= 2 ? 'Only ' . (int) $r['free'] . ' left' : 'Available' ?></span> <strong><?= $peso($q['total']) ?></strong> for <?= (int) $q['nights'] ?> night(s)</p>
                <a class="ui-button ui-button-primary site-btn" href="<?= hr_e(hr_self(['arrival' => $arrival, 'departure' => $departure, 'guests' => $guests, 'type' => $r['type_id']])) ?>">Request this room</a>
              <?php elseif ($r['state'] === 'full'): ?>
                <p><span class="site-chip site-chip-off">Fully booked on these dates</span></p><a class="ui-button ui-button-secondary site-btn" href="#plan">Try other dates</a>
              <?php elseif ($r['state'] === 'too_small'): ?>
                <p><span class="site-chip site-chip-off">Sleeps up to <?= (int) $r['max_guests'] ?></span></p>
              <?php else: ?>
                <p class="site-muted">Add your dates to see the total for your stay.</p>
                <a class="ui-button ui-button-secondary site-btn" href="<?= hr_e(hr_self(['type' => $r['type_id'], 'arrival' => $arrival, 'departure' => $departure, 'guests' => $guests])) ?>">Check dates</a>
              <?php endif; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
      <?php if (!$rooms): ?><p class="site-empty">Rooms will be listed here soon. Please call us to book.</p><?php endif; ?>
      </div>
    </div>
  </section>

  <!-- Restaurants and table request -->
  <section class="site-section site-band" id="dine">
    <div class="site-wrap">
      <div class="site-sec-head"><div><p class="site-eyebrow">Dine</p><h2>Restaurants</h2></div><p class="site-search-note">Hotel guests can charge meals to their room.</p></div>
      <div class="site-dine-grid">
        <div class="site-outlets">
          <?php foreach ($outlets as $o): $photo = $o['photos'][0]['url'] ?? site_photo_url('asset:hero-dining.jpg'); ?>
            <article class="site-outlet">
              <figure class="site-arch"><img src="<?= hr_e($photo) ?>" alt="<?= hr_e($o['name']) ?>" loading="lazy"></figure>
              <div>
                <h3><?= hr_e($o['name']) ?></h3>
                <?php if (site_hours($o) !== ''): ?><p class="site-meta"><?= $icon('clock') ?> <?= hr_e(site_hours($o)) ?></p><?php endif; ?>
                <p><?= hr_e($o['description'] ?? '') ?></p>
                <span class="site-chip <?= $o['takes_bookings'] ? 'site-chip-ok' : '' ?>"><?= $o['takes_bookings'] ? 'Table requests online' : 'For hotel guests' ?></span>
              </div>
            </article>
          <?php endforeach; ?>
          <?php if ($menu): ?>
            <div class="site-menu">
              <h3>From the kitchen</h3>
              <ul><?php foreach ($menu as $m): ?><li><span><?= hr_e($m['name']) ?><small><?= hr_e($m['category']) ?></small></span><i aria-hidden="true"></i><strong><?= $peso($m['price']) ?></strong></li><?php endforeach; ?></ul>
            </div>
          <?php endif; ?>
        </div>
        <aside class="site-panel site-reserve">
          <h3>Reserve a table</h3>
          <?php if (!$bookable): ?>
            <p class="site-muted">Online table requests are closed right now. Please call us at <?= hr_e($info['phone']) ?>.</p>
          <?php else: $selected = $tableForm['outlet_id'] ?? $bookable[0]['outlet_id'];
              $selectedOutlet = array_values(array_filter($bookable, static fn ($o) => $o['outlet_id'] === $selected))[0] ?? $bookable[0]; ?>
            <form method="post" class="site-form" data-table-form><?= hr_csrf_field() ?><input type="hidden" name="action" value="table">
              <label class="site-field"><span>Restaurant</span><select name="outlet_id" required data-outlet>
                <?php foreach ($bookable as $o): ?><option value="<?= hr_e($o['outlet_id']) ?>" data-slots="<?= hr_e(json_encode(site_table_slots($o))) ?>" <?= $o['outlet_id'] === $selectedOutlet['outlet_id'] ? 'selected' : '' ?>><?= hr_e($o['name']) ?></option><?php endforeach; ?>
              </select></label>
              <div class="site-row">
                <label class="site-field"><span>Date</span><input type="date" name="table_date" required min="<?= $today ?>" max="<?= date('Y-m-d', strtotime('+60 days')) ?>" value="<?= hr_e($tableForm['table_date'] ?? date('Y-m-d', strtotime('+1 day'))) ?>" data-table-date></label>
                <label class="site-field"><span>Time</span><select name="table_time" required data-table-time>
                  <?php foreach (site_table_slots($selectedOutlet) as $slot): ?><option value="<?= $slot ?>" <?= $slot === ($tableForm['table_time'] ?? '19:00') ? 'selected' : '' ?>><?= date('g:i A', strtotime("2000-01-01 $slot")) ?></option><?php endforeach; ?>
                </select></label>
              </div>
              <label class="site-field"><span>Guests</span><select name="party_size"><?php for ($p = 1; $p <= $info['max_party']; $p++): ?><option value="<?= $p ?>" <?= $p === (int) ($tableForm['party_size'] ?? 2) ? 'selected' : '' ?>><?= $p ?></option><?php endfor; ?></select></label>
              <label class="site-field"><span>Name *</span><input name="guest_name" required maxlength="120" autocomplete="name" value="<?= hr_e($tableForm['guest_name'] ?? ($customer ? $customer['first_name'] . ' ' . $customer['last_name'] : '')) ?>"></label>
              <div class="site-row">
                <label class="site-field"><span>Email *</span><input type="email" name="email" required maxlength="128" autocomplete="email" value="<?= hr_e($customer['email'] ?? ($tableForm['email'] ?? '')) ?>" <?= $customer ? 'readonly' : '' ?>></label>
                <label class="site-field"><span>Mobile *</span><input name="phone" required <?= booking_mobile_attrs() ?> value="<?= hr_e($tableForm['phone'] ?? ($customer['phone'] ?? '')) ?>"><small class="site-muted"><?= hr_e(BOOKING_MOBILE_HINT) ?></small></label>
              </div>
              <label class="site-field"><span>Occasion or requests</span><input name="notes" maxlength="255" placeholder="Birthday, high chair, window seat…" value="<?= hr_e($tableForm['notes'] ?? '') ?>"></label>
              <label class="site-honey" aria-hidden="true"><span>Website</span><input name="website" tabindex="-1" autocomplete="off"></label>
              <label class="site-check"><input type="checkbox" name="consent" value="1" required> <span>I agree that ATIERA uses my details to handle this request.</span></label>
              <button class="ui-button ui-button-primary site-btn site-btn-wide" type="submit">Request a table</button>
              <?php if (!$customer): ?><p class="site-muted site-small">You can <a href="<?= hr_e(app_url('/booking/account.php?tab=register')) ?>">create an optional guest account</a> to see all your bookings in one place.</p><?php endif; ?>
              <p class="site-muted site-small">The restaurant confirms by email. Groups over <?= $info['max_party'] ?>: see events below.</p>
            </form>
          <?php endif; ?>
        </aside>
      </div>
    </div>
  </section>

  <!-- Events -->
  <section class="site-section" id="events">
    <div class="site-wrap site-events">
      <div class="site-events-art" aria-hidden="true">
        <figure class="site-arch"><img src="<?= hr_e($eventPhotos[0]['url']) ?>" alt="" loading="lazy"></figure>
        <?php if (isset($eventPhotos[1])): ?><figure class="site-events-round"><img src="<?= hr_e($eventPhotos[1]['url']) ?>" alt="" loading="lazy"></figure><?php endif; ?>
      </div>
      <div>
        <p class="site-eyebrow">Events</p>
        <h2>Celebrate <em>here</em></h2>
        <p class="site-lead"><?= hr_e($info['events']) ?></p>
        <?php if ($halls): ?><ul class="site-halls"><?php foreach ($halls as $h): ?><li><span><?= hr_e($h['name']) ?></span><i aria-hidden="true"></i><strong><?= $h['capacity'] ? 'up to ' . (int) $h['capacity'] . ' guests' : '' ?></strong></li><?php endforeach; ?></ul><?php endif; ?>
        <p class="site-actions">
          <?php if ($info['email'] !== ''): ?><a class="ui-button ui-button-primary site-btn" href="mailto:<?= hr_e($info['email']) ?>?subject=<?= rawurlencode('Event inquiry') ?>">Ask about an event</a><?php endif; ?>
          <?php if ($info['phone'] !== ''): ?><a class="ui-button ui-button-secondary site-btn" href="tel:<?= hr_e(preg_replace('/[^0-9+]/', '', $info['phone'])) ?>">Call <?= hr_e($info['phone']) ?></a><?php endif; ?>
        </p>
      </div>
    </div>
  </section>

  <!-- Find us -->
  <section class="site-section site-band" id="visit">
    <div class="site-wrap">
      <div class="site-sec-head"><div><p class="site-eyebrow">Visit</p><h2>Find us</h2></div></div>
      <div class="site-visit">
        <div class="site-panel"><?= $icon('pin') ?><h3>Address</h3><p><?= hr_e($info['address']) ?></p>
          <?php if ($info['address'] !== ''): ?><a href="https://www.google.com/maps/search/?api=1&amp;query=<?= rawurlencode($info['address']) ?>" target="_blank" rel="noopener noreferrer">Open in Maps →</a><?php endif; ?></div>
        <div class="site-panel"><?= $icon('phone') ?><h3>Talk to us</h3><p><?= hr_e($info['phone']) ?><br><?= hr_e($info['email']) ?></p><a href="<?= hr_e(hr_self(['status' => 1])) ?>">Check my booking →</a></div>
        <div class="site-panel"><?= $icon('key') ?><h3>Your stay</h3><p>Check-in from <?= hr_e($time12($info['checkin'])) ?>, check-out by <?= hr_e($time12($info['checkout'])) ?>. A deposit of <?= $info['deposit_nights'] ?> night(s) confirms your room.</p><a href="#plan">Plan your stay →</a></div>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php booking_close(); ?>
</body>
</html>
