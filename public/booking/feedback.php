<?php
/**
 * Public guest feedback after check-out. The link (?t=token) is given at check-out; it works once per stay.
 * Ratings appear in CORE1 → Guests → Feedback and on the guest's profile.
 */
require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
require_once dirname(__DIR__, 2) . '/app/Core1/Hotel/booking.php';

$token = preg_replace('/[^a-f0-9]/', '', hr_in('t'));
$stay = strlen($token) === 32 ? hr_one("SELECT r.reservation_id, r.res_no, r.guest_id, r.arrival, r.departure, g.first_name, t.name AS type_name,
                                                 (SELECT 1 FROM hotel_feedback f WHERE f.reservation_id = r.reservation_id) AS answered
                                            FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id JOIN hotel_room_types t ON t.type_id = r.type_id
                                           WHERE r.feedback_token = ? AND r.status = 'Checked out'", [$token]) : null;

if (hr_is_post()) {
    hr_csrf_check();
    $rating = (int) hr_in('rating');
    if ($stay && !$stay['answered'] && $rating >= 1 && $rating <= 5 && !booking_rate_limited('feedback', 5, 600)) {
        hr_exec(
            "INSERT IGNORE INTO hotel_feedback (feedback_id, reservation_id, guest_id, rating, comments, source) VALUES (?, ?, ?, ?, ?, 'Guest')",
            [hr_uuid(), $stay['reservation_id'], $stay['guest_id'], $rating, mb_substr(hr_in('comments'), 0, 2000) ?: null]
        );
        if ($rating <= 2) {
            hr_notify_permission('guest.manage', null, 'hotel_feedback', $stay['reservation_id'], 'Low guest rating (' . $rating . '/5)', $stay['res_no'] . ': ' . mb_substr(hr_in('comments'), 0, 200));
        }
        hr_flash('success', 'Thank you for your feedback.');
    } elseif (!$stay || $stay['answered']) {
        hr_flash('info', 'This feedback link was already used or has expired.');
    } else {
        hr_flash('danger', 'Please choose a rating from 1 to 5 stars.');
    }
    hr_redirect(hr_self(['t' => $token]));
}
?>
<!DOCTYPE html>
<html lang="en">
<head><?php booking_head('Rate your stay'); ?></head>
<body class="site">
<?php booking_open(); ?>
<section class="site-wrap site-panel site-narrow">
  <p class="site-eyebrow">Guest feedback</p>
  <?php if (!$stay): ?>
    <h1>Rate your stay</h1><p class="site-muted">This link is not valid. Please use the link from your check-out email.</p>
  <?php elseif ($stay['answered']): ?>
    <h1>Thank you, <?= hr_e($stay['first_name']) ?></h1><p class="site-muted">We received your feedback for your stay from <?= hr_date($stay['arrival']) ?> to <?= hr_date($stay['departure']) ?>. We hope to see you again.</p>
  <?php else: ?>
    <h1>How was your stay, <?= hr_e($stay['first_name']) ?>?</h1>
    <p class="site-muted"><?= hr_e($stay['type_name']) ?> · <?= hr_date($stay['arrival']) ?> to <?= hr_date($stay['departure']) ?> · <?= hr_e($stay['res_no']) ?></p>
    <form method="post" class="site-form"><?= hr_csrf_field() ?><input type="hidden" name="t" value="<?= hr_e($token) ?>">
      <fieldset class="site-rating"><legend>Your rating</legend>
        <?php foreach ([5 => 'Excellent', 4 => 'Good', 3 => 'OK', 2 => 'Poor', 1 => 'Very poor'] as $value => $label): ?>
          <label><input type="radio" name="rating" value="<?= $value ?>" required> <b><?= str_repeat('★', $value) ?></b> <?= $label ?></label>
        <?php endforeach; ?>
      </fieldset>
      <label class="site-field"><span>Tell us more (optional)</span><textarea name="comments" rows="4" maxlength="2000"></textarea></label>
      <button class="ui-button ui-button-primary site-btn" type="submit">Send feedback</button>
    </form>
  <?php endif; ?>
</section>
<?php booking_close(); ?>
</body>
</html>
