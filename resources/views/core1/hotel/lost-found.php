<?php
/**
 * core1/hotel/lost-found.php, drawn by app/Http/Controllers/Core1/Hotel/LostFoundController.php.
 *
 * Values from the controller: $canDispose, $canManage, $canReport, $categories, $closedInquiries (history), $counts, $events,
 * $form, $holdDays, $idTypes, $inquiry, $item, $me, $outlets, $roomGuests, $rooms, $rows, $suggestions, $tab, $tabs.
 */

use Atiera\Core1\Hotel\LostFoundService;

$title = $item ? $item['tag_no'] : ($inquiry ? 'Inquiry ' . $inquiry['ref_no'] : ($tabs[$tab][0] ?? 'Lost & Found'));
$place = static fn (array $i): string => LostFoundService::placeLabel($i);
$open = static fn (array $q): string => app_url('/core1/hotel/lost-found.php?' . http_build_query($q));
$hidden = static fn (array $values): string => implode('', array_map(static fn ($k, $v) => '<input type="hidden" name="' . hr_e($k) . '" value="' . hr_e($v) . '">', array_keys($values), $values));
$itemCell = static fn (array $i): string => '<strong>' . hr_e($i['category']) . '</strong><br><small class="hr-muted">' . hr_e(mb_strimwidth($i['description'], 0, 90, '…')) . '</small>';
$manageCategories = hr_scope('lostfound.manage') === 'all'
    ? ' · <a class="hr-link" href="' . hr_e(app_url('/shared/settings/configurable-types.php?group=lost_item_category')) . '">Manage categories</a>' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Lost & Found | ' . $title); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Lost & Found | ' . $title, 'core1_lostfound'); ?>

