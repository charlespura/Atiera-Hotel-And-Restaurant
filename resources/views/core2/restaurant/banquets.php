<?php
/**
 * core2/restaurant/banquets.php, drawn by app/Http/Controllers/Core2/Restaurant/BanquetsController.php.
 *
 * Values from the controller: $customers, $halls, $tab, $tabs, $view.
 */

// The event form, for a new inquiry and for changes to an open event.
$form = static function (array $e = []) use ($halls) {
    ob_start(); ?>
    <label class="hr-field"><span>Event name</span><input name="event_name" required maxlength="160" value="<?= hr_e($e['event_name'] ?? '') ?>" placeholder="Santos–Reyes wedding reception"></label>
    <div class="hr-form-row">
      <label class="hr-field"><span>Type<?php if (hr_scope('banquet.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=banquet_event_type')) ?>">Manage types</a><?php endif; ?></span><select name="event_type"><?= hr_options(hr_configurable_type_values('banquet_event_type', (string) ($e['event_type'] ?? '')), $e['event_type'] ?? 'Wedding') ?></select></label>
      <label class="hr-field"><span>Guests</span><input type="number" name="pax" min="1" value="<?= hr_e($e['pax'] ?? '100') ?>"></label>
    </div>
    <label class="hr-field"><span>Hall (ADM Facilities)</span><select name="facility_id" required><?= hr_options_map($halls, $e['facility_id'] ?? null, true, 'Select hall…') ?></select></label>
    <div class="hr-form-row">
      <label class="hr-field"><span>Date</span><input type="date" name="event_date" required value="<?= hr_e($e['event_date'] ?? '') ?>"></label>
      <label class="hr-field"><span>From</span><input type="time" name="start_time" required value="<?= hr_e(substr((string) ($e['start_time'] ?? '17:00'), 0, 5)) ?>"></label>
      <label class="hr-field"><span>To</span><input type="time" name="end_time" required value="<?= hr_e(substr((string) ($e['end_time'] ?? '22:00'), 0, 5)) ?>"></label>
    </div>
    <label class="hr-field"><span>Package / menu</span><input name="package" maxlength="255" value="<?= hr_e($e['package'] ?? '') ?>" placeholder="Package B: 5-course plated, iced tea, cake"></label>
    <div class="hr-form-row">
      <label class="hr-field"><span>Price per guest (VAT incl.)</span><input type="number" name="price_per_head" min="0" step="0.01" value="<?= hr_e($e['price_per_head'] ?? '') ?>"></label>
      <label class="hr-field"><span>Other charges</span><input type="number" name="other_charges" min="0" step="0.01" value="<?= hr_e($e['other_charges'] ?? '0') ?>"></label>
    </div>
    <label class="hr-field"><span>Deposit asked (blank: 50%)</span><input type="number" name="deposit_required" min="0" step="0.01" value="<?= hr_e($e['deposit_required'] ?? '') ?>"></label>
    <?php return ob_get_clean();
};
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Banquets & Events | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Banquets & Events | ' . $tabs[$tab][0], 'core2_banquets'); ?>

