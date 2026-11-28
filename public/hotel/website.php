<?php
/**
 * CORE1 Website: what the guest website (/booking/) says about the hotel.
 *   room.manage: headline, introduction, highlights, events text, address, phone and email, the largest party
 *   that can request a table online, and the landing-page and events photos. Room-type photos are on
 *   Rooms → Room types; restaurant details and photos on CORE2 Menu → Outlets.
 * The details start as samples (site_info_is_sample = 1) until they are saved here.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/site.php';
hr_require('room.manage');

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = [];
    try {
        if (str_starts_with($action, 'photo_')) {
            $slot = hr_in('slot');
            if (!isset(SITE_PHOTO_SLOTS[$slot])) {
                throw new RuntimeException('Choose where the photo goes.');
            }
            site_photo_action('site', $slot);
            $back = ['slot' => $slot];
        }
        if ($action === 'details') {
            $text = static fn (string $key, int $max = 255): string => mb_substr(trim(preg_replace('/\s+/', ' ', hr_in($key))), 0, $max);
            $highlights = array_slice(array_values(array_filter(array_map(static fn ($l) => mb_substr(trim(str_replace('|', '/', $l)), 0, 60), preg_split('/\R/', hr_in('highlights'))))), 0, 6);
            $values = [
                'site_tagline' => $text('tagline', 80),
                'site_intro' => $text('intro'),
                'site_highlights' => mb_substr(implode('|', $highlights), 0, 255),
                'site_events_text' => $text('events_text'),
                'site_address' => $text('address', 200),
                'site_phone' => $text('phone', 40),
                'site_email' => mb_strtolower($text('email', 128)),
                'site_table_max_party' => (string) max(1, min(40, (int) hr_in('max_party'))),
            ];
            if ($values['site_tagline'] === '' || $values['site_address'] === '' || $values['site_phone'] === '') {
                throw new RuntimeException('Enter the headline, address and phone number.');
            }
            if ($values['site_email'] !== '' && !filter_var($values['site_email'], FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Enter a valid email address.');
            }
            foreach ($values + ['site_info_is_sample' => '0'] as $key => $value) {
                hr_exec('INSERT INTO erp_settings (setting_key, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$key, $value]);
            }
            hr_audit('core1.website.save', ['tagline' => $values['site_tagline']]);
            hr_flash('success', 'Website details saved. They show on the guest website now.');
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$info = site_info();
$site = hr3_url('/booking/index.php');
$outlets = hr_all('SELECT name, show_online, takes_bookings, opens_at, closes_at FROM rest_outlets WHERE is_active = 1 ORDER BY name');
$waiting = ['rooms' => (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Request'"), 'tables' => (int) hr_val("SELECT COUNT(*) FROM rest_table_bookings WHERE status = 'Requested'")];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Website'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Hotel', 'hotel'); ?>

<?php if ($info['sample']): ?><div class="hr-alert hr-alert-warning">The website still shows <strong>sample</strong> details (address, phone, email and text). Replace them with ATIERA's real details below.</div><?php endif; ?>

<div class="hr-grid" style="margin-bottom:16px">
  <a class="hr-tile" href="<?= hr_e($site) ?>" target="_blank" rel="noopener"><span class="hr-muted">Guest website</span><strong>Open /booking/</strong><small class="hr-muted">Opens in a new tab</small></a>
  <a class="hr-tile" href="<?= hr_e(hr3_url('/hotel/reservations.php?tab=requests')) ?>"><span class="hr-muted">Room requests waiting</span><strong><?= $waiting['rooms'] ?></strong><small class="hr-muted">Reservations → Online requests</small></a>
  <?php if (hr_can('table.manage')): ?><a class="hr-tile" href="<?= hr_e(hr3_url('/restaurant/tables.php?tab=requests')) ?>"><span class="hr-muted">Table requests waiting</span><strong><?= $waiting['tables'] ?></strong><small class="hr-muted">Restaurant → Tables</small></a><?php endif; ?>
</div>

<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="hr-card-title">Landing page photos <small>The first three show next to the headline</small></div>
      <?= site_photo_manager('site', 'hero', ['slot' => 'hero']) ?>
    </section>
    <section class="hr-card">
      <div class="hr-card-title">Events photos <small>The first two show in the events section</small></div>
      <?= site_photo_manager('site', 'events', ['slot' => 'events']) ?>
    </section>
    <section class="hr-card">
      <div class="hr-card-title">Restaurants on the website <small>Edit them in <?= hr_can('menu.manage') ? '<a class="hr-link" href="' . hr_e(hr3_url('/restaurant/menu.php?tab=outlets')) . '">Menu → Outlets</a>' : 'CORE2 Menu → Outlets' ?></small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Outlet</th><th>On the website</th><th>Table requests</th><th>Hours</th></tr></thead><tbody>
      <?php foreach ($outlets as $o): ?><tr><td data-label="Outlet"><?= hr_e($o['name']) ?></td><td data-label="On the website"><?= hr_badge($o['show_online'] ? 'Yes' : 'No') ?></td>
        <td data-label="Table requests"><?= hr_badge($o['takes_bookings'] ? 'Yes' : 'No') ?></td><td data-label="Hours"><?= hr_e(site_hours($o) ?: '—') ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    </section>
  </div>
  <aside class="hr-card">
    <div class="hr-card-title">Hotel details</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="details">
      <label class="hr-field"><span>Headline (a comma starts the gold italic part)</span><input name="tagline" required maxlength="80" value="<?= hr_e($info['tagline']) ?>"></label>
      <label class="hr-field"><span>Introduction</span><textarea name="intro" rows="3" maxlength="255"><?= hr_e($info['intro']) ?></textarea></label>
      <label class="hr-field"><span>Highlights (one per line, up to 6)</span><textarea name="highlights" rows="4"><?= hr_e(implode("\n", $info['highlights'])) ?></textarea></label>
      <label class="hr-field"><span>Events section</span><textarea name="events_text" rows="3" maxlength="255"><?= hr_e($info['events']) ?></textarea></label>
      <label class="hr-field"><span>Address</span><input name="address" required maxlength="200" value="<?= hr_e($info['address']) ?>"></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Phone</span><input name="phone" required maxlength="40" value="<?= hr_e($info['phone']) ?>"></label>
        <label class="hr-field"><span>Email</span><input type="email" name="email" maxlength="128" value="<?= hr_e($info['email']) ?>"></label>
      </div>
      <label class="hr-field"><span>Largest party that can request a table online</span><input type="number" name="max_party" min="1" max="40" value="<?= (int) $info['max_party'] ?>"></label>
      <p class="hr-muted">Check-in and check-out times and the deposit come from the hotel settings used by the front desk.</p>
      <button class="ui-button ui-button-primary" type="submit">Save details</button>
    </form>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