<?php if ($item): /* ================= One item ================= */ ?>
<p style="margin-bottom:12px"><a class="hr-link" href="<?= hr_e($open(['tab' => $canManage ? 'storage' : ($canDispose ? 'disposal' : 'mine')])) ?>">← Back to the list</a></p>
<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($item['tag_no']) ?> <?= hr_badge($item['status']) ?></span><?php if ($item['behavior'] !== 'standard'): ?><small><?= hr_e(ucfirst($item['behavior'])) ?></small><?php endif; ?></div>
      <?php if ($canManage && hr_can('helpdesk.create')): ?><p><a class="ui-action" href="<?= hr_e(app_url('/shared/helpdesk/new.php?lost_item_id=' . rawurlencode($item['item_id']))) ?>">Create helpdesk request from this item</a></p><?php endif; ?>
      <?php if ($item['photo_path']): ?>
        <a href="<?= hr_e($open(['file' => 'photo', 'item' => $item['item_id']])) ?>" target="_blank" rel="noopener" data-native-navigation><img src="<?= hr_e($open(['file' => 'photo', 'item' => $item['item_id']])) ?>" alt="Photo of the item" style="max-width:240px;max-height:180px;border-radius:8px;object-fit:cover;margin-bottom:12px"></a>
      <?php endif; ?>
      <dl class="hr-kv">
        <dt>Item</dt><dd><strong><?= hr_e($item['category']) ?></strong><br><?= hr_e($item['description']) ?></dd>
        <dt>Found</dt><dd><?= hr_e($place($item)) ?> · <?= hr_datetime($item['found_at']) ?><?= $item['finder_name'] ? '<br><small class="hr-muted">by ' . hr_e($item['finder_name']) . '</small>' : '' ?></dd>
        <?php if ($item['notes']): ?><dt>Notes</dt><dd><?= hr_e($item['notes']) ?></dd><?php endif; ?>
        <?php if ($item['received_at']): ?>
          <dt>Kept at</dt><dd><?= hr_e($item['storage_location'] ?? '—') ?><?= $item['seal_no'] ? '<br><small class="hr-muted">Seal ' . hr_e($item['seal_no']) . ' · checked with ' . hr_e($item['second_custodian']) . '</small>' : '' ?></dd>
          <?php if ($item['behavior'] === 'cash'): ?><dt>Cash</dt><dd><?= hr_money($item['cash_amount']) ?> · FIN receipt <?= hr_e($item['fin_receipt_no']) ?></dd><?php endif; ?>
          <dt>Kept until</dt><dd><?= hr_date($item['hold_until']) ?><?= in_array($item['status'], ['In storage', 'Matched'], true) && $item['hold_until'] < date('Y-m-d') ? ' ' . hr_badge('Overdue') : '' ?></dd>
        <?php endif; ?>
        <?php if ($item['inquiry_id'] && ($canManage || $canDispose)): ?>
          <dt>Owner</dt><dd><a class="hr-link" href="<?= hr_e($open(['inquiry' => $item['inquiry_id']])) ?>"><?= hr_e($item['owner_name']) ?> (<?= hr_e($item['inquiry_ref']) ?>)</a><br><small class="hr-muted"><?= hr_e(implode(' · ', array_filter([$item['owner_email'], $item['owner_phone']]))) ?></small></dd>
        <?php endif; ?>
        <?php if ($item['released_at']): ?>
          <dt><?= $item['release_method'] === 'Courier' ? 'Shipped' : 'Claimed' ?></dt><dd><?= hr_datetime($item['released_at']) ?> · <?= hr_e($item['claimant_name']) ?>
            <?= $item['release_method'] === 'Courier' ? '<br><small class="hr-muted">' . hr_e($item['courier'] . ' ' . $item['tracking_no'] . ' · ' . $item['ship_address']) . '</small>' : ($item['claimant_id_type'] ? '<br><small class="hr-muted">' . hr_e($item['claimant_id_type']) . ' shown</small>' : '') ?>
            <?php if ($item['authorization_path'] && ($canManage || $canDispose)): ?><br><a class="hr-link" href="<?= hr_e($open(['file' => 'letter', 'item' => $item['item_id']])) ?>" target="_blank" rel="noopener" data-native-navigation>Authorization letter</a><?php endif; ?></dd>
        <?php endif; ?>
        <?php if ($item['disposal_reason']): ?><dt>Disposal</dt><dd><?= hr_e($item['disposal_reason']) ?><?= $item['disposed_at'] ? '<br>' . hr_e($item['disposal_method']) . ' · witness ' . hr_e($item['disposal_witness']) . ' · ' . hr_datetime($item['disposed_at']) : '' ?></dd><?php endif; ?>
      </dl>
    </section>

    <section class="hr-card">
      <div class="hr-card-title">Chain of custody</div>
      <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>When</th><th>Step</th><th>Who</th><th>Details</th></tr></thead><tbody>
      <?php foreach ($events as $ev): ?>
        <tr><td data-label="When"><?= hr_datetime($ev['created_at']) ?></td><td data-label="Step"><?= hr_e($ev['action']) ?></td>
          <td data-label="Who"><?= hr_e($ev['who'] ?? ($ev['user_id'] ? '—' : 'Daily job')) ?></td><td data-label="Details"><?= hr_e($ev['note'] ?? '') ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>

    <?php if ($canManage && ($roomGuests || $suggestions)): ?>
    <section class="hr-card">
      <div class="hr-card-title">Who may own it</div>
      <?php if ($roomGuests): ?>
        <p class="hr-muted" style="margin-bottom:8px">Guests in room <?= hr_e($item['room_no']) ?> around <?= hr_date($item['found_at']) ?>:</p>
        <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Guest</th><th>Stay</th><th>Contact</th><th></th></tr></thead><tbody>
        <?php foreach ($roomGuests as $g): ?>
          <tr><td data-label="Guest"><?= hr_e($g['guest_name']) ?><br><small class="hr-muted"><?= hr_e($g['res_no']) ?> · <?= hr_e($g['status']) ?></small></td>
            <td data-label="Stay"><?= hr_date($g['arrival'], 'M j') ?> – <?= hr_date($g['departure'], 'M j') ?></td>
            <td data-label="Contact"><?= hr_e(implode(' · ', array_filter([$g['email'], $g['phone']])) ?: '—') ?></td>
            <td data-label=""><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><?= $hidden(['action' => 'inquiry_from_stay', 'item_id' => $item['item_id'], 'reservation_id' => $g['reservation_id']]) ?>
              <button class="ui-action" type="submit">Start inquiry</button></form></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
      <?php if ($suggestions): ?>
        <p class="hr-muted" style="margin:12px 0 8px">Open guest inquiries that may be about this item (best first):</p>
        <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Inquiry</th><th>What they lost</th><th>Lost</th><th></th></tr></thead><tbody>
        <?php foreach ($suggestions as $q): ?>
          <tr><td data-label="Inquiry"><a class="hr-link" href="<?= hr_e($open(['inquiry' => $q['inquiry_id']])) ?>"><?= hr_e($q['ref_no']) ?></a><br><small class="hr-muted"><?= hr_e($q['guest_name']) ?></small></td>
            <td data-label="What"><?= hr_e($q['category'] ?? '') ?><br><small class="hr-muted"><?= hr_e(mb_strimwidth($q['description'], 0, 90, '…')) ?></small></td>
            <td data-label="Lost"><?= hr_date($q['lost_on']) ?><?= $q['lost_place'] ? '<br><small class="hr-muted">' . hr_e($q['lost_place']) . '</small>' : '' ?></td>
            <td data-label=""><?php if ($item['status'] === 'In storage'): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><?= $hidden(['action' => 'match', 'item_id' => $item['item_id'], 'inquiry_id' => $q['inquiry_id']]) ?>
              <button class="ui-action ui-action-approve" type="submit" data-ui-confirm="Match <?= hr_e($item['tag_no']) ?> to <?= hr_e($q['guest_name']) ?>? The guest gets a claim code." data-ui-confirm-accept="Match">Match</button></form>
              <?php else: ?><small class="hr-muted">Receive it first</small><?php endif; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>

  <aside>
  <?php if ($canManage && $item['status'] === 'Reported'): ?>
    <section class="hr-card">
      <div class="hr-card-title">Receive into storage</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><?= $hidden(['action' => 'receive', 'item_id' => $item['item_id']]) ?>
        <?php if ($item['behavior'] === 'cash'): ?>
          <p class="hr-muted">Count the cash with a second person and turn it over to the FIN cashier.</p>
          <label class="hr-field"><span>Amount counted</span><input name="cash_amount" type="number" min="0.01" step="0.01" required></label>
          <label class="hr-field"><span>FIN cashier receipt no.</span><input name="fin_receipt_no" maxlength="40" required></label>
          <label class="hr-field"><span>Kept at</span><input name="storage_location" maxlength="64" value="FIN cashier"></label>
        <?php else: ?>
          <label class="hr-field"><span>Kept at</span><input name="storage_location" maxlength="64" required placeholder="<?= $item['behavior'] === 'valuable' ? 'Safe' : ($item['behavior'] === 'perishable' ? 'Fridge' : 'Shelf B-3') ?>" value="<?= $item['behavior'] === 'valuable' ? 'Safe' : '' ?>"></label>
        <?php endif; ?>
        <?php if ($item['behavior'] === 'valuable'): ?>
          <label class="hr-field"><span>Seal no. of the bag</span><input name="seal_no" maxlength="40" required></label>
          <label class="hr-field"><span>Second person who checked it</span><input name="second_custodian" maxlength="128" required></label>
        <?php endif; ?>
        <p class="hr-muted"><small>Kept <?= $item['behavior'] === 'perishable' ? 'for 1 day' : "$holdDays days" ?> from the day it was found, then proposed for disposal.</small></p>
        <button class="ui-button ui-button-primary" type="submit">Received</button></form>
    </section>
  <?php endif; ?>

  <?php if ($canManage && $item['status'] === 'Matched'): ?>
    <section class="hr-card">
      <div class="hr-card-title">Give back to the owner</div>
      <form method="post" class="hr-form" enctype="multipart/form-data" data-lf-release><?= hr_csrf_field() ?><?= $hidden(['action' => 'release', 'item_id' => $item['item_id']]) ?>
        <label class="hr-field"><span>How</span><select name="method" data-lf-method><?= hr_options_map(in_array($item['behavior'], ['cash', 'perishable'], true) ? ['Pickup' => 'Pickup at the desk'] : ['Pickup' => 'Pickup at the desk', 'Courier' => 'Courier (COD: the guest pays the courier)'], 'Pickup') ?></select></label>
        <div data-lf-when="Pickup">
          <label class="hr-field"><span>Claim code</span><input name="claim_code" maxlength="12" autocomplete="off" style="text-transform:uppercase"></label>
          <label class="hr-field"><span>Picked up by</span><input name="claimant_name" maxlength="128" value="<?= hr_e($item['owner_name']) ?>"></label>
          <label class="hr-field"><span>ID shown</span><select name="claimant_id_type"><?= hr_options($idTypes, null, true, 'Choose…') ?></select><small class="hr-muted">Only the type of ID is recorded, not the number.</small></label>
          <label class="hr-field"><span>Authorization letter (someone else picks up)</span><input type="file" name="authorization" accept=".pdf,.jpg,.jpeg,.png"></label>
        </div>
        <div data-lf-when="Courier" hidden>
          <label class="hr-field"><span>Address</span><textarea name="ship_address" rows="2" maxlength="255"></textarea></label>
          <label class="hr-field"><span>Courier</span><select name="courier"><?= hr_options(LostFoundService::COURIERS, null, true, 'Choose…') ?></select></label>
          <label class="hr-field"><span>Tracking no.</span><input name="tracking_no" maxlength="60"></label>
        </div>
        <button class="ui-button ui-button-primary" type="submit">Release</button></form>
      <form method="post" class="hr-inline-form" style="margin-top:12px"><?= hr_csrf_field() ?><?= $hidden(['action' => 'resend_code', 'item_id' => $item['item_id']]) ?>
        <button class="ui-action" type="submit" data-ui-confirm="Send a new claim code? The old one stops working." data-ui-confirm-accept="Send">Send a new claim code</button></form>
    </section>
    <section class="hr-card">
      <div class="hr-card-title">Wrong owner?</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><?= $hidden(['action' => 'unmatch', 'item_id' => $item['item_id']]) ?>
        <label class="hr-field"><span>Why</span><input name="reason" maxlength="400" required></label>
        <button class="ui-button ui-button-secondary" type="submit">Undo the match</button></form>
    </section>
  <?php endif; ?>

  <?php if ($canManage && in_array($item['status'], ['In storage', 'Matched'], true)): ?>
    <section class="hr-card">
      <div class="hr-card-title">Move</div>
      <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><?= $hidden(['action' => 'move', 'item_id' => $item['item_id']]) ?>
        <input class="hr-input" name="storage_location" maxlength="64" placeholder="New place" aria-label="New storage place" required>
        <button class="ui-action" type="submit">Move</button></form>
    </section>
  <?php endif; ?>

  <?php if ($canManage && $item['status'] === 'In storage'): ?>
    <section class="hr-card">
      <div class="hr-card-title">Dispose of it early</div>
      <p class="hr-muted"><small>Unclaimed items are proposed automatically after <?= hr_date($item['hold_until']) ?>. Propose it now only for a reason (spoiled, broken, unsafe).</small></p>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><?= $hidden(['action' => 'propose_disposal', 'item_id' => $item['item_id']]) ?>
        <label class="hr-field"><span>Reason</span><input name="reason" maxlength="255" required></label>
        <button class="ui-button ui-button-secondary" type="submit">Propose disposal</button></form>
    </section>
  <?php endif; ?>

  <?php if ($item['status'] === 'For disposal' && $canDispose): ?>
    <section class="hr-card">
      <div class="hr-card-title">Disposal decision</div>
      <?php if ($item['disposal_proposed_by'] === $me['user_id']): ?>
        <p class="hr-muted">You proposed this disposal: another approver decides it.</p>
      <?php else: ?>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><?= $hidden(['action' => 'dispose', 'item_id' => $item['item_id']]) ?>
        <label class="hr-field"><span>Method</span><select name="method"><?= hr_options(LostFoundService::disposalMethods($item), null, true, 'Choose…') ?></select></label>
        <label class="hr-field"><span>Witness</span><input name="witness" maxlength="128" placeholder="Another person who sees it done"></label>
        <label class="hr-field"><span>Note (optional)</span><input name="note" maxlength="300" placeholder="Donated to …"></label>
        <div class="hr-inline-form"><button class="ui-button ui-button-primary" name="decision" value="dispose" type="submit">Dispose</button>
          <button class="ui-button ui-button-secondary" name="decision" value="keep" type="submit" formnovalidate>Keep 30 more days</button></div>
      </form>
      <?php endif; ?>
    </section>
  <?php elseif ($item['status'] === 'For disposal'): ?>
    <section class="hr-card"><p class="hr-muted">Waiting for a disposal approver.</p></section>
  <?php endif; ?>

  <?php if (!$canManage && !$canDispose): ?>
    <section class="hr-card"><div class="hr-card-title">What happens next</div>
      <p class="hr-muted"><?= match ($item['status']) {
          'Reported' => 'Bring the item with its tag to the Lost & Found desk (Housekeeping office).',
          'In storage', 'Matched' => 'The desk keeps the item and looks for its owner.',
          'Claimed', 'Shipped' => 'The item is back with its owner. Thank you!',
          default => 'The item was not claimed and is being disposed of.',
      } ?></p></section>
  <?php endif; ?>
  </aside>
