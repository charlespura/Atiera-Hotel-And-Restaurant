<?php

namespace Atiera\Core2\Restaurant;

use RuntimeException;

/**
 * CORE2 Banquets and events. Inquiry → Confirmed books the hall in ADM Facilities (never double-booked). A deposit
 * is a FIN official receipt held in 2300 Guest deposits. Completed: a FIN invoice for the final headcount
 * (Dr 1110, Cr 4200 Banquet revenue + 2170 service charge + 2200 VAT), with the deposit applied (Dr 2300, Cr 1110).
 * Cancelled: the hall is released; the deposit is refunded or kept as a fee (Cr 4900).
 * Form values ($in) are the trimmed strings the form posted.
 */
final class BanquetService
{
    public const DEPOSIT_METHODS = ['Cash', 'Check', 'Bank transfer', 'Card', 'E-wallet'];

    /** An event with its customer, hall and invoice. */
    public function find(string $eventId): ?array
    {
        return hr_one('SELECT e.*, c.name AS customer, c.code AS customer_code, f.name AS hall, f.capacity, i.invoice_no, i.status AS invoice_status, i.total - i.paid_amount AS invoice_balance
                         FROM rest_events e JOIN fin_customers c ON c.customer_id = e.customer_id JOIN facilities f ON f.facility_id = e.facility_id
                         LEFT JOIN fin_invoices i ON i.invoice_id = e.invoice_id WHERE e.event_id = ?', [$eventId]);
    }

    /** A posted number, or $default when it is not numeric (as hr_num). */
    private static function num(string $value, float $default = 0.0): float
    {
        return is_numeric($value) ? (float) $value : $default;
    }

    /**
     * Validated event fields ($in: event_id (when editing), event_name, event_type, facility_id, event_date, start_time,
     * end_time, pax, package, price_per_head, other_charges, deposit_required) with the service charge and total.
     */
    public function fields(array $in): array
    {
        $hall = hr_one("SELECT * FROM facilities WHERE facility_id = ? AND type = 'Hall' AND is_active = 1", [$in['facility_id']]);
        $parsed = \DateTime::createFromFormat('Y-m-d', $in['event_date']);
        $date = $parsed && $parsed->format('Y-m-d') === $in['event_date'] ? $in['event_date'] : null;
        $start = preg_match('/^\d{2}:\d{2}$/', $in['start_time']) ? $in['start_time'] : null;
        $end = preg_match('/^\d{2}:\d{2}$/', $in['end_time']) ? $in['end_time'] : null;
        $pax = max(1, (int) $in['pax']);
        $name = mb_substr($in['event_name'], 0, 160);
        $eventType = $in['event_type'];
        $oldEventType = $in['event_id'] !== '' ? hr_val('SELECT event_type FROM rest_events WHERE event_id = ?', [$in['event_id']]) : null;
        if (!$hall || !$date || !$start || !$end || $end <= $start || $name === '') {
            throw new RuntimeException('Enter the event name, the hall, the date and a start time before the end time.');
        }
        if (!hr_configurable_type_is_active('banquet_event_type', $eventType) && ($oldEventType === null || $eventType !== $oldEventType)) {
            throw new RuntimeException('Choose an active banquet event type.');
        }
        if ($hall['capacity'] && $pax > (int) $hall['capacity']) {
            throw new RuntimeException($hall['name'] . ' holds up to ' . (int) $hall['capacity'] . ' guests.');
        }
        $pph = fin_round(max(0, self::num($in['price_per_head'])));
        $other = fin_round(max(0, self::num($in['other_charges'])));
        $serviceCharge = sc_applies_to_banquets() ? sc_amount($pax * $pph + $other) : 0.0;
        $total = fin_round($pax * $pph + $other + $serviceCharge);
        return ['facility_id' => $hall['facility_id'], 'hall' => $hall['name'], 'event_date' => $date, 'start_time' => $start . ':00', 'end_time' => $end . ':00', 'pax' => $pax,
            'event_name' => $name, 'event_type' => $eventType, 'package' => mb_substr($in['package'], 0, 255) ?: null,
            'price_per_head' => $pph, 'other_charges' => $other, 'service_charge' => $serviceCharge, 'total' => $total,
            'deposit_required' => $in['deposit_required'] !== '' ? fin_round(max(0, self::num($in['deposit_required']))) : fin_round($total * 0.5)];
    }

    /**
     * Saves an inquiry from validated fields $f for a customer ($in: customer_id, or new_customer with contact_name,
     * contact_email, contact_phone; and notes). Returns [event id, event no, the hall booking it clashes with or null].
     */
    public function create(array $f, array $in, array $me): array
    {
        if ($f['event_date'] < date('Y-m-d')) {
            throw new RuntimeException('The event date is in the past.');
        }
        $id = hr_uuid();
        $no = erp_tx(static function () use ($f, $in, $id, $me) {
            $customerId = $in['customer_id'];
            if ($customerId === '' || !hr_val('SELECT 1 FROM fin_customers WHERE customer_id = ?', [$customerId])) {
                $cname = mb_substr($in['new_customer'], 0, 160);
                if ($cname === '') {
                    throw new RuntimeException('Choose the customer or type the name of a new one.');
                }
                $customerId = (string) (hr_val('SELECT customer_id FROM fin_customers WHERE name = ?', [$cname]) ?: '');
                if ($customerId === '') {
                    $customerId = hr_uuid();
                    hr_exec(
                        'INSERT INTO fin_customers (customer_id, code, name, type, contact_person, email, phone, terms_days) VALUES (?, ?, ?, ?, ?, ?, ?, 0)',
                        [$customerId, erp_next_no('CUS'), $cname, hr_configurable_type_behavior('banquet_event_type', $f['event_type']) === 'Corporate' ? 'Corporate' : 'Individual',
                         mb_substr($in['contact_name'], 0, 128) ?: null, filter_var($in['contact_email'], FILTER_VALIDATE_EMAIL) ?: null, mb_substr($in['contact_phone'], 0, 40) ?: null]
                    );
                }
            }
            $no = erp_next_no('EVT');
            hr_exec(
                'INSERT INTO rest_events (event_id, event_no, customer_id, contact_name, contact_phone, event_name, event_type, event_date, start_time, end_time, facility_id, pax, package,
                                          price_per_head, other_charges, service_charge, total, deposit_required, coordinator_id, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $no, $customerId, mb_substr($in['contact_name'], 0, 120) ?: null, mb_substr($in['contact_phone'], 0, 40) ?: null, $f['event_name'], $f['event_type'], $f['event_date'],
                 $f['start_time'], $f['end_time'], $f['facility_id'], $f['pax'], $f['package'], $f['price_per_head'], $f['other_charges'], $f['service_charge'], $f['total'], $f['deposit_required'],
                 $me['employee_id'], mb_substr($in['notes'], 0, 5000) ?: null, $me['user_id']]
            );
            return $no;
        });
        $clash = rest_hall_clash($f['facility_id'], $f['event_date'] . ' ' . $f['start_time'], $f['event_date'] . ' ' . $f['end_time']);
        return [$id, $no, $clash ?: null];
    }

