<?php
/**
 * CORE2 Banquets and events (weddings, birthdays, debuts, corporate events, seminars).
 *   banquet.manage
 * Inquiry → Confirmed: books the hall in ADM Facilities (the same booking list staff use, so a hall is never
 * double-booked). Deposit: a FIN official receipt held in 2300 Guest deposits. Completed: a FIN invoice for the
 * final headcount (Dr 1110, Cr 4200 Banquet revenue + 2200 VAT), with the deposit applied (Dr 2300, Cr 1110).
 * Cancelled: the hall is released; the deposit is refunded or kept as a fee (Cr 4900).
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/core2.php';
hr_require('banquet.manage');

$me = hr_me();

function evt_load(string $id): ?array
{
    return hr_one('SELECT e.*, c.name AS customer, c.code AS customer_code, f.name AS hall, f.capacity, i.invoice_no, i.status AS invoice_status, i.total - i.paid_amount AS invoice_balance
                     FROM rest_events e JOIN fin_customers c ON c.customer_id = e.customer_id JOIN facilities f ON f.facility_id = e.facility_id
                     LEFT JOIN fin_invoices i ON i.invoice_id = e.invoice_id WHERE e.event_id = ?', [$id]);
}

/** Validated event fields from the form. */
function evt_fields(): array
{
    $hall = hr_one("SELECT * FROM facilities WHERE facility_id = ? AND type = 'Hall' AND is_active = 1", [hr_in('facility_id')]);
    $date = hr_date_in('event_date');
    $start = preg_match('/^\d{2}:\d{2}$/', hr_in('start_time')) ? hr_in('start_time') : null;
    $end = preg_match('/^\d{2}:\d{2}$/', hr_in('end_time')) ? hr_in('end_time') : null;
    $pax = max(1, (int) hr_in('pax', '1'));
    $name = mb_substr(hr_in('event_name'), 0, 160);
    $eventType = hr_in('event_type');
    $oldEventType = hr_in('event_id') !== '' ? hr_val('SELECT event_type FROM rest_events WHERE event_id = ?', [hr_in('event_id')]) : null;
    if (!$hall || !$date || !$start || !$end || $end <= $start || $name === '') {
        throw new RuntimeException('Enter the event name, the hall, the date and a start time before the end time.');
    }
    if (!hr_configurable_type_is_active('banquet_event_type', $eventType) && ($oldEventType === null || $eventType !== $oldEventType)) {
        throw new RuntimeException('Choose an active banquet event type.');
    }
    if ($hall['capacity'] && $pax > (int) $hall['capacity']) {
        throw new RuntimeException($hall['name'] . ' holds up to ' . (int) $hall['capacity'] . ' guests.');
    }
    $pph = fin_round(max(0, hr_num('price_per_head')));
    $other = fin_round(max(0, hr_num('other_charges')));
    $serviceCharge = sc_applies_to_banquets() ? sc_amount($pax * $pph + $other) : 0.0;
    $total = fin_round($pax * $pph + $other + $serviceCharge);
    return ['facility_id' => $hall['facility_id'], 'hall' => $hall['name'], 'event_date' => $date, 'start_time' => $start . ':00', 'end_time' => $end . ':00', 'pax' => $pax,
        'event_name' => $name, 'event_type' => $eventType, 'package' => mb_substr(hr_in('package'), 0, 255) ?: null,
        'price_per_head' => $pph, 'other_charges' => $other, 'service_charge' => $serviceCharge, 'total' => $total,
        'deposit_required' => hr_in('deposit_required') !== '' ? fin_round(max(0, hr_num('deposit_required'))) : fin_round($total * 0.5)];
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = [];
    try {
        if ($action === 'create') {
            $f = evt_fields();
            if ($f['event_date'] < date('Y-m-d')) {
                throw new RuntimeException('The event date is in the past.');
            }
            $id = hr_uuid();
            $no = erp_tx(static function () use ($f, $id, $me) {
                $customerId = hr_in('customer_id');
                if ($customerId === '' || !hr_val('SELECT 1 FROM fin_customers WHERE customer_id = ?', [$customerId])) {
                    $cname = mb_substr(hr_in('new_customer'), 0, 160);
                    if ($cname === '') {
                        throw new RuntimeException('Choose the customer or type the name of a new one.');
                    }
                    $customerId = (string) (hr_val('SELECT customer_id FROM fin_customers WHERE name = ?', [$cname]) ?: '');
                    if ($customerId === '') {
                        $customerId = hr_uuid();
                        hr_exec(
                            'INSERT INTO fin_customers (customer_id, code, name, type, contact_person, email, phone, terms_days) VALUES (?, ?, ?, ?, ?, ?, ?, 0)',
                            [$customerId, erp_next_no('CUS'), $cname, hr_configurable_type_behavior('banquet_event_type', $f['event_type']) === 'Corporate' ? 'Corporate' : 'Individual',
                             mb_substr(hr_in('contact_name'), 0, 128) ?: null, filter_var(hr_in('contact_email'), FILTER_VALIDATE_EMAIL) ?: null, mb_substr(hr_in('contact_phone'), 0, 40) ?: null]
                        );
                    }
                }
                $no = erp_next_no('EVT');
                hr_exec(
                    'INSERT INTO rest_events (event_id, event_no, customer_id, contact_name, contact_phone, event_name, event_type, event_date, start_time, end_time, facility_id, pax, package,
                                                  price_per_head, other_charges, service_charge, total, deposit_required, coordinator_id, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, $no, $customerId, mb_substr(hr_in('contact_name'), 0, 120) ?: null, mb_substr(hr_in('contact_phone'), 0, 40) ?: null, $f['event_name'], $f['event_type'], $f['event_date'],
                     $f['start_time'], $f['end_time'], $f['facility_id'], $f['pax'], $f['package'], $f['price_per_head'], $f['other_charges'], $f['service_charge'], $f['total'], $f['deposit_required'],
                     $me['employee_id'], mb_substr(hr_in('notes'), 0, 5000) ?: null, $me['user_id']]
                );
                return $no;
            });
            $clash = rest_hall_clash($f['facility_id'], $f['event_date'] . ' ' . $f['start_time'], $f['event_date'] . ' ' . $f['end_time']);
            hr_flash('success', "$no saved as an inquiry (" . hr_money($f['total']) . '). Confirm it to book ' . $f['hall'] . '.');
            if ($clash) {
                hr_flash('warning', $f['hall'] . ' is already booked then: ' . $clash['purpose'] . '. Change the time or hall before confirming.');
            }
            $back = ['id' => $id];
        } else {
            $evt = evt_load(hr_in('event_id'));
            if (!$evt) {
                throw new RuntimeException('Event not found.');
            }
            $back = ['id' => $evt['event_id']];
            $start = $evt['event_date'] . ' ' . $evt['start_time'];
            $end = $evt['event_date'] . ' ' . $evt['end_time'];
            switch ($action) {
                case 'update':
                    if (!in_array($evt['status'], ['Inquiry', 'Confirmed'], true)) {
                        throw new RuntimeException('Only an open event can be changed.');
                    }
                    $f = evt_fields();
                    $fStart = $f['event_date'] . ' ' . $f['start_time'];
                    $fEnd = $f['event_date'] . ' ' . $f['end_time'];
                    if ($evt['status'] === 'Confirmed' && ($clash = rest_hall_clash($f['facility_id'], $fStart, $fEnd, $evt['facility_reservation_id']))) {
                        throw new RuntimeException($f['hall'] . ' is booked then: ' . $clash['purpose'] . '.');
                    }
                    erp_tx(static function () use ($evt, $f, $fStart, $fEnd) {
                        hr_exec(
                            'UPDATE rest_events SET event_name = ?, event_type = ?, event_date = ?, start_time = ?, end_time = ?, facility_id = ?, pax = ?, package = ?, price_per_head = ?,
                                        other_charges = ?, service_charge = ?, total = ?, deposit_required = ? WHERE event_id = ?',
                            [$f['event_name'], $f['event_type'], $f['event_date'], $f['start_time'], $f['end_time'], $f['facility_id'], $f['pax'], $f['package'], $f['price_per_head'],
                             $f['other_charges'], $f['service_charge'], $f['total'], $f['deposit_required'], $evt['event_id']]
                        );
                        if ($evt['facility_reservation_id']) {
                            hr_exec(
                                'UPDATE facility_reservations SET facility_id = ?, start_at = ?, end_at = ?, attendees = ?, purpose = ? WHERE reservation_id = ?',
                                [$f['facility_id'], $fStart, $fEnd, $f['pax'], mb_substr('Banquet ' . $evt['event_no'] . ': ' . $f['event_name'], 0, 255), $evt['facility_reservation_id']]
                            );
                        }
                    });
                    hr_flash('success', 'Event updated: ' . hr_money($f['total']) . '.');
                    break;
                case 'confirm':
                    if ($evt['status'] !== 'Inquiry') {
                        throw new RuntimeException('Only an inquiry can be confirmed.');
                    }
                    if ($clash = rest_hall_clash($evt['facility_id'], $start, $end)) {
                        throw new RuntimeException($evt['hall'] . ' is booked then: ' . $clash['purpose'] . ' (' . date('g:i A', strtotime($clash['start_at'])) . '–' . date('g:i A', strtotime($clash['end_at'])) . ').');
                    }
                    if (!$me['employee_id']) {
                        throw new RuntimeException('Your account needs an employee record to book the hall.');
                    }
                    erp_tx(static function () use ($evt, $start, $end, $me) {
                        $reservationId = hr_uuid();
                        hr_exec(
                            "INSERT INTO facility_reservations (reservation_id, facility_id, employee_id, purpose, start_at, end_at, attendees, status, requested_by, reviewed_by, reviewed_at)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, 'Approved', ?, ?, NOW())",
                            [$reservationId, $evt['facility_id'], $me['employee_id'], mb_substr('Banquet ' . $evt['event_no'] . ': ' . $evt['event_name'], 0, 255), $start, $end, $evt['pax'], $me['user_id'], $me['user_id']]
                        );
                        hr_exec("UPDATE rest_events SET status = 'Confirmed', facility_reservation_id = ? WHERE event_id = ?", [$reservationId, $evt['event_id']]);
                    });
                    hr_notify_permission(
                        'facility.manage',
                        null,
                        'facility_reservations',
                        $evt['event_id'],
                        $evt['hall'] . ' booked for a banquet',
                        $evt['event_no'] . ' ' . $evt['event_name'] . ' on ' . hr_date($evt['event_date']) . ', ' . (int) $evt['pax'] . ' guests.'
                    );
                    hr_audit('core2.event.confirm', ['event_no' => $evt['event_no'], 'hall' => $evt['hall']]);
                    hr_flash('success', $evt['event_no'] . ' confirmed and ' . $evt['hall'] . ' is booked in ADM Facilities.');
                    break;
                case 'deposit':
                    $amount = fin_round(erp_number(hr_in('amount')));
                    $method = in_array(hr_in('method'), ['Cash', 'Check', 'Bank transfer', 'Card', 'E-wallet'], true) ? hr_in('method') : 'Cash';
                    $cash = hr_in('cash_account') ?: ($method === 'Cash' ? '1000' : '1010');
                    if (!in_array($evt['status'], ['Inquiry', 'Confirmed'], true) || $amount <= 0) {
                        throw new RuntimeException('Enter the deposit received.');
                    }
                    if (!fin_is_cash_account($cash)) {
                        throw new RuntimeException('Choose the cash or bank account.');
                    }
                    if ($method !== 'Cash' && hr_in('reference') === '') {
                        throw new RuntimeException('Enter the check, transfer or card reference.');
                    }
                    $receipt = erp_tx(static function () use ($evt, $amount, $method, $cash, $me) {
                        $collectionId = hr_uuid();
                        $receipt = erp_next_no('OR');
                        hr_exec(
                            'INSERT INTO fin_collections (collection_id, receipt_no, customer_id, received_date, amount, method, reference_no, deposit_account, notes, received_by) VALUES (?, ?, ?, CURDATE(), ?, ?, ?, ?, ?, ?)',
                            [$collectionId, $receipt, $evt['customer_id'], $amount, $method, mb_substr(hr_in('reference'), 0, 64) ?: null, $cash, 'Deposit ' . $evt['event_no'], $me['user_id']]
                        );
                        fin_post(
                            'Collection',
                            $collectionId,
                            date('Y-m-d'),
                            "$receipt deposit for " . $evt['event_no'] . ' ' . $evt['event_name'],
                            [fin_dr($cash, $amount, null, $method), fin_cr('2300', $amount, null, $evt['customer'])],
                            'Posted',
                            $me['user_id']
                        );
                        hr_exec('UPDATE rest_events SET deposit_paid = deposit_paid + ? WHERE event_id = ?', [$amount, $evt['event_id']]);
                        return $receipt;
                    });
                    hr_audit('core2.event.deposit', ['event_no' => $evt['event_no'], 'amount' => $amount, 'receipt' => $receipt]);
                    hr_flash('success', "Official receipt $receipt: deposit of " . hr_money($amount) . ' (held in 2300 until the event is billed).');
                    break;
                case 'complete':
                    if ($evt['status'] !== 'Confirmed' || $evt['event_date'] > date('Y-m-d')) {
                        throw new RuntimeException('Bill a confirmed event on or after its date.');
                    }
                    $pax = max(1, (int) hr_in('final_pax', (string) $evt['pax']));
                    $other = fin_round(max(0, hr_num('final_other', (float) $evt['other_charges'])));
                    // Service charge (RA 11360): the staff's money, credited to 2170 and shared by payroll.
                    $serviceCharge = sc_applies_to_banquets() ? sc_amount($pax * (float) $evt['price_per_head'] + $other) : 0.0;
                    $total = fin_round($pax * (float) $evt['price_per_head'] + $other + $serviceCharge);
                    $invoiceNo = erp_tx(static function () use ($evt, $pax, $other, $total, $serviceCharge, $me) {
                        $invoiceId = hr_uuid();
                        $invoiceNo = erp_next_no('SI');
                        $dept = rest_banquet_department();
                        [$scNet, $scVat] = fin_vat_split($serviceCharge);
                        [$net, $vat] = fin_vat_split($total - $serviceCharge);
                        $package = fin_round($pax * (float) $evt['price_per_head']);
                        [$packageNet] = fin_vat_split($package);
                        hr_exec(
                            "INSERT INTO fin_invoices (invoice_id, invoice_no, customer_id, invoice_date, due_date, description, source, source_id, net_amount, vat_amount, total, created_by)
                                 VALUES (?, ?, ?, CURDATE(), CURDATE(), ?, 'Banquet', ?, ?, ?, ?, ?)",
                            [$invoiceId, $invoiceNo, $evt['customer_id'], $evt['event_no'] . ' ' . $evt['event_name'] . ' (' . hr_date($evt['event_date']) . ')', $evt['event_id'], fin_round($net + $scNet), fin_round($vat + $scVat), $total, $me['user_id']]
                        );
                        hr_exec(
                            'INSERT INTO fin_invoice_lines (line_id, invoice_id, description, account_code, department_id, amount) VALUES (?, ?, ?, ?, ?, ?)',
                            [hr_uuid(), $invoiceId, "Banquet package: $pax guests × " . hr_money($evt['price_per_head']), '4200', $dept, $packageNet]
                        );
                        if ($other > 0) {
                            hr_exec(
                                'INSERT INTO fin_invoice_lines (line_id, invoice_id, description, account_code, department_id, amount) VALUES (?, ?, ?, ?, ?, ?)',
                                [hr_uuid(), $invoiceId, 'Other charges (hall setup, extras)', '4200', $dept, fin_round($net - $packageNet)]
                            );
                        }
                        if ($scNet > 0) {
                            hr_exec(
                                'INSERT INTO fin_invoice_lines (line_id, invoice_id, description, account_code, department_id, amount) VALUES (?, ?, ?, ?, ?, ?)',
                                [hr_uuid(), $invoiceId, 'Service charge ' . rtrim(rtrim(number_format(sc_rate() * 100, 2), '0'), '.') . '% (for staff, RA 11360)', '2170', null, $scNet]
                            );
                        }
                        fin_post(
                            'Sales invoice',
                            $invoiceId,
                            date('Y-m-d'),
                            "$invoiceNo banquet " . $evt['event_no'] . ' to ' . $evt['customer'],
                            [fin_dr('1110', $total, null, $evt['customer']), fin_cr('4200', $net, $dept, $evt['event_name']), fin_cr('2170', $scNet, null, 'Service charge for staff (RA 11360)'),
                             fin_cr('2200', $vat + $scVat, null, 'Output VAT')],
                            'Posted',
                            $me['user_id']
                        );
                        $applied = min((float) $evt['deposit_paid'], $total);
                        if ($applied > 0) {
                            fin_post(
                                'Deposit applied',
                                $evt['event_id'],
                                date('Y-m-d'),
                                $evt['event_no'] . ': deposit applied to ' . $invoiceNo,
                                [fin_dr('2300', $applied), fin_cr('1110', $applied, null, $evt['customer'])],
                                'Posted',
                                $me['user_id']
                            );
                            hr_exec("UPDATE fin_invoices SET paid_amount = ?, status = IF(? + 0.004 >= total, 'Paid', 'Partially paid') WHERE invoice_id = ?", [$applied, $applied, $invoiceId]);
                        }
                        hr_exec(
                            "UPDATE rest_events SET status = 'Completed', pax = ?, other_charges = ?, service_charge = ?, service_charge_net = ?, total = ?, invoice_id = ? WHERE event_id = ?",
                            [$pax, $other, $serviceCharge, $scNet, $total, $invoiceId, $evt['event_id']]
                        );
                        return $invoiceNo;
                    });
                    hr_audit('core2.event.complete', ['event_no' => $evt['event_no'], 'invoice_no' => $invoiceNo, 'total' => $total]);
                    hr_flash('success', "Billed as FIN invoice $invoiceNo: " . hr_money($total) . ', less the deposit of ' . hr_money(min((float) $evt['deposit_paid'], $total)) . '.');
                    if ((float) $evt['deposit_paid'] > $total) {
                        hr_flash('warning', 'The deposit is more than the final bill. Refund the difference of ' . hr_money((float) $evt['deposit_paid'] - $total) . ' from FIN.');
                    }
                    break;
                case 'cancel':
                    $reason = mb_substr(hr_in('reason'), 0, 255);
                    if (!in_array($evt['status'], ['Inquiry', 'Confirmed'], true) || $reason === '') {
                        throw new RuntimeException('Write why the event is cancelled.');
                    }
                    $keep = hr_in('deposit') !== 'refund';
                    erp_tx(static function () use ($evt, $keep, $reason, $me) {
                        if ($evt['facility_reservation_id']) {
                            hr_exec("UPDATE facility_reservations SET status = 'Cancelled', review_note = ? WHERE reservation_id = ?", ['Banquet cancelled: ' . $reason, $evt['facility_reservation_id']]);
                        }
                        $held = (float) $evt['deposit_paid'];
                        if ($held > 0) {
                            fin_post(
                                $keep ? 'Cancellation fee' : 'Refund',
                                $evt['event_id'],
                                date('Y-m-d'),
                                $evt['event_no'] . ($keep ? ': deposit kept as cancellation fee' : ': deposit refunded'),
                                [fin_dr('2300', $held), $keep ? fin_cr('4900', $held, rest_banquet_department(), 'Cancellation fee') : fin_cr(hr_in('cash_account') ?: '1010', $held, null, 'Refund')],
                                'Posted',
                                $me['user_id']
                            );
                        }
                        hr_exec("UPDATE rest_events SET status = 'Cancelled', notes = CONCAT_WS('\n', notes, ?) WHERE event_id = ?", ['Cancelled: ' . $reason, $evt['event_id']]);
                    });
                    hr_audit('core2.event.cancel', ['event_no' => $evt['event_no'], 'deposit' => $evt['deposit_paid'], 'kept' => $keep]);
                    hr_flash('info', $evt['event_no'] . ' cancelled and the hall released.' . ((float) $evt['deposit_paid'] > 0 ? ($keep ? ' The deposit was kept as a fee.' : ' The deposit was refunded.') : ''));
                    break;
            }
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$view = hr_get('id') !== '' ? evt_load(hr_get('id')) : null;
$halls = array_column(hr_all("SELECT facility_id, CONCAT(name, IF(capacity IS NULL, '', CONCAT(' · ', capacity, ' guests'))) AS label FROM facilities WHERE type = 'Hall' AND is_active = 1 ORDER BY name"), 'label', 'facility_id');
$customers = array_column(hr_all('SELECT customer_id, name FROM fin_customers WHERE is_active = 1 ORDER BY name'), 'name', 'customer_id');
$tabs = ['upcoming' => ['Upcoming', (int) hr_val("SELECT COUNT(*) FROM rest_events WHERE status IN ('Inquiry', 'Confirmed') AND event_date >= CURDATE()")],
    'tobill' => ['To bill', (int) hr_val("SELECT COUNT(*) FROM rest_events WHERE status = 'Confirmed' AND event_date <= CURDATE()")],
    'all' => ['All events', null], 'new' => ['New event inquiry', null]];
$tab = erp_current_tab($tabs);
$form = static function (array $e = []) use ($halls) {
    ob_start(); ?>
    <label class="hr-field"><span>Event name</span><input name="event_name" required maxlength="160" value="<?= hr_e($e['event_name'] ?? '') ?>" placeholder="Santos–Reyes wedding reception"></label>
    <div class="hr-form-row">
      <label class="hr-field"><span>Type<?php if (hr_scope('banquet.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=banquet_event_type')) ?>">Manage types</a><?php endif; ?></span><select name="event_type"><?= hr_options(hr_configurable_type_values('banquet_event_type', (string) ($e['event_type'] ?? '')), $e['event_type'] ?? 'Wedding') ?></select></label>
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
        <div class="hr-alert hr-alert-info">Staffing: about <?= $staff ?> service staff (1 per <?= $perServer ?> guests). Fill the gap in the <a href="<?= hr_e(app_url('/staffing/planner.php?date=' . $view['event_date'] . '&area=fnb')) ?>">HR3 staffing planner</a>.
          Ingredients: request them with a <a href="<?= hr_e(app_url('/logistics/requests.php?new=1')) ?>">LOG1 purchase request</a>.</div>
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