</div>

<?php elseif ($inquiry): /* ================= One inquiry ================= */ ?>
<p style="margin-bottom:12px"><a class="hr-link" href="<?= hr_e($open(['tab' => 'inquiries'])) ?>">← Back to guest inquiries</a></p>
<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="hr-card-title"><span>Inquiry <?= hr_e($inquiry['ref_no']) ?> <?= hr_badge($inquiry['status']) ?></span><small><?= hr_e($inquiry['source']) ?></small></div>
      <dl class="hr-kv">
        <dt>Guest</dt><dd><?= hr_e($inquiry['guest_name']) ?><br><small class="hr-muted"><?= hr_e(implode(' · ', array_filter([$inquiry['email'], $inquiry['phone']]))) ?></small></dd>
        <dt>Lost</dt><dd><strong><?= hr_e($inquiry['category'] ?? 'Not sure') ?></strong><br><?= hr_e($inquiry['description']) ?></dd>
        <dt>Where / when</dt><dd><?= hr_e($inquiry['lost_place'] ?? '—') ?> · <?= hr_date($inquiry['lost_on']) ?></dd>
        <dt>Filed</dt><dd><?= hr_datetime($inquiry['created_at']) ?></dd>
        <?php if ($inquiry['tag_no']): ?><dt>Item</dt><dd><a class="hr-link" href="<?= hr_e($open(['item' => $inquiry['item_id']])) ?>"><?= hr_e($inquiry['tag_no']) ?></a></dd><?php endif; ?>
        <?php if ($inquiry['close_note']): ?><dt>Closed</dt><dd><?= hr_e($inquiry['close_note']) ?></dd><?php endif; ?>
      </dl>
    </section>
    <?php if ($inquiry['status'] === 'Open'): ?>
    <section class="hr-card">
      <div class="hr-card-title">Found items that may be theirs</div>
      <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Tag</th><th>Item</th><th>Found</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($suggestions as $i): ?>
        <tr><td data-label="Tag"><a class="hr-link" href="<?= hr_e($open(['item' => $i['item_id']])) ?>"><?= hr_e($i['tag_no']) ?></a></td><td data-label="Item"><?= $itemCell($i) ?></td>
          <td data-label="Found"><?= hr_e($place($i)) ?><br><small class="hr-muted"><?= hr_datetime($i['found_at']) ?></small></td><td data-label="Status"><?= hr_badge($i['status']) ?></td>
          <td data-label=""><?php if ($i['status'] === 'In storage'): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><?= $hidden(['action' => 'match', 'item_id' => $i['item_id'], 'inquiry_id' => $inquiry['inquiry_id']]) ?>
            <button class="ui-action ui-action-approve" type="submit" data-ui-confirm="Match <?= hr_e($i['tag_no']) ?> to <?= hr_e($inquiry['guest_name']) ?>? The guest gets a claim code." data-ui-confirm-accept="Match">Match</button></form>
            <?php else: ?><small class="hr-muted">Receive it first</small><?php endif; ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$suggestions) {
          echo hr_empty(5, 'No found item looks like this yet. New items are checked against open inquiries when they are logged.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>
  <?php if ($inquiry['status'] === 'Open'): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Not found</div>
    <p class="hr-muted"><small>Close the inquiry when the item cannot be found. The guest is told by email.</small></p>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><?= $hidden(['action' => 'inquiry_close', 'inquiry_id' => $inquiry['inquiry_id']]) ?>
      <label class="hr-field"><span>Note (optional)</span><input name="note" maxlength="255"></label>
      <button class="ui-button ui-button-secondary" type="submit" data-ui-confirm="Close <?= hr_e($inquiry['ref_no']) ?> as not found?" data-ui-confirm-accept="Close">Close as not found</button></form>
  </aside>
  <?php endif; ?>
</div>

<?php else: /* ================= Lists (the tabs are in the page header, core1_lostfound) ================= */ ?>

<?php if ($tab === 'storage'): ?>
  <div class="hr-grid hr-grid-4" style="margin-bottom:16px">
    <?= erp_stat('To receive', (string) $counts['to_receive'], 'Logged, not yet at the desk') ?>
    <?= erp_stat('In storage', (string) $counts['stored'], $counts['matched'] . ' matched to an owner') ?>
    <?= erp_stat('Open inquiries', (string) $counts['inquiries'], 'Guests looking for an item') ?>
    <?= erp_stat('Hold ends soon', (string) $counts['expiring'], 'Within 14 days') ?>
  </div>
  <section class="hr-card">
    <div class="hr-card-title">Found items with the hotel</div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Tag</th><th>Item</th><th>Found</th><th>Status</th><th>Kept at</th><th>Kept until</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $i): ?>
      <tr><td data-label="Tag"><strong><?= hr_e($i['tag_no']) ?></strong></td><td data-label="Item"><?= $itemCell($i) ?></td>
        <td data-label="Found"><?= hr_e($place($i)) ?><br><small class="hr-muted"><?= hr_datetime($i['found_at']) ?></small></td>
        <td data-label="Status"><?= hr_badge($i['status']) ?><?= $i['owner_name'] ? '<br><small class="hr-muted">' . hr_e($i['owner_name']) . '</small>' : '' ?></td>
        <td data-label="Kept at"><?= hr_e($i['storage_location'] ?? '—') ?></td>
        <td data-label="Kept until" data-order="<?= hr_e($i['hold_until'] ?? '9999') ?>"><?= hr_date($i['hold_until']) ?></td>
        <td data-label=""><a class="ui-action" href="<?= hr_e($open(['item' => $i['item_id']])) ?>"><?= $i['status'] === 'Reported' ? 'Receive' : 'Open' ?></a></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows) {
        echo hr_empty(7, 'No found items with the hotel right now.');
    } ?>
    </tbody></table></div>
  </section>

