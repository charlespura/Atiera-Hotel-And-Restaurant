<?php
/** legacy public/booking/index.php (the markup unchanged), drawn by App\\Http\\Controllers\\Booking\\HomeController. */
?>
<?= view('booking._open', ['title' => $titles[$view]])->render() ?>

<?php if ($view === 'done'): $d = $bookingDone; ?>
  <section class="site-wrap site-panel site-done">
    <span class="site-done-mark"><?= $icon('flame') ?></span>
    <p class="site-eyebrow">Request sent</p>
    <h1>Thank you. Your room is on hold for review.</h1>
    <div class="site-ticket"><span>Reference</span><strong><?= e($d['no']) ?></strong><small><?= e($d['room']) ?> · <?= \App\Support\Format::date($d['arrival'], 'D, M j') ?> to <?= \App\Support\Format::date($d['departure'], 'D, M j') ?> · <?= $peso($d['total']) ?></small></div>
    <ol class="site-steps">
      <li><strong>We check your dates.</strong> The front desk confirms your room, usually within the day.</li>
      <li><strong>You get an email</strong> at <?= e($d['email']) ?> with the deposit details (<?= $info['deposit_nights'] ?> night(s)). Nothing was charged today.</li>
      <li><strong>We welcome you</strong> from <?= e($time12($info['checkin'])) ?> on your arrival day.</li>
    </ol>
    <p class="site-actions"><a class="ui-button ui-button-secondary site-btn" href="<?= e($customer ? url('/booking/account.php') : $self(['status' => 1])) ?>">Check my booking</a><a class="ui-button ui-button-primary site-btn" href="<?= e($self()) ?>#dine">Reserve a table too</a><?php if (!$customer): ?><a class="ui-button ui-button-secondary site-btn" href="<?= e(url('/booking/account.php?tab=register')) ?>">Create account to track bookings</a><?php endif; ?></p>
  </section>

<?php elseif ($view === 'table_done'): $d = $tableDone; ?>
  <section class="site-wrap site-panel site-done">
    <span class="site-done-mark"><?= $icon('flame') ?></span>
    <p class="site-eyebrow">Table request sent</p>
    <h1>We'll save you a seat.</h1>
    <div class="site-ticket"><span>Reference</span><strong><?= e($d['no']) ?></strong><small><?= e($d['outlet']) ?> · <?= date('D, M j · g:i A', strtotime($d['at'])) ?> · <?= (int) $d['party'] ?> guest(s)</small></div>
    <ol class="site-steps">
      <li><strong>The restaurant checks the time</strong> and confirms your table by email at <?= e($d['email']) ?>.</li>
      <li><strong>Plans changed?</strong> Call us at <?= e($info['phone']) ?> and give your reference.</li>
    </ol>
    <p class="site-actions"><a class="ui-button ui-button-secondary site-btn" href="<?= e($customer ? url('/booking/account.php') : $self(['status' => 1])) ?>">Check my booking</a><a class="ui-button ui-button-primary site-btn" href="<?= e($self()) ?>#stay">See our rooms</a><?php if (!$customer): ?><a class="ui-button ui-button-secondary site-btn" href="<?= e(url('/booking/account.php?tab=register')) ?>">Create account to track bookings</a><?php endif; ?></p>
  </section>

