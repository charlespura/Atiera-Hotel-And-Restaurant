<?php
/**
 * Public "Lost something?" page of the guest website. A guest reports an item they lost (a CORE1 Lost & Found inquiry,
 * CORE1 → Lost & Found → Guest inquiries) and gets a reference number by email; they check its status later with the
 * reference number and their email address. No item details from storage are shown here: the desk contacts the guest
 * with a claim code when it finds a match (app/Core1/Hotel/LostFoundService.php, docs/lost-and-found.md).
 */
require_once dirname(__DIR__, 2) . '/app/System/audit-request.php'; // audit trail
require_once dirname(__DIR__, 2) . '/app/Core1/Hotel/booking.php';
require_once APP_ROOT . '/app/Core1/core1.php';

use Atiera\Core1\Hotel\LostFoundService;
use Atiera\Exceptions\ValidationException;

$lostFound = new LostFoundService();
$view = in_array(hr_get('view'), ['status', 'done'], true) ? hr_get('view') : 'report';

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if (hr_in('website') !== '') { // honeypot: a bot filled the hidden field
        hr_redirect(hr_self(['view' => 'done']));
    }
    if ($action === 'report') {
        if (booking_rate_limited('lost_found', 3, 3600)) {
            hr_flash('danger', 'Too many reports from this device. Please call the front desk instead.');
            hr_redirect(hr_self());
        }
        try {
            $phone = hr_in('phone') !== '' ? booking_mobile_normalize(hr_in('phone')) : '';
            if ($phone === null) {
                throw new ValidationException('Check your mobile number. ' . BOOKING_MOBILE_HINT);
            }
            $inquiry = $lostFound->createInquiry([
                'guest_name' => hr_in('guest_name'), 'email' => hr_in('email'), 'phone' => $phone, 'res_no' => hr_in('res_no'),
                'category' => hr_in('category'), 'description' => hr_in('description'), 'lost_place' => hr_in('lost_place'), 'lost_on' => hr_in('lost_on'),
            ], 'Guest website', null);
            $_SESSION['lost_found_ref'] = $inquiry['ref_no'];
            hr_redirect(hr_self(['view' => 'done']));
        } catch (ValidationException $error) {
            hr_flash('danger', $error->getMessage());
            $_SESSION['lost_found_form'] = array_intersect_key($_POST, array_flip(['guest_name', 'email', 'phone', 'res_no', 'category', 'description', 'lost_place', 'lost_on']));
            hr_redirect(hr_self());
        }
    }
    if ($action === 'status') {
        if (booking_rate_limited('lost_found_status', 10, 600)) {
            hr_flash('danger', 'Too many tries. Please wait a few minutes.');
        } elseif ($status = $lostFound->guestStatus(hr_in('ref_no'), hr_in('email'))) {
            $_SESSION['lost_found_status'] = $status;
        } else {
            hr_flash('warning', 'We could not find a report with that reference number and email address.');
        }
        hr_redirect(hr_self(['view' => 'status']));
    }
    hr_redirect(hr_self());
}