<?php elseif ($tab === 'inquiries'): ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title">Guests looking for an item</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Ref</th><th>Guest</th><th>Lost</th><th>When</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($rows as $q): ?>
        <tr><td data-label="Ref"><strong><?= hr_e($q['ref_no']) ?></strong><br><small class="hr-muted"><?= hr_e($q['source']) ?></small></td>
          <td data-label="Guest"><?= hr_e($q['guest_name']) ?><br><small class="hr-muted"><?= hr_e($q['email'] ?? $q['phone'] ?? '') ?></small></td>
          <td data-label="Lost"><?= hr_e($q['category'] ?? '') ?><br><small class="hr-muted"><?= hr_e(mb_strimwidth($q['description'], 0, 80, '…')) ?></small></td>
          <td data-label="When" data-order="<?= hr_e($q['lost_on'] ?? '') ?>"><?= hr_date($q['lost_on']) ?></td>
          <td data-label="Status"><?= hr_badge($q['status']) ?><?= $q['tag_no'] ? '<br><small class="hr-muted">' . hr_e($q['tag_no']) . '</small>' : '' ?></td>
          <td data-label=""><a class="ui-action" href="<?= hr_e($q['status'] === 'Matched' && $q['item_id'] ? $open(['item' => $q['item_id']]) : $open(['inquiry' => $q['inquiry_id']])) ?>"><?= $q['status'] === 'Matched' ? 'Release' : 'Find' ?></a></td></tr>
      <?php endforeach; ?>
      <?php if (!$rows) {
          echo hr_empty(6, 'No open inquiries.');
      } ?>
      </tbody></table></div>
    </section>
    <aside class="hr-card">
      <div class="hr-card-title">A guest lost something</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><?= $hidden(['action' => 'inquiry_create', 'tab' => 'inquiries']) ?>
        <label class="hr-field"><span>How they asked</span><select name="source"><?= hr_options(LostFoundService::INQUIRY_SOURCES, 'Front desk') ?></select></label>
        <label class="hr-field"><span>Guest name</span><input name="guest_name" maxlength="128" required></label>
        <label class="hr-field"><span>Email</span><input name="email" type="email" maxlength="128"></label>
        <label class="hr-field"><span>Phone</span><input name="phone" maxlength="40" inputmode="tel"></label>
        <label class="hr-field"><span>Booking no. (optional)</span><input name="res_no" maxlength="20"></label>
        <label class="hr-field"><span>Kind of item<?= $manageCategories ?></span><select name="category"><?= hr_options($categories, null, true, 'Not sure') ?></select></label>
        <label class="hr-field"><span>Describe it</span><textarea name="description" rows="2" maxlength="500" required placeholder="Black leather wallet with a blue card"></textarea></label>
        <label class="hr-field"><span>Where they think they lost it</span><input name="lost_place" maxlength="160" placeholder="Room 305, pool, restaurant"></label>
        <label class="hr-field"><span>Day lost</span><input name="lost_on" type="date" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label>
        <button class="ui-button ui-button-primary" type="submit">Save and look for it</button></form>
    </aside>
  </div>

