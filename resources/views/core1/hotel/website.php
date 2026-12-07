<?php
/**
 * core1/hotel/website.php, drawn by app/Http/Controllers/Core1/Hotel/WebsiteController.php.
 *
 * Values from the controller: $info, $outlets, $site, $waiting.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Website'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Website'); ?>

<?php if ($info['sample']): ?><div class="hr-alert hr-alert-warning">The website still shows <strong>sample</strong> details (address, phone, email and text). Replace them with ATIERA's real details below.</div><?php endif; ?>

<div class="hr-grid" style="margin-bottom:16px">
  <a class="hr-tile" href="<?= hr_e($site) ?>" target="_blank" rel="noopener"><span class="hr-muted">Guest website</span><strong>Open /booking/</strong><small class="hr-muted">Opens in a new tab</small></a>
  <a class="hr-tile" href="<?= hr_e(app_url('/core1/hotel/reservations.php?tab=requests')) ?>"><span class="hr-muted">Room requests waiting</span><strong><?= $waiting['rooms'] ?></strong><small class="hr-muted">Reservations → Online requests</small></a>
  <?php if (hr_can('table.manage')): ?><a class="hr-tile" href="<?= hr_e(app_url('/core2/restaurant/tables.php?tab=requests')) ?>"><span class="hr-muted">Table requests waiting</span><strong><?= $waiting['tables'] ?></strong><small class="hr-muted">Restaurant → Tables</small></a><?php endif; ?>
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
      <div class="hr-card-title">Restaurants on the website <small>Edit them in <?= hr_can('menu.manage') ? '<a class="hr-link" href="' . hr_e(app_url('/core2/restaurant/menu.php?tab=outlets')) . '">Menu → Outlets</a>' : 'CORE2 Menu → Outlets' ?></small></div>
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