<?php elseif ($view === 'status'): ?>
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">My booking</p>
    <h1>Check a room or table request</h1>
    <?php if ($lookup && $lookup['kind'] === 'room'): ?>
      <div class="site-result"><strong><?= e($lookup['ref']) ?></strong> · <?= e($lookup['type_name']) ?><br><?= \App\Support\Format::date($lookup['arrival'], 'D, M j') ?> to <?= \App\Support\Format::date($lookup['departure'], 'D, M j, Y') ?> · <?= $peso($lookup['stay_total']) ?>
        <span class="site-chip <?= in_array($lookup['status'], ['Cancelled', 'No-show'], true) ? 'site-chip-off' : 'site-chip-ok' ?>"><?= e(match ($lookup['status']) {
            'Request' => 'Waiting for confirmation', 'Confirmed' => 'Confirmed', 'Checked in' => 'In house', 'Checked out' => 'Completed', default => $lookup['status']
        }) ?></span></div>
    <?php elseif ($lookup && $lookup['kind'] === 'table'): ?>
      <div class="site-result"><strong><?= e($lookup['ref']) ?></strong> · <?= e($lookup['outlet_name']) ?><br><?= date('D, M j, Y · g:i A', strtotime($lookup['reserved_at'])) ?> · <?= (int) $lookup['party_size'] ?> guest(s)
        <span class="site-chip <?= in_array($lookup['status'], ['Cancelled', 'No-show'], true) ? 'site-chip-off' : 'site-chip-ok' ?>"><?= e(match ($lookup['status']) {
            'Requested' => 'Waiting for the restaurant', 'Booked' => 'Confirmed', 'Seated' => 'Completed', 'Cancelled' => 'Not available', default => $lookup['status']
        }) ?></span>
        <?php if ($lookup['status'] === 'Cancelled' && $lookup['review_note']): ?><br><small><?= e($lookup['review_note']) ?></small><?php endif; ?></div>
    <?php elseif ($lookup === false): ?><div class="hr-alert hr-alert-warning">We could not find a booking with that reference and email.</div><?php endif; ?>
    <form method="post" class="site-form"><?= csrf_field() ?><input type="hidden" name="action" value="lookup">
      <label class="site-field"><span>Reference number</span><input name="res_no" required maxlength="20" placeholder="RES-2026-0001 or TBL-2026-0001" autocomplete="off"></label>
      <label class="site-field"><span>Email used for the booking</span><input type="email" name="email" required maxlength="128" autocomplete="email"></label>
      <button class="ui-button ui-button-primary site-btn" type="submit">Check</button></form>
  </section>

