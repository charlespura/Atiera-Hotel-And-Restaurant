<?php
/**
 * CORE1 Guests and feedback.
 *   guest.manage: guest profiles (stay history, total spent, preferences), VIP and blacklist (with reason),
 *                 the company that pays for the guest (FIN city ledger), and guest feedback. ID numbers are
 *                 stored encrypted and shown masked.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/core1.php';
hr_require('guest.manage');

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $guest = hr_one('SELECT * FROM hotel_guests WHERE guest_id = ?', [hr_in('guest_id')]);
    try {
        if (!$guest) {
            throw new RuntimeException('Guest not found.');
        }
        if ($action === 'save') {
            $blacklisted = hr_in('blacklisted') === '1';
            if ($blacklisted && hr_in('blacklist_reason') === '') {
                throw new RuntimeException('Write why the guest is blacklisted.');
            }
            if (hr_in('email') !== '' && !filter_var(hr_in('email'), FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Enter a valid email address.');
            }
            $customer = hr_in('customer_id') !== '' ? hr_val('SELECT customer_id FROM fin_customers WHERE customer_id = ?', [hr_in('customer_id')]) : null;
            hr_exec(
                'UPDATE hotel_guests SET first_name = ?, last_name = ?, email = ?, phone = ?, address = ?, nationality = ?, vip = ?, blacklisted = ?, blacklist_reason = ?, notes = ?, customer_id = ? WHERE guest_id = ?',
                [mb_substr(hr_in('first_name'), 0, 80) ?: $guest['first_name'], mb_substr(hr_in('last_name'), 0, 80) ?: $guest['last_name'], mb_strtolower(hr_in('email')) ?: null,
                 mb_substr(hr_in('phone'), 0, 40) ?: null, mb_substr(hr_in('address'), 0, 255) ?: null, mb_substr(hr_in('nationality'), 0, 60) ?: null, hr_in('vip') === '1' ? 1 : 0,
                 $blacklisted ? 1 : 0, $blacklisted ? mb_substr(hr_in('blacklist_reason'), 0, 255) : null, mb_substr(hr_in('notes'), 0, 500) ?: null, $customer, $guest['guest_id']]
            );
            hr_audit('core1.guest.update', ['guest_id' => $guest['guest_id'], 'vip' => hr_in('vip') === '1', 'blacklisted' => $blacklisted]);
            hr_flash('success', 'Guest profile saved.');
        }
        if ($action === 'feedback') {
            $res = hr_one("SELECT reservation_id FROM hotel_reservations WHERE reservation_id = ? AND guest_id = ? AND status = 'Checked out'", [hr_in('reservation_id'), $guest['guest_id']]);
            $rating = (int) hr_in('rating');
            if (!$res || $rating < 1 || $rating > 5) {
                throw new RuntimeException('Choose a finished stay and a rating from 1 to 5.');
            }
            hr_exec("INSERT INTO hotel_feedback (feedback_id, reservation_id, guest_id, rating, comments, source) VALUES (?, ?, ?, ?, ?, 'Staff')
                     ON DUPLICATE KEY UPDATE rating = VALUES(rating), comments = VALUES(comments)", [hr_uuid(), $res['reservation_id'], $guest['guest_id'], $rating, mb_substr(hr_in('comments'), 0, 2000) ?: null]);
            hr_flash('success', 'Feedback saved.');
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($guest ? ['id' => $guest['guest_id']] : []));
}

$tabs = ['guests' => ['Guests', null], 'feedback' => ['Feedback', null]];
$tab = erp_current_tab($tabs);
$view = hr_get('id') !== '' ? hr_one('SELECT * FROM hotel_guests WHERE guest_id = ?', [hr_get('id')]) : null;
$customers = array_column(hr_all('SELECT customer_id, name FROM fin_customers WHERE is_active = 1 ORDER BY name'), 'name', 'customer_id');
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Guests & Feedback | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Guests & Feedback | ' . $tabs[$tab][0], 'core1_guests'); ?>

<?php if ($view): $stays = hr_all("SELECT r.*, t.name AS type_name, rm.room_no, (SELECT COALESCE(SUM(amount), 0) FROM hotel_folio_items f WHERE f.reservation_id = r.reservation_id AND f.amount > 0 AND f.kind NOT IN ('Refund')) AS spent,
                                            fb.rating, fb.comments FROM hotel_reservations r JOIN hotel_room_types t ON t.type_id = r.type_id LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
                                            LEFT JOIN hotel_feedback fb ON fb.reservation_id = r.reservation_id WHERE r.guest_id = ? ORDER BY r.arrival DESC", [$view['guest_id']]);
    $nights = array_sum(array_map(static fn ($s) => $s['status'] === 'Checked out' ? hotel_nights($s['arrival'], $s['departure']) : 0, $stays));
    $idNumber = hr_decrypt($view['id_number']); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Guests</a></p>
  <div class="hr-grid hr-grid-4">
    <?= erp_stat('Stays', (string) count(array_filter($stays, static fn ($s) => $s['status'] === 'Checked out'))) ?>
    <?= erp_stat('Nights', (string) $nights) ?>
    <?= erp_stat('Total spent', hr_money(array_sum(array_column($stays, 'spent')))) ?>
    <?= erp_stat('Average rating', ($r = array_filter(array_column($stays, 'rating'))) ? number_format(array_sum($r) / count($r), 1) . ' / 5' : '—') ?>
  </div>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($view['first_name'] . ' ' . $view['last_name']) ?> <?= $view['vip'] ? '<span class="hr-badge hr-badge-purple">VIP</span>' : '' ?> <?= $view['blacklisted'] ? hr_badge('Blacklisted') : '' ?></span>
        <small><?= hr_e($view['id_type'] ? $view['id_type'] . ' ' . hr_mask($idNumber) : 'No ID on file') ?></small></div>
      <?php if ($view['blacklisted']): ?><div class="hr-alert hr-alert-danger">Blacklisted: <?= hr_e($view['blacklist_reason'] ?? '') ?></div><?php endif; ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Stay</th><th>Room</th><th class="hr-num">Spent</th><th>Feedback</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($stays as $s): ?>
        <tr><td data-label="Stay"><a class="hr-link" href="<?= hr_e(app_url('/hotel/reservations.php?id=' . rawurlencode($s['reservation_id']))) ?>"><?= hr_e($s['res_no']) ?></a><br><small class="hr-muted"><?= hr_date($s['arrival'], 'M j') ?> → <?= hr_date($s['departure'], 'M j, Y') ?></small></td>
          <td data-label="Room"><?= hr_e($s['type_name']) ?><?= $s['room_no'] ? ' · ' . hr_e($s['room_no']) : '' ?></td><td data-label="Spent" class="hr-num"><?= hr_money($s['spent']) ?></td>
          <td data-label="Feedback"><?= $s['rating'] ? str_repeat('★', (int) $s['rating']) . str_repeat('☆', 5 - (int) $s['rating']) . ($s['comments'] ? '<br><small class="hr-muted">' . hr_e(mb_strimwidth($s['comments'], 0, 120, '…')) . '</small>' : '') : '—' ?></td>
          <td data-label="Status"><?= hr_badge($s['status']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$stays) {
          echo hr_empty(5, 'No stays yet.');
      } ?>
      </tbody></table></div>
      <?php $finished = array_filter($stays, static fn ($s) => $s['status'] === 'Checked out');
    if ($finished): ?>
      <div class="hr-section-title" style="margin-top:16px">Record feedback the guest gave in person</div>
      <form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="action" value="feedback"><input type="hidden" name="guest_id" value="<?= hr_e($view['guest_id']) ?>">
        <select class="hr-input" name="reservation_id" aria-label="Stay"><?= hr_options_map(array_column($finished, 'res_no', 'reservation_id')) ?></select>
        <select class="hr-input" name="rating" aria-label="Rating"><?= hr_options_map(['5' => '5 · Excellent', '4' => '4 · Good', '3' => '3 · OK', '2' => '2 · Poor', '1' => '1 · Very poor'], '5') ?></select>
        <input class="hr-input" name="comments" maxlength="2000" placeholder="What the guest said" aria-label="Comments">
        <button class="ui-button ui-button-secondary" type="submit">Save</button></form>
      <?php endif; ?>
    </section>
    <aside class="hr-card">
      <div class="hr-card-title">Profile</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="guest_id" value="<?= hr_e($view['guest_id']) ?>">
        <div class="hr-form-row">
          <label class="hr-field"><span>First name</span><input name="first_name" maxlength="80" value="<?= hr_e($view['first_name']) ?>"></label>
          <label class="hr-field"><span>Last name</span><input name="last_name" maxlength="80" value="<?= hr_e($view['last_name']) ?>"></label>
        </div>
        <div class="hr-form-row">
          <label class="hr-field"><span>Email</span><input type="email" name="email" maxlength="128" value="<?= hr_e($view['email'] ?? '') ?>"></label>
          <label class="hr-field"><span>Phone</span><input name="phone" maxlength="40" value="<?= hr_e($view['phone'] ?? '') ?>"></label>
        </div>
        <label class="hr-field"><span>Address</span><input name="address" maxlength="255" value="<?= hr_e($view['address'] ?? '') ?>"></label>
        <label class="hr-field"><span>Nationality</span><input name="nationality" maxlength="60" value="<?= hr_e($view['nationality'] ?? '') ?>"></label>
        <label class="hr-field"><span>Preferences and notes</span><textarea name="notes" rows="2" maxlength="500"><?= hr_e($view['notes'] ?? '') ?></textarea></label>
        <label class="hr-field"><span>Company that pays (city ledger)</span><select name="customer_id"><?= hr_options_map($customers, $view['customer_id'], true, 'None') ?></select></label>
        <div class="hr-form-row">
          <label class="hr-field"><span>VIP</span><select name="vip"><?= hr_options_map(['0' => 'No', '1' => 'Yes'], (string) $view['vip']) ?></select></label>
          <label class="hr-field"><span>Blacklisted</span><select name="blacklisted"><?= hr_options_map(['0' => 'No', '1' => 'Yes'], (string) $view['blacklisted']) ?></select></label>
        </div>
        <label class="hr-field"><span>Blacklist reason</span><input name="blacklist_reason" maxlength="255" value="<?= hr_e($view['blacklist_reason'] ?? '') ?>"></label>
        <button class="ui-button ui-button-primary" type="submit">Save profile</button></form>
    </aside>
  </div>

<?php elseif ($tab === 'feedback'):
    $feedback = hr_all("SELECT f.*, r.res_no, CONCAT(g.first_name, ' ', g.last_name) AS guest_name, g.guest_id FROM hotel_feedback f JOIN hotel_reservations r ON r.reservation_id = f.reservation_id
                          JOIN hotel_guests g ON g.guest_id = f.guest_id ORDER BY f.created_at DESC");
    $avg = $feedback ? array_sum(array_column($feedback, 'rating')) / count($feedback) : 0; ?>
  <div class="hr-grid hr-grid-3">
    <?= erp_stat('Average rating', $feedback ? number_format($avg, 2) . ' / 5' : '—', count($feedback) . ' response(s)') ?>
    <?= erp_stat('Rated 4 or 5', $feedback ? round(count(array_filter($feedback, static fn ($f) => $f['rating'] >= 4)) / count($feedback) * 100) . '%' : '—') ?>
    <?= erp_stat('Rated 1 or 2', (string) count(array_filter($feedback, static fn ($f) => $f['rating'] <= 2)), 'Follow up with these guests') ?>
  </div>
  <section class="hr-card">
    <div class="hr-card-title">Guests</div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Guest</th><th>Rating</th><th>Comments</th><th>When</th></tr></thead><tbody>
    <?php foreach ($feedback as $f): ?><tr><td data-label="Guest"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $f['guest_id']])) ?>"><?= hr_e($f['guest_name']) ?></a><br><small class="hr-muted"><?= hr_e($f['res_no']) ?> · <?= hr_e($f['source']) ?></small></td>
      <td data-label="Rating"><?= str_repeat('★', (int) $f['rating']) . str_repeat('☆', 5 - (int) $f['rating']) ?></td><td data-label="Comments"><?= hr_e($f['comments'] ?? '') ?></td><td data-label="When"><?= hr_datetime($f['created_at']) ?></td></tr><?php endforeach; ?>
    <?php if (!$feedback) {
        echo hr_empty(4, 'No feedback yet. Guests get a feedback link at check-out.');
    } ?>
    </tbody></table></div>
  </section>

<?php else:
    $q = mb_substr(hr_get('q'), 0, 80);
    $where = $q !== '' ? 'WHERE g.first_name LIKE ? OR g.last_name LIKE ? OR g.email LIKE ? OR g.phone LIKE ?' : '';
    $guests = hr_all("SELECT g.*, (SELECT COUNT(*) FROM hotel_reservations r WHERE r.guest_id = g.guest_id AND r.status = 'Checked out') AS stays,
                             (SELECT MAX(arrival) FROM hotel_reservations r WHERE r.guest_id = g.guest_id) AS last_arrival
                        FROM hotel_guests g $where ORDER BY last_arrival DESC, g.last_name", $q !== '' ? ["%$q%", "%$q%", "%$q%", "%$q%"] : []); ?>
  <section class="hr-card">
    <div class="hr-card-title">Guests</div>
    <form method="get" class="hr-filters" style="margin-bottom:12px"><input class="hr-input" type="search" name="q" value="<?= hr_e($q) ?>" placeholder="Name, email or phone" aria-label="Search guests"></form>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Guest</th><th>Contact</th><th class="hr-num">Stays</th><th>Last arrival</th></tr></thead><tbody>
    <?php foreach ($guests as $g): ?><tr><td data-label="Guest"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $g['guest_id']])) ?>"><strong><?= hr_e($g['first_name'] . ' ' . $g['last_name']) ?></strong></a>
        <?= $g['vip'] ? '<span class="hr-badge hr-badge-purple">VIP</span>' : '' ?> <?= $g['blacklisted'] ? hr_badge('Blacklisted') : '' ?></td>
      <td data-label="Contact"><?= hr_e(trim(($g['phone'] ?? '') . ' ' . ($g['email'] ?? ''))) ?></td><td data-label="Stays" class="hr-num"><?= (int) $g['stays'] ?></td><td data-label="Last arrival"><?= hr_date($g['last_arrival']) ?></td></tr><?php endforeach; ?>
    <?php if (!$guests) {
        echo hr_empty(4, 'No guests yet.');
    } ?>
    </tbody></table></div>
  </section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