<?php if ($view): $open = in_array($view['status'], ['Inquiry', 'Confirmed'], true);
    $perServer = max(1, (int) erp_amount_setting('staffing_guests_per_server', 15));
    $staff = (int) ceil((int) $view['pax'] / $perServer); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Banquets and events</a></p>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($view['event_no'] . ' · ' . $view['event_name']) ?> <?= hr_badge($view['status']) ?></span><small><?= hr_e($view['event_type']) ?></small></div>
      <dl class="hr-kv">
        <dt>Customer</dt><dd><?= hr_e($view['customer']) ?><?= $view['contact_name'] ? ' · ' . hr_e($view['contact_name']) : '' ?><?= $view['contact_phone'] ? ' · ' . hr_e($view['contact_phone']) : '' ?></dd>
        <dt>When</dt><dd><?= hr_date($view['event_date'], 'l, M j, Y') ?> · <?= date('g:i A', strtotime($view['start_time'])) ?>–<?= date('g:i A', strtotime($view['end_time'])) ?></dd>
        <dt>Hall</dt><dd><?= hr_e($view['hall']) ?> <?= $view['facility_reservation_id'] ? '· booked in ADM Facilities' : '· not booked yet' ?></dd>
        <dt>Guests</dt><dd><?= (int) $view['pax'] ?> · <?= hr_e($view['package'] ?? 'no package') ?></dd>
        <dt>Price</dt><dd><?= (int) $view['pax'] ?> × <?= hr_money($view['price_per_head']) ?> + <?= hr_money($view['other_charges']) ?><?= (float) $view['service_charge'] > 0 ? ' + service charge ' . hr_money($view['service_charge']) : '' ?> = <strong><?= hr_money($view['total']) ?></strong> (VAT included)</dd>
        <dt>Deposit</dt><dd><?= hr_money($view['deposit_paid']) ?> received of <?= hr_money($view['deposit_required']) ?></dd>
        <?php if ($view['invoice_no']): ?><dt>Invoice</dt><dd><a class="hr-link" href="<?= hr_e(erp_doc_url('fin_invoices', (string) $view['invoice_id'])) ?>"><?= hr_e($view['invoice_no']) ?></a> <?= hr_badge($view['invoice_status']) ?> · balance <?= hr_money($view['invoice_balance']) ?></dd><?php endif; ?>
        <?php if ($view['notes']): ?><dt>Notes</dt><dd><?= nl2br(hr_e($view['notes'])) ?></dd><?php endif; ?>
      </dl>
      <?php if ($open): ?>
        <div class="hr-alert hr-alert-info">Staffing: about <?= $staff ?> service staff (1 per <?= $perServer ?> guests). Fill the gap in the <a href="<?= hr_e(app_url('/hr3/staffing/planner.php?date=' . $view['event_date'] . '&area=fnb')) ?>">HR3 staffing planner</a>.
          Ingredients: request them with a <a href="<?= hr_e(app_url('/log1/logistics/requests.php?new=1')) ?>">LOG1 purchase request</a>.</div>
        <form method="post" class="hr-form" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="event_id" value="<?= hr_e($view['event_id']) ?>">
          <?= $form($view) ?><button class="ui-button ui-button-secondary" type="submit">Save changes</button></form>
      <?php endif; ?>
    </section>
    <aside class="hr-card">
      <?php if ($view['status'] === 'Inquiry'): ?>
        <div class="hr-card-title">Confirm</div><p class="hr-muted">Books <?= hr_e($view['hall']) ?> in ADM Facilities. Refused if the hall is taken.</p>
        <form method="post"><?= hr_csrf_field() ?><input type="hidden" name="action" value="confirm"><input type="hidden" name="event_id" value="<?= hr_e($view['event_id']) ?>"><button class="ui-button ui-button-primary" type="submit">Confirm and book the hall</button></form>
      <?php endif; ?>
      <?php if ($open): ?>
        <div class="hr-card-title" style="margin-top:16px">Deposit</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="deposit"><input type="hidden" name="event_id" value="<?= hr_e($view['event_id']) ?>">
          <div class="hr-form-row">
            <label class="hr-field"><span>Amount</span><input type="number" name="amount" min="0.01" step="0.01" value="<?= hr_e(number_format(max(0, (float) $view['deposit_required'] - (float) $view['deposit_paid']), 2, '.', '')) ?>"></label>
            <label class="hr-field"><span>Method</span><select name="method"><?= hr_options(['Bank transfer', 'Cash', 'Check', 'Card', 'E-wallet'], 'Bank transfer') ?></select></label>
          </div>
          <label class="hr-field"><span>Reference</span><input name="reference" maxlength="64"></label>
          <label class="hr-field"><span>Into</span><select name="cash_account"><?= fin_cash_account_options('1010') ?></select></label>
          <button class="ui-button ui-button-secondary" type="submit">Issue official receipt</button></form>
      <?php endif; ?>
      <?php if ($view['status'] === 'Confirmed' && $view['event_date'] <= date('Y-m-d')): ?>
        <div class="hr-card-title" style="margin-top:16px">Bill the event</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="complete"><input type="hidden" name="event_id" value="<?= hr_e($view['event_id']) ?>">
          <div class="hr-form-row">
            <label class="hr-field"><span>Final guest count</span><input type="number" name="final_pax" min="1" value="<?= (int) $view['pax'] ?>"></label>
            <label class="hr-field"><span>Other charges</span><input type="number" name="final_other" min="0" step="0.01" value="<?= hr_e($view['other_charges']) ?>"></label>
          </div>
          <button class="ui-button ui-button-primary" type="submit">Create FIN invoice</button></form>
      <?php endif; ?>
      <?php if ($open): ?>
        <div class="hr-card-title" style="margin-top:16px">Cancel</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="event_id" value="<?= hr_e($view['event_id']) ?>">
          <label class="hr-field"><span>Reason</span><input name="reason" maxlength="255" required></label>
          <?php if ((float) $view['deposit_paid'] > 0): ?><label class="hr-field"><span>Deposit of <?= hr_money($view['deposit_paid']) ?></span><select name="deposit"><?= hr_options_map(['keep' => 'Keep as cancellation fee', 'refund' => 'Refund'], 'keep') ?></select></label>
            <label class="hr-field"><span>Refund from</span><select name="cash_account"><?= fin_cash_account_options('1010') ?></select></label><?php endif; ?>
          <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Cancel <?= hr_e($view['event_no']) ?>?" data-ui-confirm-accept="Cancel event">Cancel event</button></form>
      <?php endif; ?>
    </aside>
  </div>