<?php elseif ($view === 'request'): ?>
  <section class="site-wrap site-request">
    <p><a class="site-back" href="<?= e($self(['arrival' => $arrival, 'departure' => $departure, 'guests' => $guests])) ?>#stay">← All rooms</a></p>
    <div class="site-request-grid">
      <div>
        <div class="site-gallery" data-gallery>
          <img class="site-gallery-main" src="<?= e($chosen['photos'][0]['url']) ?>" alt="<?= e($chosen['photos'][0]['caption'] ?: $chosen['name']) ?>" data-gallery-main>
          <?php if (count($chosen['photos']) > 1): ?><div class="site-gallery-thumbs">
            <?php foreach ($chosen['photos'] as $i => $p): ?><button type="button" class="<?= $i === 0 ? 'is-active' : '' ?>" data-src="<?= e($p['url']) ?>" data-alt="<?= e($p['caption'] ?: $chosen['name']) ?>" aria-label="Photo <?= $i + 1 ?>"><img src="<?= e($p['url']) ?>" alt="" loading="lazy"></button><?php endforeach; ?>
          </div><?php endif; ?>
        </div>
        <h1 class="site-request-title"><?= e($chosen['name']) ?></h1>
        <p class="site-lead"><?= e($chosen['description'] ?? '') ?></p>
        <ul class="site-tags"><?php foreach (array_filter(array_map('trim', explode('·', (string) ($chosen['amenities'] ?? '')))) as $a): ?><li><?= e($a) ?></li><?php endforeach; ?><li><?= $icon('guests') ?> Up to <?= (int) $chosen['max_guests'] ?> guests</li></ul>
      </div>
      <aside class="site-panel site-request-form">
        <?php if ($editingDates || !$validDates || !$chosen['quote']): ?>
          <h2>Choose your dates</h2>
          <p class="site-muted"><?= $editingDates ? 'Update your arrival, departure or guest count, then check availability.' : (!$validDates ? 'Choose an arrival from today and a departure after it (up to 30 nights).' : ($guests > (int) $chosen['max_guests'] ? 'This room sleeps up to ' . (int) $chosen['max_guests'] . ' guests.' : 'This room is fully booked for those dates.')) ?></p>
          <form method="get" class="site-form"><input type="hidden" name="type" value="<?= e($chosen['type_id']) ?>">
            <div class="site-row"><label class="site-field"><span>Arrival</span><input type="date" name="arrival" min="<?= $today ?>" value="<?= e($arrival) ?>" required data-arrival></label>
              <label class="site-field"><span>Departure</span><input type="date" name="departure" value="<?= e($departure) ?>" required data-departure></label></div>
            <label class="site-field"><span>Guests</span><input type="number" name="guests" min="1" max="12" value="<?= $guests ?>"></label>
            <button class="ui-button ui-button-primary site-btn" type="submit">Check these dates</button></form>
        <?php else: $q = $chosen['quote']; ?>
          <div class="site-summary">
            <div><span>Arrive</span><strong><?= \App\Support\Format::date($arrival, 'M j') ?></strong><small><?= \App\Support\Format::date($arrival, 'D') ?> · from <?= e($time12($info['checkin'])) ?></small></div>
            <div><span>Leave</span><strong><?= \App\Support\Format::date($departure, 'M j') ?></strong><small><?= \App\Support\Format::date($departure, 'D') ?> · by <?= e($time12($info['checkout'])) ?></small></div>
            <div><span>Total</span><strong><?= $peso($q['total']) ?></strong><small><?= (int) $q['nights'] ?> night(s) · <?= $guests ?> guest(s)</small></div>
          </div>
          <p class="site-muted site-small">VAT included. Nothing is charged now: we confirm by email and ask for a deposit of <?= $info['deposit_nights'] ?> night(s). <a href="<?= e($self(['arrival' => $arrival, 'departure' => $departure, 'guests' => $guests, 'type' => $chosen['type_id'], 'edit_dates' => 1])) ?>">Change dates</a></p>
          <form method="post" class="site-form"><?= csrf_field() ?><input type="hidden" name="action" value="request"><input type="hidden" name="type_id" value="<?= e($chosen['type_id']) ?>">
            <input type="hidden" name="arrival" value="<?= e($arrival) ?>"><input type="hidden" name="departure" value="<?= e($departure) ?>"><input type="hidden" name="guests" value="<?= $guests ?>">
            <div class="site-row">
              <label class="site-field"><span>First name *</span><input name="first_name" required maxlength="80" autocomplete="given-name" value="<?= e($customer['first_name'] ?? '') ?>" <?= $customer ? 'readonly' : '' ?>></label>
              <label class="site-field"><span>Last name *</span><input name="last_name" required maxlength="80" autocomplete="family-name" value="<?= e($customer['last_name'] ?? '') ?>" <?= $customer ? 'readonly' : '' ?>></label>
            </div>
            <label class="site-field"><span>Email *</span><input type="email" name="email" required maxlength="128" autocomplete="email" value="<?= e($customer['email'] ?? '') ?>" <?= $customer ? 'readonly' : '' ?>></label>
            <label class="site-field"><span>Mobile number *</span><input name="phone" required <?= \App\Core1\Booking\BookingSite::mobileAttrs() ?> value="<?= e($customer['phone'] ?? '') ?>"><small class="site-muted"><?= e(\App\Core1\Booking\BookingSite::MOBILE_HINT) ?></small></label>
            <label class="site-field"><span>Special requests</span><textarea name="special_requests" rows="2" maxlength="500" placeholder="Arrival time, airport pickup, extra bed…"></textarea></label>
            <label class="site-honey" aria-hidden="true"><span>Website</span><input name="website" tabindex="-1" autocomplete="off"></label>
            <label class="site-check"><input type="checkbox" name="consent" value="1" required> <span>I agree that ATIERA uses my details to handle this booking (Data Privacy Act of 2012).</span></label>
            <button class="ui-button ui-button-primary site-btn site-btn-wide" type="submit">Send booking request</button>
            <?php if (!$customer): ?><p class="site-muted site-small">Want to see all your bookings in one place? <a href="<?= e(url('/booking/account.php?tab=register')) ?>">Create an optional guest account</a>.</p><?php endif; ?>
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
        <p class="site-eyebrow"><?= $icon('flame') ?> Hotel &amp; Restaurant<?= $info['address'] !== '' ? ' · ' . e(trim((string) array_slice(explode(',', $info['address']), -1)[0])) : '' ?></p>
        <h1><?= e(trim($tagline[0])) ?><?php if (isset($tagline[1])): ?>,<br><em><?= e(trim($tagline[1])) ?></em><?php endif; ?></h1>
        <?php if ($info['intro'] !== ''): ?><p class="site-lead"><?= e($info['intro']) ?></p><?php endif; ?>
        <form method="get" action="#stay" class="site-plan" id="plan">
          <p class="site-plan-label"><span>Plan your stay</span><span>Prices include VAT</span></p>
          <p class="site-plan-sentence">
            I'm arriving on <label><span class="sr-only">Arrival date</span><input type="date" name="arrival" min="<?= $today ?>" value="<?= e($arrival) ?>" required data-arrival></label>
            and leaving on <label><span class="sr-only">Departure date</span><input type="date" name="departure" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= e($departure) ?>" required data-departure></label>,
            with <label><span class="sr-only">Guests</span><select name="guests"><?php for ($g = 1; $g <= 6; $g++): ?><option value="<?= $g ?>" <?= $g === $guests ? 'selected' : '' ?>><?= $g ?></option><?php endfor; ?></select></label> <?= $guests === 1 ? 'guest' : 'guests' ?>.
          </p>
          <button class="ui-button ui-button-primary site-btn" type="submit">See rooms and prices <span aria-hidden="true">→</span></button>
          <p class="site-plan-foot">Nothing is charged online · We confirm by email · <a href="#dine">Booking a table instead?</a></p>
        </form>
      </div>
      <div class="site-hero-art" aria-hidden="true">
        <figure class="site-arch"><img src="<?= e($hero[0]['url']) ?>" alt="" fetchpriority="high"></figure>
        <figure><img src="<?= e($hero[1]['url']) ?>" alt=""></figure>
        <figure><img src="<?= e($hero[2]['url']) ?>" alt="" loading="lazy"></figure>
        <p class="site-hero-badge"><?= $icon('key') ?> Check-in <?= e($time12($info['checkin'])) ?> · Check-out <?= e($time12($info['checkout'])) ?></p>
      </div>
    </div>
    <?php if ($info['highlights']): ?><ul class="site-wrap site-marks"><?php foreach ($info['highlights'] as $h): ?><li><?= $icon('flame') ?><?= e($h) ?></li><?php endforeach; ?></ul><?php endif; ?>
  </section>

  <!-- Rooms -->
  <section class="site-section" id="stay">
    <div class="site-wrap">
      <div class="site-sec-head">
        <div><p class="site-eyebrow">Stay</p><h2>Rooms</h2></div>
        <?php if ($searched && $validDates): ?>
          <p class="site-search-note"><?= \App\Support\Format::date($arrival, 'D, M j') ?> → <?= \App\Support\Format::date($departure, 'D, M j') ?> · <?= $nights($arrival, $departure) ?> night(s) · <?= $guests ?> guest(s) <a href="#plan">Change</a></p>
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
            <img src="<?= e($r['photos'][0]['url']) ?>" alt="<?= e($r['photos'][0]['caption'] ?: $r['name']) ?>" loading="lazy" data-gallery-main>
            <?php if (count($r['photos']) > 1): ?><div class="site-room-thumbs">
              <?php foreach (array_slice($r['photos'], 0, 4) as $i => $p): ?><button type="button" class="<?= $i === 0 ? 'is-active' : '' ?>" data-src="<?= e($p['url']) ?>" data-alt="<?= e($p['caption'] ?: $r['name']) ?>" aria-label="<?= e($r['name']) ?>, photo <?= $i + 1 ?>"><img src="<?= e($p['url']) ?>" alt="" loading="lazy"></button><?php endforeach; ?>
            </div><?php endif; ?>
          </div>
          <div class="site-room-body">
            <div>
              <h3><?= e($r['name']) ?></h3>
              <p><?= e($r['description'] ?? '') ?></p>
              <ul class="site-tags"><?php foreach (array_slice(array_filter(array_map('trim', explode('·', (string) ($r['amenities'] ?? '')))), 0, 4) as $a): ?><li><?= e($a) ?></li><?php endforeach; ?><li><?= $icon('guests') ?> <?= (int) $r['max_guests'] ?></li></ul>
            </div>
            <div class="site-stamp"><small><?= $q ? 'about' : 'from' ?></small><strong><?= $peso($q ? $q['rate'] : $r['base_rate']) ?></strong><small>a night</small></div>
            <div class="site-room-foot">
              <?php if ($r['state'] === 'open'): ?>
                <p><span class="site-chip <?= $r['free'] <= 2 ? 'site-chip-warn' : 'site-chip-ok' ?>"><?= $r['free'] <= 2 ? 'Only ' . (int) $r['free'] . ' left' : 'Available' ?></span> <strong><?= $peso($q['total']) ?></strong> for <?= (int) $q['nights'] ?> night(s)</p>
                <a class="ui-button ui-button-primary site-btn" href="<?= e($self(['arrival' => $arrival, 'departure' => $departure, 'guests' => $guests, 'type' => $r['type_id']])) ?>">Request this room</a>
              <?php elseif ($r['state'] === 'full'): ?>
                <p><span class="site-chip site-chip-off">Fully booked on these dates</span></p><a class="ui-button ui-button-secondary site-btn" href="#plan">Try other dates</a>
              <?php elseif ($r['state'] === 'too_small'): ?>
                <p><span class="site-chip site-chip-off">Sleeps up to <?= (int) $r['max_guests'] ?></span></p>
              <?php else: ?>
                <p class="site-muted">Add your dates to see the total for your stay.</p>
                <a class="ui-button ui-button-secondary site-btn" href="<?= e($self(['type' => $r['type_id'], 'arrival' => $arrival, 'departure' => $departure, 'guests' => $guests])) ?>">Check dates</a>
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
          <?php foreach ($outlets as $o): $photo = $o['photos'][0]['url'] ?? \App\Core2\Restaurant\QrGuestService::photoUrl('asset:hero-dining.jpg'); ?>
            <article class="site-outlet">
              <figure class="site-arch"><img src="<?= e($photo) ?>" alt="<?= e($o['name']) ?>" loading="lazy"></figure>
              <div>
                <h3><?= e($o['name']) ?></h3>
                <?php if (\App\Core1\Booking\BookingSite::hours($o) !== ''): ?><p class="site-meta"><?= $icon('clock') ?> <?= e(\App\Core1\Booking\BookingSite::hours($o)) ?></p><?php endif; ?>
                <p><?= e($o['description'] ?? '') ?></p>
                <span class="site-chip <?= $o['takes_bookings'] ? 'site-chip-ok' : '' ?>"><?= $o['takes_bookings'] ? 'Table requests online' : 'For hotel guests' ?></span>
              </div>
            </article>
          <?php endforeach; ?>
          <?php if ($menu): ?>
            <div class="site-menu">
              <h3>From the kitchen</h3>
              <ul><?php foreach ($menu as $m): ?><li><span><?= e($m['name']) ?><small><?= e($m['category']) ?></small></span><i aria-hidden="true"></i><strong><?= $peso($m['price']) ?></strong></li><?php endforeach; ?></ul>
            </div>
          <?php endif; ?>
        </div>
        <aside class="site-panel site-reserve">
          <h3>Reserve a table</h3>
          <?php if (!$bookable): ?>
            <p class="site-muted">Online table requests are closed right now. Please call us at <?= e($info['phone']) ?>.</p>
          <?php else: $selected = $tableForm['outlet_id'] ?? $bookable[0]['outlet_id'];
              $selectedOutlet = array_values(array_filter($bookable, static fn ($o) => $o['outlet_id'] === $selected))[0] ?? $bookable[0]; ?>
            <form method="post" class="site-form" data-table-form><?= csrf_field() ?><input type="hidden" name="action" value="table">
              <label class="site-field"><span>Restaurant</span><select name="outlet_id" required data-outlet>
                <?php foreach ($bookable as $o): ?><option value="<?= e($o['outlet_id']) ?>" data-slots="<?= e(json_encode(\App\Core1\Booking\BookingSite::tableSlots($o))) ?>" <?= $o['outlet_id'] === $selectedOutlet['outlet_id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?>
              </select></label>
              <div class="site-row">
                <label class="site-field"><span>Date</span><input type="date" name="table_date" required min="<?= $today ?>" max="<?= date('Y-m-d', strtotime('+60 days')) ?>" value="<?= e($tableForm['table_date'] ?? date('Y-m-d', strtotime('+1 day'))) ?>" data-table-date></label>
                <label class="site-field"><span>Time</span><select name="table_time" required data-table-time>
                  <?php foreach (\App\Core1\Booking\BookingSite::tableSlots($selectedOutlet) as $slot): ?><option value="<?= $slot ?>" <?= $slot === ($tableForm['table_time'] ?? '19:00') ? 'selected' : '' ?>><?= date('g:i A', strtotime("2000-01-01 $slot")) ?></option><?php endforeach; ?>
                </select></label>
              </div>
              <label class="site-field"><span>Guests</span><select name="party_size"><?php for ($p = 1; $p <= $info['max_party']; $p++): ?><option value="<?= $p ?>" <?= $p === (int) ($tableForm['party_size'] ?? 2) ? 'selected' : '' ?>><?= $p ?></option><?php endfor; ?></select></label>
              <label class="site-field"><span>Name *</span><input name="guest_name" required maxlength="120" autocomplete="name" value="<?= e($tableForm['guest_name'] ?? ($customer ? $customer['first_name'] . ' ' . $customer['last_name'] : '')) ?>"></label>
              <div class="site-row">
                <label class="site-field"><span>Email *</span><input type="email" name="email" required maxlength="128" autocomplete="email" value="<?= e($customer['email'] ?? ($tableForm['email'] ?? '')) ?>" <?= $customer ? 'readonly' : '' ?>></label>
                <label class="site-field"><span>Mobile *</span><input name="phone" required <?= \App\Core1\Booking\BookingSite::mobileAttrs() ?> value="<?= e($tableForm['phone'] ?? ($customer['phone'] ?? '')) ?>"><small class="site-muted"><?= e(\App\Core1\Booking\BookingSite::MOBILE_HINT) ?></small></label>
              </div>
              <label class="site-field"><span>Occasion or requests</span><input name="notes" maxlength="255" placeholder="Birthday, high chair, window seat…" value="<?= e($tableForm['notes'] ?? '') ?>"></label>
              <label class="site-honey" aria-hidden="true"><span>Website</span><input name="website" tabindex="-1" autocomplete="off"></label>
              <label class="site-check"><input type="checkbox" name="consent" value="1" required> <span>I agree that ATIERA uses my details to handle this request.</span></label>
              <button class="ui-button ui-button-primary site-btn site-btn-wide" type="submit">Request a table</button>
              <?php if (!$customer): ?><p class="site-muted site-small">You can <a href="<?= e(url('/booking/account.php?tab=register')) ?>">create an optional guest account</a> to see all your bookings in one place.</p><?php endif; ?>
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
        <figure class="site-arch"><img src="<?= e($eventPhotos[0]['url']) ?>" alt="" loading="lazy"></figure>
        <?php if (isset($eventPhotos[1])): ?><figure class="site-events-round"><img src="<?= e($eventPhotos[1]['url']) ?>" alt="" loading="lazy"></figure><?php endif; ?>
      </div>
      <div>
        <p class="site-eyebrow">Events</p>
        <h2>Celebrate <em>here</em></h2>
        <p class="site-lead"><?= e($info['events']) ?></p>
        <?php if ($halls): ?><ul class="site-halls"><?php foreach ($halls as $h): ?><li><span><?= e($h['name']) ?></span><i aria-hidden="true"></i><strong><?= $h['capacity'] ? 'up to ' . (int) $h['capacity'] . ' guests' : '' ?></strong></li><?php endforeach; ?></ul><?php endif; ?>
        <p class="site-actions">
          <?php if ($info['email'] !== ''): ?><a class="ui-button ui-button-primary site-btn" href="mailto:<?= e($info['email']) ?>?subject=<?= rawurlencode('Event inquiry') ?>">Ask about an event</a><?php endif; ?>
          <?php if ($info['phone'] !== ''): ?><a class="ui-button ui-button-secondary site-btn" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $info['phone'])) ?>">Call <?= e($info['phone']) ?></a><?php endif; ?>
        </p>
      </div>
    </div>
  </section>

  <!-- Find us -->
  <section class="site-section site-band" id="visit">
    <div class="site-wrap">
      <div class="site-sec-head"><div><p class="site-eyebrow">Visit</p><h2>Find us</h2></div></div>
      <div class="site-visit">
        <div class="site-panel"><?= $icon('pin') ?><h3>Address</h3><p><?= e($info['address']) ?></p>
          <?php if ($info['address'] !== ''): ?><a href="https://www.google.com/maps/search/?api=1&amp;query=<?= rawurlencode($info['address']) ?>" target="_blank" rel="noopener noreferrer">Open in Maps →</a><?php endif; ?></div>
        <div class="site-panel"><?= $icon('phone') ?><h3>Talk to us</h3><p><?= e($info['phone']) ?><br><?= e($info['email']) ?></p><a href="<?= e($self(['status' => 1])) ?>">Check my booking →</a></div>
        <div class="site-panel"><?= $icon('key') ?><h3>Your stay</h3><p>Check-in from <?= e($time12($info['checkin'])) ?>, check-out by <?= e($time12($info['checkout'])) ?>. A deposit of <?= $info['deposit_nights'] ?> night(s) confirms your room.</p><a href="#plan">Plan your stay →</a></div>
      </div>
    </div>
  </section>
<?php endif; ?>

<?= view('booking._close')->render() ?>