    /** Changes an open event to the validated fields $f (and its hall booking, once confirmed). */
    public function update(array $evt, array $f): void
    {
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
    }

    /** Refuses changes to an event that is no longer open. */
    public function checkOpen(array $evt): void
    {
        if (!in_array($evt['status'], ['Inquiry', 'Confirmed'], true)) {
            throw new RuntimeException('Only an open event can be changed.');
        }
    }

    /** Confirms an inquiry: books the hall in ADM Facilities (approved) and tells the facility managers. */
    public function confirm(array $evt, array $me): void
    {
        $start = $evt['event_date'] . ' ' . $evt['start_time'];
        $end = $evt['event_date'] . ' ' . $evt['end_time'];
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
    }

    /** Records a deposit as a FIN official receipt (Dr cash, Cr 2300); returns [receipt no, amount]. */
    public function deposit(array $evt, string $amount, string $method, string $cashAccount, string $reference, array $me): array
    {
        $amount = fin_round(erp_number($amount));
        $method = in_array($method, self::DEPOSIT_METHODS, true) ? $method : 'Cash';
        $cash = $cashAccount ?: ($method === 'Cash' ? '1000' : '1010');
        if (!in_array($evt['status'], ['Inquiry', 'Confirmed'], true) || $amount <= 0) {
            throw new RuntimeException('Enter the deposit received.');
        }
        if (!fin_is_cash_account($cash)) {
            throw new RuntimeException('Choose the cash or bank account.');
        }
        if ($method !== 'Cash' && $reference === '') {
            throw new RuntimeException('Enter the check, transfer or card reference.');
        }
        $receipt = erp_tx(static function () use ($evt, $amount, $method, $cash, $reference, $me) {
            $collectionId = hr_uuid();
            $receipt = erp_next_no('OR');
            hr_exec(
                'INSERT INTO fin_collections (collection_id, receipt_no, customer_id, received_date, amount, method, reference_no, deposit_account, notes, received_by) VALUES (?, ?, ?, CURDATE(), ?, ?, ?, ?, ?, ?)',
                [$collectionId, $receipt, $evt['customer_id'], $amount, $method, mb_substr($reference, 0, 64) ?: null, $cash, 'Deposit ' . $evt['event_no'], $me['user_id']]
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
        return [$receipt, $amount];
    }

    /**
     * Bills a confirmed event on or after its date for the final headcount and other charges: a FIN invoice, with the
     * deposit applied. Returns [invoice no, total].
     */
    public function complete(array $evt, string $finalPax, string $finalOther, array $me): array
    {
        if ($evt['status'] !== 'Confirmed' || $evt['event_date'] > date('Y-m-d')) {
            throw new RuntimeException('Bill a confirmed event on or after its date.');
        }
        $pax = max(1, (int) $finalPax);
        $other = fin_round(max(0, self::num($finalOther, (float) $evt['other_charges'])));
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
        return [$invoiceNo, $total];
    }

    /**
     * Cancels an open event with a reason: the hall is released, and the deposit is kept as a fee (Cr 4900) or, with
     * $refund, refunded from $cashAccount (default 1010). Returns whether the deposit was kept.
     */
    public function cancel(array $evt, string $reason, bool $refund, string $cashAccount, array $me): bool
    {
        $reason = mb_substr($reason, 0, 255);
        if (!in_array($evt['status'], ['Inquiry', 'Confirmed'], true) || $reason === '') {
            throw new RuntimeException('Write why the event is cancelled.');
        }
        $keep = !$refund;
        erp_tx(static function () use ($evt, $keep, $reason, $cashAccount, $me) {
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
                    [fin_dr('2300', $held), $keep ? fin_cr('4900', $held, rest_banquet_department(), 'Cancellation fee') : fin_cr($cashAccount ?: '1010', $held, null, 'Refund')],
                    'Posted',
                    $me['user_id']
                );
            }
            hr_exec("UPDATE rest_events SET status = 'Cancelled', notes = CONCAT_WS('\n', notes, ?) WHERE event_id = ?", ['Cancelled: ' . $reason, $evt['event_id']]);
        });
        hr_audit('core2.event.cancel', ['event_no' => $evt['event_no'], 'deposit' => $evt['deposit_paid'], 'kept' => $keep]);
        return $keep;
    }

    /** Active halls: facility id => "name · capacity guests". */
    public function halls(): array
    {
        return array_column(hr_all("SELECT facility_id, CONCAT(name, IF(capacity IS NULL, '', CONCAT(' · ', capacity, ' guests'))) AS label FROM facilities WHERE type = 'Hall' AND is_active = 1 ORDER BY name"), 'label', 'facility_id');
    }

    /** Active customers: customer id => name. */
    public function customers(): array
    {
        return array_column(hr_all('SELECT customer_id, name FROM fin_customers WHERE is_active = 1 ORDER BY name'), 'name', 'customer_id');
    }

    /** Open events from today on. */
    public function upcomingCount(): int
    {
        return (int) hr_val("SELECT COUNT(*) FROM rest_events WHERE status IN ('Inquiry', 'Confirmed') AND event_date >= CURDATE()");
    }

    /** Confirmed events on or before today, waiting to be billed. */
    public function toBillCount(): int
    {
        return (int) hr_val("SELECT COUNT(*) FROM rest_events WHERE status = 'Confirmed' AND event_date <= CURDATE()");
    }
}