$form = ($_SESSION['lost_found_form'] ?? []) + ['guest_name' => '', 'email' => '', 'phone' => '', 'res_no' => '', 'category' => '', 'description' => '', 'lost_place' => '', 'lost_on' => date('Y-m-d')];
$ref = $_SESSION['lost_found_ref'] ?? null;
$status = $_SESSION['lost_found_status'] ?? null;
unset($_SESSION['lost_found_form'], $_SESSION['lost_found_status']);
$info = site_info();
$self = app_url('/booking/lost-found.php');
$statusText = [
    'Open' => ['We are still looking', 'Our team checks every item found in the hotel and restaurant against your report. We will email you if we find it.'],
    'Matched' => ['We think we found it', 'Check your email for your claim code. Bring it with a valid ID to the front desk, or reply to the email to have it sent by courier (cash on delivery).'],
    'Resolved' => ['Returned', 'Your item was picked up or sent to you. Thank you for staying with us.'],
    'Not found' => ['Not found', 'We are sorry: we could not find your item. If you remember more details, contact the front desk and we will look again.'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php booking_head('Lost something?', 'Report an item you lost at ATIERA Hotel & Restaurant, or check the status of your report.'); ?></head>
<body class="site">
<?php booking_open(); ?>
<?php if ($view === 'done'): ?>
  <section class="site-wrap site-done">
    <h1>We received your report</h1>
    <?php if ($ref): ?>
      <div class="site-ticket"><span>Your reference number</span><strong><?= hr_e($ref) ?></strong></div>
      <p class="site-muted">We sent it to your email too. Our Lost &amp; Found team checks every item we find and will email you if we find yours.</p>
    <?php else: ?>
      <p class="site-muted">Our Lost &amp; Found team will email you if we find your item.</p>
    <?php endif; ?>
    <div class="site-actions"><a class="ui-button ui-button-secondary site-btn" href="<?= hr_e($self . '?view=status') ?>">Check the status</a>
      <a class="ui-button ui-button-primary site-btn" href="<?= hr_e(app_url('/booking/index.php')) ?>">Back to the home page</a></div>
  </section>

<?php elseif ($view === 'status'): ?>
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Lost &amp; Found</p><h1>Check your report</h1>
    <?php if ($status): [$headline, $text] = $statusText[$status['status']] ?? [$status['status'], '']; ?>
      <div class="site-result"><strong><?= hr_e($headline) ?></strong><span><?= hr_e($status['ref_no']) ?> · <?= hr_e($status['description']) ?></span><span class="site-muted"><?= hr_e($text) ?></span></div>
    <?php endif; ?>
    <form method="post" class="site-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="status">
      <label class="site-field"><span>Reference number</span><input name="ref_no" required maxlength="20" placeholder="LQ-<?= date('Y') ?>-0001" autocapitalize="characters"></label>
      <label class="site-field"><span>Email address</span><input type="email" name="email" required maxlength="128" autocomplete="email"></label>
      <button class="ui-button ui-button-primary site-btn site-btn-wide" type="submit">Check status</button>
    </form>
    <p class="site-muted site-small">No reference number? <a href="<?= hr_e($self) ?>">Report a lost item</a>.</p>
  </section>

<?php else: ?>
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Lost &amp; Found</p><h1>Lost something?</h1>
    <p class="site-muted">Tell us what you lost during your stay or visit. Items we find are kept for 180 days. We never ask for payment to return an item; if it is sent by courier, you pay the courier on delivery.</p>
    <form method="post" class="site-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="report">
      <label class="site-honey" aria-hidden="true"><span>Website</span><input name="website" tabindex="-1" autocomplete="off"></label>
      <label class="site-field"><span>Your name</span><input name="guest_name" required maxlength="128" autocomplete="name" value="<?= hr_e($form['guest_name']) ?>"></label>
      <div class="site-row">
        <label class="site-field"><span>Email address</span><input type="email" name="email" required maxlength="128" autocomplete="email" value="<?= hr_e($form['email']) ?>"></label>
        <label class="site-field"><span>Mobile (optional)</span><input name="phone" <?= booking_mobile_attrs() ?> value="<?= hr_e($form['phone']) ?>"></label>
      </div>
      <div class="site-row">
        <label class="site-field"><span>What kind of item</span><select name="category"><?= hr_options(hr_configurable_type_values('lost_item_category'), $form['category'], true, 'Not sure') ?></select></label>
        <label class="site-field"><span>Day you lost it</span><input type="date" name="lost_on" max="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d', strtotime('-1 year')) ?>" value="<?= hr_e($form['lost_on']) ?>"></label>
      </div>
      <label class="site-field"><span>Describe it</span><textarea name="description" rows="3" required maxlength="500" placeholder="Colour, brand, size, anything special about it"><?= hr_e($form['description']) ?></textarea></label>
      <div class="site-row">
        <label class="site-field"><span>Where you think you lost it</span><input name="lost_place" maxlength="160" placeholder="Room 305, restaurant, pool" value="<?= hr_e($form['lost_place']) ?>"></label>
        <label class="site-field"><span>Booking number (optional)</span><input name="res_no" maxlength="20" value="<?= hr_e($form['res_no']) ?>"></label>
      </div>
      <p class="site-muted site-small">We use these details only to find and return your item (Data Privacy Act of 2012).</p>
      <button class="ui-button ui-button-primary site-btn site-btn-wide" type="submit">Send report</button>
    </form>
    <p class="site-muted site-small">Already reported it? <a href="<?= hr_e($self . '?view=status') ?>">Check the status</a>.<?php if ($info['phone'] !== ''): ?> Urgent (passport, medicine)? Call <a href="tel:<?= hr_e(preg_replace('/[^0-9+]/', '', $info['phone'])) ?>"><?= hr_e($info['phone']) ?></a>.<?php endif; ?></p>
  </section>
<?php endif; ?>
<?php booking_close(); ?>
</body>
</html>