<?php elseif ($tab === 'disposal'): ?>
  <section class="hr-card">
    <div class="hr-card-title">Unclaimed items to decide <small>Approve the method with a witness, or keep 30 more days</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Tag</th><th>Item</th><th>Found</th><th>Why</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $i): ?>
      <tr><td data-label="Tag"><strong><?= hr_e($i['tag_no']) ?></strong></td><td data-label="Item"><?= $itemCell($i) ?></td>
        <td data-label="Found"><?= hr_date($i['found_at']) ?></td><td data-label="Why"><?= hr_e($i['disposal_reason'] ?? '') ?></td>
        <td data-label=""><a class="ui-action" href="<?= hr_e($open(['item' => $i['item_id']])) ?>">Decide</a></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows) {
        echo hr_empty(5, 'Nothing waiting for disposal.');
    } ?>
    </tbody></table></div>
  </section>

<?php elseif ($tab === 'history'): ?>
  <section class="hr-card">
    <div class="hr-card-title">Returned and disposed items <small>Last 2 years</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Tag</th><th>Item</th><th>Found</th><th>Status</th><th>To</th><th>Date</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $i): ?>
      <tr><td data-label="Tag"><?= hr_e($i['tag_no']) ?></td><td data-label="Item"><?= $itemCell($i) ?></td><td data-label="Found"><?= hr_date($i['found_at']) ?></td>
        <td data-label="Status"><?= hr_badge($i['status']) ?></td><td data-label="To"><?= hr_e($i['status'] === 'Disposed' ? $i['disposal_method'] : $i['claimant_name']) ?></td>
        <td data-label="Date" data-order="<?= hr_e($i['released_at'] ?? $i['disposed_at'] ?? '') ?>"><?= hr_date($i['released_at'] ?? $i['disposed_at']) ?></td>
        <td data-label=""><a class="ui-action" href="<?= hr_e($open(['item' => $i['item_id']])) ?>">Open</a></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows) {
        echo hr_empty(7, 'No returned or disposed items yet.');
    } ?>
    </tbody></table></div>
  </section>
  <section class="hr-card">
    <div class="hr-card-title">Inquiries closed as not found</div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Ref</th><th>Guest</th><th>Lost</th><th>Closed</th></tr></thead><tbody>
    <?php foreach ($closedInquiries as $q): ?>
      <tr><td data-label="Ref"><a class="hr-link" href="<?= hr_e($open(['inquiry' => $q['inquiry_id']])) ?>"><?= hr_e($q['ref_no']) ?></a></td><td data-label="Guest"><?= hr_e($q['guest_name']) ?></td>
        <td data-label="Lost"><?= hr_e(mb_strimwidth($q['description'], 0, 80, '…')) ?></td><td data-label="Closed"><?= hr_date($q['closed_at']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$closedInquiries) {
        echo hr_empty(4, 'None.');
    } ?>
    </tbody></table></div>
  </section>