<?php elseif ($tab === 'new'): ?>
  <section class="hr-card">
    <div class="hr-card-title">New event inquiry</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
      <label class="hr-field"><span>Customer (FIN)</span><select name="customer_id"><?= hr_options_map($customers, null, true, 'New customer (type below)') ?></select></label>
      <label class="hr-field"><span>New customer name</span><input name="new_customer" maxlength="160" placeholder="Name of the person or company billed"></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Contact person</span><input name="contact_name" maxlength="120"></label>
        <label class="hr-field"><span>Phone</span><input name="contact_phone" maxlength="40"></label>
      </div>
      <label class="hr-field"><span>Email</span><input type="email" name="contact_email" maxlength="128"></label>
      <?= $form() ?>
      <label class="hr-field"><span>Notes</span><textarea name="notes" rows="2" maxlength="5000" placeholder="Theme, setup, AV needs, allergies"></textarea></label>
      <button class="ui-button ui-button-primary" type="submit">Save inquiry</button></form>
  </section>
<?php else:
    $where = match ($tab) {
        'tobill' => "e.status = 'Confirmed' AND e.event_date <= CURDATE()", 'all' => '1 = 1', default => "e.status IN ('Inquiry', 'Confirmed') AND e.event_date >= CURDATE()"
    };
    $events = hr_all("SELECT e.*, c.name AS customer, f.name AS hall FROM rest_events e JOIN fin_customers c ON c.customer_id = e.customer_id JOIN facilities f ON f.facility_id = e.facility_id
                       WHERE $where ORDER BY e.event_date" . ($tab === 'all' ? ' DESC' : '') . ''); ?>
  <section class="hr-card">
      <div class="hr-card-title">Banquets and events</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Event</th><th>When</th><th>Hall</th><th class="hr-num">Guests</th><th class="hr-num">Total</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($events as $e): ?><tr><td data-label="Event"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $e['event_id']])) ?>"><strong><?= hr_e($e['event_name']) ?></strong></a><br><small class="hr-muted"><?= hr_e($e['event_no'] . ' · ' . $e['customer']) ?></small></td>
        <td data-label="When"><?= hr_date($e['event_date'], 'D, M j') ?><br><small class="hr-muted"><?= date('g:i A', strtotime($e['start_time'])) ?>–<?= date('g:i A', strtotime($e['end_time'])) ?></small></td>
        <td data-label="Hall"><?= hr_e($e['hall']) ?></td><td data-label="Guests" class="hr-num"><?= (int) $e['pax'] ?></td><td data-label="Total" class="hr-num"><?= hr_money($e['total']) ?></td><td data-label="Status"><?= hr_badge($e['status']) ?></td></tr><?php endforeach; ?>
      <?php if (!$events) {
          echo hr_empty(6, 'No events here.');
      } ?>
      </tbody></table></div>
  </section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