<?php elseif ($tab === 'mine'): ?>
  <section class="hr-card">
    <div class="hr-card-title"><span>Items I found</span><a class="ui-button ui-button-primary" href="<?= hr_e($open(['tab' => 'report'])) ?>">Report a found item</a></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Tag</th><th>Item</th><th>Found</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $i): ?>
      <tr><td data-label="Tag"><strong><?= hr_e($i['tag_no']) ?></strong></td><td data-label="Item"><?= $itemCell($i) ?></td>
        <td data-label="Found"><?= hr_e($place($i)) ?><br><small class="hr-muted"><?= hr_datetime($i['found_at']) ?></small></td>
        <td data-label="Status"><?= hr_badge($i['status']) ?><?= $i['status'] === 'Reported' ? '<br><small class="hr-muted">Bring it to the desk</small>' : '' ?></td>
        <td data-label=""><a class="ui-action" href="<?= hr_e($open(['item' => $i['item_id']])) ?>">Open</a></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows) {
        echo hr_empty(5, 'You have not reported a found item.');
    } ?>
    </tbody></table></div>
  </section>

<?php elseif ($tab === 'report'): ?>
  <div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Report a found item</div>
    <form method="post" class="hr-form" enctype="multipart/form-data" data-lf-report><?= hr_csrf_field() ?><?= $hidden(['action' => 'report', 'tab' => 'report']) ?>
      <label class="hr-field"><span>Kind of item<?= $manageCategories ?></span><select name="category" required><?= hr_options($categories, $form['category'], true, 'Choose…') ?></select></label>
      <label class="hr-field"><span>Describe it</span><textarea name="description" rows="2" maxlength="500" required placeholder="Colour, brand, what is inside. Do not open wallets or bags alone."><?= hr_e($form['description']) ?></textarea></label>
      <label class="hr-field"><span>Found in</span><select name="found_area" data-lf-area><?= hr_options_map(['Room' => 'A guest room', 'Restaurant' => 'Restaurant or bar', 'Other' => 'Somewhere else'], $form['found_area']) ?></select></label>
      <label class="hr-field" data-lf-when="Room"><span>Room</span><select name="room_id"><?= hr_options_map($rooms, $form['room_id'], true, 'Select room…') ?></select></label>
      <label class="hr-field" data-lf-when="Restaurant"><span>Restaurant or bar</span><select name="outlet_id"><?= hr_options_map($outlets, $form['outlet_id'], true, 'Select…') ?></select></label>
      <label class="hr-field"><span>Exact place <small class="hr-muted" data-lf-when="Room Restaurant">(optional)</small></span><input name="found_place" maxlength="160" value="<?= hr_e($form['found_place']) ?>" placeholder="Under the bed, table 4, lobby sofa, pool"></label>
      <label class="hr-field"><span>When</span><input type="datetime-local" name="found_at" max="<?= date('Y-m-d\TH:i') ?>" value="<?= hr_e($form['found_at']) ?>" required></label>
      <?php if ($canManage): ?>
        <label class="hr-field"><span>Found by (if not you)</span><select name="found_by_employee_id"><?= hr_employee_options(null, $form['found_by_employee_id']) ?></select></label>
      <?php endif; ?>
      <label class="hr-field"><span>Photo (optional)</span><input type="file" name="photo" accept=".jpg,.jpeg,.png" capture="environment"></label>
      <label class="hr-field"><span>Notes (optional)</span><input name="notes" maxlength="500" value="<?= hr_e($form['notes']) ?>"></label>
      <button class="ui-button ui-button-primary" type="submit">Log the item</button></form>
  </section>
  <aside class="hr-card">
    <div class="hr-card-title">How it works</div>
    <ol class="hr-muted" style="padding-left:18px;line-height:1.7">
      <li>Log the item here. You get a tag number.</li>
      <li>Write the tag number on a tag and attach it to the item.</li>
      <li>Bring it to the Lost &amp; Found desk (Housekeeping office). Cash and valuables right away.</li>
      <li>The desk finds the owner. You are told when it is returned.</li>
    </ol>
    <p class="hr-muted"><small>Items nobody claims are kept <?= $holdDays ?> days (food and drinks: 1 day).</small></p>
  </aside>
  </div>
<?php endif; ?>
<?php endif; ?>

<script>
(function () {
  // Show only the fields for the chosen place (report form) or release method (release form).
  function bind(form, selectAttr) {
    if (!form) return;
    var select = form.querySelector('[' + selectAttr + ']');
    var sync = function () {
      form.querySelectorAll('[data-lf-when]').forEach(function (el) {
        el.hidden = el.getAttribute('data-lf-when').split(' ').indexOf(select.value) === -1;
      });
    };
    select.addEventListener('change', sync);
    sync();
  }
  bind(document.querySelector('[data-lf-report]'), 'data-lf-area');
  bind(document.querySelector('[data-lf-release]'), 'data-lf-method');
})();
</script>
<?php hr_shell_close(); ?>
</div>
</body>
</html>
