<?php

namespace App\Core2\Restaurant;

use App\Adm\Administrative\FacilityService;
use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Fin\Financials\JournalPoster;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\ListPage;
use App\Support\Lookups;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * CORE2 Banquets and events: inquiries, ADM Facilities hall booking, deposits (2300), billing (4200 + 2170 + 2200), cancellation.
 *
 * @phpstan-import-type Listed from ListPage
 */
final class BanquetService
{
    public const DEPOSIT_METHODS = ['Cash', 'Check', 'Bank transfer', 'Card', 'E-wallet'];

    public function __construct(
        private JournalPoster $journals,
        private BudgetGuard $budgets,
        private Notifier $notifier,
        private Settings $settings,
        private AuditTrail $audit,
    ) {}

    /** @return ?array<string, mixed> */
    public function find(string $eventId): ?array
    {
        return Db::one(
            'SELECT e.*, c.name AS customer, c.code AS customer_code, f.name AS hall, f.capacity,
                    i.invoice_no, i.status AS invoice_status, i.total - i.paid_amount AS invoice_balance
               FROM rest_events e
               JOIN fin_customers c ON c.customer_id = e.customer_id
               JOIN facilities f ON f.facility_id = e.facility_id
               LEFT JOIN fin_invoices i ON i.invoice_id = e.invoice_id
              WHERE e.event_id = ?',
            [$eventId],
        );
    }

    /**
     * @param array<string, mixed> $in
     * @return array<string, mixed>
     */
    public function fields(array $in): array
    {
        $hall = Db::one("SELECT * FROM facilities WHERE facility_id = ? AND type = 'Hall' AND is_active = 1", [$in['facility_id'] ?? '']);
        $dateRaw = (string) ($in['event_date'] ?? '');
        $parsed = \DateTime::createFromFormat('Y-m-d', $dateRaw);
        $date = $parsed && $parsed->format('Y-m-d') === $dateRaw ? $dateRaw : null;
        $startRaw = substr((string) ($in['start_time'] ?? ''), 0, 5);
        $endRaw = substr((string) ($in['end_time'] ?? ''), 0, 5);
        $start = preg_match('/^\d{2}:\d{2}$/', $startRaw) ? $startRaw : null;
        $end = preg_match('/^\d{2}:\d{2}$/', $endRaw) ? $endRaw : null;
        $pax = max(1, (int) ($in['pax'] ?? 1));
        $name = mb_substr(trim((string) ($in['event_name'] ?? '')), 0, 160);
        $eventType = (string) ($in['event_type'] ?? '');
        $eventId = (string) ($in['event_id'] ?? '');
        $oldEventType = $eventId !== '' ? Db::val('SELECT event_type FROM rest_events WHERE event_id = ?', [$eventId]) : null;

        if (! $hall || ! $date || ! $start || ! $end || $end <= $start || $name === '') {
            throw new RuleViolation(__('Enter the event name, the hall, the date and a start time before the end time.'));
        }
        if (! Lookups::typeIsActive('banquet_event_type', $eventType) && ($oldEventType === null || $eventType !== $oldEventType)) {
            throw new RuleViolation(__('Choose an active banquet event type.'));
        }
        if (! empty($hall['capacity']) && $pax > (int) $hall['capacity']) {
            throw new RuleViolation(__(':value1 holds up to :value2 guests.', ['value1' => $hall['name'], 'value2' => (int) $hall['capacity']]));
        }

        $pph = JournalPoster::round(max(0.0, (float) ($in['price_per_head'] ?? 0)));
        $other = JournalPoster::round(max(0.0, (float) ($in['other_charges'] ?? 0)));
        $serviceCharge = $this->appliesServiceCharge() ? JournalPoster::round(($pax * $pph + $other) * $this->serviceChargeRate()) : 0.0;
        $total = JournalPoster::round($pax * $pph + $other + $serviceCharge);
        $depRaw = $in['deposit_required'] ?? null;
        $depositRequired = $depRaw !== null && $depRaw !== '' ? JournalPoster::round(max(0.0, (float) $depRaw)) : JournalPoster::round($total * 0.5);

        return [
            'facility_id' => $hall['facility_id'],
            'hall' => $hall['name'],
            'event_date' => $date,
            'start_time' => $start.':00',
            'end_time' => $end.':00',
            'pax' => $pax,
            'event_name' => $name,
            'event_type' => $eventType,
            'package' => mb_substr(trim((string) ($in['package'] ?? '')), 0, 255) ?: null,
            'price_per_head' => $pph,
            'other_charges' => $other,
            'service_charge' => $serviceCharge,
            'total' => $total,
            'deposit_required' => $depositRequired,
        ];
    }

    /**
     * The form sends a one-time key, used as the event's id, so the same form sent twice is one event.
     *
     * @param array<string, mixed> $f
     * @param array<string, string|null> $me
     * @param array<mixed> $in
     * @return array{0: string, 1: string, 2: ?array<string, mixed>}
     */
    public function create(array $f, array $in, array $me, ?string $formKey = null): array
    {
        if ($f['event_date'] < date('Y-m-d')) {
            throw new RuleViolation(__('The event date is in the past.'));
        }
        $id = $formKey ?: (string) Str::uuid();
        $save = fn (): string => Db::tx(function () use ($f, $in, $id, $me): string {
            $customerId = trim((string) ($in['customer_id'] ?? ''));
            if ($customerId === '' || ! Db::val('SELECT 1 FROM fin_customers WHERE customer_id = ?', [$customerId])) {
                $cname = mb_substr(trim((string) ($in['new_customer'] ?? '')), 0, 160);
                if ($cname === '') {
                    throw new RuleViolation(__('Choose the customer or type the name of a new one.'));
                }
                $customerId = (string) (Db::val('SELECT customer_id FROM fin_customers WHERE name = ?', [$cname]) ?: '');
                if ($customerId === '') {
                    $customerId = (string) Str::uuid();
                    $custType = Lookups::typeBehavior('banquet_event_type', (string) $f['event_type']) === 'Corporate' ? 'Corporate' : 'Individual';
                    $email = trim((string) ($in['contact_email'] ?? ''));
                    Db::exec(
                        'INSERT INTO fin_customers (customer_id, code, name, type, contact_person, email, phone, terms_days) VALUES (?, ?, ?, ?, ?, ?, ?, 0)',
                        [
                            $customerId,
                            $this->budgets->nextNumber('CUS'),
                            $cname,
                            $custType,
                            mb_substr(trim((string) ($in['contact_name'] ?? '')), 0, 128) ?: null,
                            filter_var($email, FILTER_VALIDATE_EMAIL) ?: null,
                            mb_substr(trim((string) ($in['contact_phone'] ?? '')), 0, 40) ?: null,
                        ],
                    );
                }
            }
            $no = $this->budgets->nextNumber('EVT');
            Db::exec(
                'INSERT INTO rest_events (event_id, event_no, customer_id, contact_name, contact_phone, event_name, event_type, event_date, start_time, end_time, facility_id, pax, package,
                                          price_per_head, other_charges, service_charge, total, deposit_required, coordinator_id, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $id, $no, $customerId,
                    mb_substr(trim((string) ($in['contact_name'] ?? '')), 0, 120) ?: null,
                    mb_substr(trim((string) ($in['contact_phone'] ?? '')), 0, 40) ?: null,
                    $f['event_name'], $f['event_type'], $f['event_date'], $f['start_time'], $f['end_time'],
                    $f['facility_id'], $f['pax'], $f['package'], $f['price_per_head'], $f['other_charges'],
                    $f['service_charge'], $f['total'], $f['deposit_required'],
                    $me['employee_id'] ?? null,
                    mb_substr(trim((string) ($in['notes'] ?? '')), 0, 5000) ?: null,
                    $me['user_id'],
                ],
            );

            return $no;
        });
        $saved = fn (): string => (string) Db::val('SELECT event_no FROM rest_events WHERE event_id = ?', [$id]);
        $no = $formKey ? $saved() : '';
        if ($no === '') {
            try {
                $no = $save();
            } catch (UniqueConstraintViolationException $error) {
                // The same form, sent at the same moment, was saved first.
                $no = $formKey ? $saved() : '';
                if ($no === '') {
                    throw $error;
                }
            }
        }

        $clash = FacilityService::clash((string) $f['facility_id'], $f['event_date'].' '.$f['start_time'], $f['event_date'].' '.$f['end_time']);

        return [$id, $no, $clash];
    }

    /**
     * @param array<string, mixed> $evt
     * @param array<string, mixed> $f
     */
    public function update(array $evt, array $f): void
    {
        $fStart = $f['event_date'].' '.$f['start_time'];
        $fEnd = $f['event_date'].' '.$f['end_time'];
        Db::tx(function () use ($evt, $f, $fStart, $fEnd): void {
            $evt = $this->lock((string) $evt['event_id']);
            $this->checkOpen($evt);
            if ($evt['status'] === 'Confirmed' && ($clash = $this->hallClash((string) $f['facility_id'], $fStart, $fEnd, (string) ($evt['facility_reservation_id'] ?? '')))) {
                throw new RuleViolation(__(':value1 is booked then: :value2.', ['value1' => $f['hall'], 'value2' => $clash['purpose']]));
            }
            Db::exec(
                'UPDATE rest_events SET event_name = ?, event_type = ?, event_date = ?, start_time = ?, end_time = ?, facility_id = ?, pax = ?, package = ?, price_per_head = ?,
                        other_charges = ?, service_charge = ?, total = ?, deposit_required = ? WHERE event_id = ?',
                [
                    $f['event_name'], $f['event_type'], $f['event_date'], $f['start_time'], $f['end_time'],
                    $f['facility_id'], $f['pax'], $f['package'], $f['price_per_head'], $f['other_charges'],
                    $f['service_charge'], $f['total'], $f['deposit_required'], $evt['event_id'],
                ],
            );
            if (! empty($evt['facility_reservation_id'])) {
                Db::exec(
                    'UPDATE facility_reservations SET facility_id = ?, start_at = ?, end_at = ?, attendees = ?, purpose = ? WHERE reservation_id = ?',
                    [
                        $f['facility_id'], $fStart, $fEnd, $f['pax'],
                        mb_substr('Banquet '.$evt['event_no'].': '.$f['event_name'], 0, 255),
                        $evt['facility_reservation_id'],
                    ],
                );
            }
        });
    }

    /** @param array<string, mixed> $evt */
    public function checkOpen(array $evt): void
    {
        if (! in_array($evt['status'], ['Inquiry', 'Confirmed'], true)) {
            throw new RuleViolation(__('Only an open event can be changed.'));
        }
    }

    /**
     * @param array<string, mixed> $evt
     * @param array<string, string|null> $me
     */
    public function confirm(array $evt, array $me): void
    {
        if (empty($me['employee_id'])) {
            throw new RuleViolation(__('Your account needs an employee record to book the hall.'));
        }

        $evt = Db::tx(function () use ($evt, $me): array {
            $evt = $this->lock((string) $evt['event_id']);
            if ($evt['status'] === 'Confirmed') {
                throw new RuleViolation(__('This event is already confirmed.'));
            }
            if ($evt['status'] !== 'Inquiry') {
                throw new RuleViolation(__('Only an inquiry can be confirmed.'));
            }
            $start = $evt['event_date'].' '.$evt['start_time'];
            $end = $evt['event_date'].' '.$evt['end_time'];
            if ($clash = $this->hallClash((string) $evt['facility_id'], $start, $end)) {
                throw new RuleViolation(__(':value1 is booked then: :value2 (:value3–:value4).', ['value1' => $evt['hall'], 'value2' => $clash['purpose'], 'value3' => date('g:i A', (int) strtotime((string) $clash['start_at'])), 'value4' => date('g:i A', (int) strtotime((string) $clash['end_at']))]));
            }
            $reservationId = (string) Str::uuid();
            Db::exec(
                "INSERT INTO facility_reservations (reservation_id, facility_id, employee_id, purpose, start_at, end_at, attendees, status, requested_by, reviewed_by, reviewed_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'Approved', ?, ?, ?)",
                [
                    $reservationId, $evt['facility_id'], $me['employee_id'],
                    mb_substr('Banquet '.$evt['event_no'].': '.$evt['event_name'], 0, 255),
                    $start, $end, $evt['pax'], $me['user_id'], $me['user_id'], date('Y-m-d H:i:s'),
                ],
            );
            Db::exec("UPDATE rest_events SET status = 'Confirmed', facility_reservation_id = ? WHERE event_id = ?", [$reservationId, $evt['event_id']]);

            return $evt;
        });

        $this->notifier->permission(
            'facility.manage',
            null,
            'facility_reservations',
            (string) $evt['event_id'],
            $evt['hall'].' booked for a banquet',
            $evt['event_no'].' '.$evt['event_name'].' on '.Format::date((string) $evt['event_date']).', '.(int) $evt['pax'].' guests.',
        );
        $this->audit->log('core2.event.confirm', ['event_no' => $evt['event_no'], 'hall' => $evt['hall']]);
    }

    /**
     * The form sends a one-time key, stored as the receipt's id, so the same form sent twice (a double click, a resent
     * request) is recorded once and answers with the first receipt.
     *
     * @param array<string, mixed> $evt
     * @param array<string, string|null> $me
     * @return array{0: string, 1: float} the receipt number and the amount on it
     */
    public function deposit(array $evt, float $amount, string $method, string $cashAccount, string $reference, array $me, ?string $formKey = null): array
    {
        $amount = JournalPoster::round($amount);
        $method = in_array($method, self::DEPOSIT_METHODS, true) ? $method : 'Cash';
        $cash = $cashAccount !== '' ? $cashAccount : ($method === 'Cash' ? '1000' : '1010');
        if ($amount <= 0) {
            throw new RuleViolation(__('Enter the deposit received.'));
        }
        if (! Db::val('SELECT 1 FROM fin_accounts WHERE account_code = ? AND is_cash = 1 AND is_active = 1', [$cash])) {
            throw new RuleViolation(__('Choose the cash or bank account.'));
        }
        if ($method !== 'Cash' && trim($reference) === '') {
            throw new RuleViolation(__('Enter the check, transfer or card reference.'));
        }

        [$receipt, $amount, $isNew] = Db::tx(function () use ($evt, $amount, $method, $cash, $reference, $me, $formKey): array {
            $evt = $this->lock((string) $evt['event_id']);
            $collectionId = $formKey ?: (string) Str::uuid();
            $saved = Db::one('SELECT receipt_no, amount FROM fin_collections WHERE collection_id = ?', [$collectionId]);
            if ($saved !== null) {
                return [(string) $saved['receipt_no'], (float) $saved['amount'], false];
            }
            $this->checkOpen($evt);
            $receipt = $this->budgets->nextNumber('OR');
            $today = date('Y-m-d');
            Db::exec(
                'INSERT INTO fin_collections (collection_id, receipt_no, customer_id, received_date, amount, method, reference_no, deposit_account, notes, received_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $collectionId, $receipt, $evt['customer_id'], $today, $amount, $method,
                    mb_substr(trim($reference), 0, 64) ?: null, $cash,
                    'Deposit '.$evt['event_no'], $me['user_id'],
                ],
            );
            $this->journals->post(
                'Collection',
                $collectionId,
                $today,
                "$receipt deposit for ".$evt['event_no'].' '.$evt['event_name'],
                [
                    JournalPoster::debit($cash, $amount, null, $method),
                    JournalPoster::credit('2300', $amount, null, (string) $evt['customer']),
                ],
                'Posted',
                $me['user_id'],
            );
            Db::exec('UPDATE rest_events SET deposit_paid = deposit_paid + ? WHERE event_id = ?', [$amount, $evt['event_id']]);

            return [$receipt, $amount, true];
        });

        if ($isNew) {
            $this->audit->log('core2.event.deposit', ['event_no' => $evt['event_no'], 'amount' => $amount, 'receipt' => $receipt]);
        }

        return [$receipt, $amount];
    }

    /**
     * Bills the event once: the checks and the amounts use the event as it is inside the lock.
     *
     * @param array<string, mixed> $evt
     * @param array<string, string|null> $me
     * @return array{0: string, 1: float, 2: float} the invoice number, the total and the deposit held
     */
    public function complete(array $evt, int $finalPax, ?float $finalOther, array $me): array
    {
        $today = date('Y-m-d');
        $pax = max(1, $finalPax);

        [$invoiceNo, $total, $deposit] = Db::tx(function () use ($evt, $pax, $finalOther, $me, $today): array {
            $evt = $this->lock((string) $evt['event_id']);
            if ($evt['status'] === 'Completed') {
                throw new RuleViolation(__('This event is already billed as :invoice.', ['invoice' => $evt['invoice_no']]));
            }
            if ($evt['status'] !== 'Confirmed' || (string) $evt['event_date'] > $today) {
                throw new RuleViolation(__('Bill a confirmed event on or after its date.'));
            }
            $other = JournalPoster::round(max(0.0, $finalOther ?? (float) $evt['other_charges']));
            $serviceCharge = $this->appliesServiceCharge() ? JournalPoster::round(($pax * (float) $evt['price_per_head'] + $other) * $this->serviceChargeRate()) : 0.0;
            $total = JournalPoster::round($pax * (float) $evt['price_per_head'] + $other + $serviceCharge);
            $invoiceId = (string) Str::uuid();
            $invoiceNo = $this->budgets->nextNumber('SI');
            $dept = $this->banquetDepartment();
            [$scNet, $scVat] = $this->vatSplit($serviceCharge);
            [$net, $vat] = $this->vatSplit($total - $serviceCharge);
            $package = JournalPoster::round($pax * (float) $evt['price_per_head']);
            [$packageNet] = $this->vatSplit($package);

            Db::exec(
                "INSERT INTO fin_invoices (invoice_id, invoice_no, customer_id, invoice_date, due_date, description, source, source_id, net_amount, vat_amount, total, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, 'Banquet', ?, ?, ?, ?, ?)",
                [
                    $invoiceId, $invoiceNo, $evt['customer_id'], $today, $today,
                    $evt['event_no'].' '.$evt['event_name'].' ('.Format::date((string) $evt['event_date']).')',
                    $evt['event_id'], JournalPoster::round($net + $scNet), JournalPoster::round($vat + $scVat), $total, $me['user_id'],
                ],
            );
            Db::exec(
                'INSERT INTO fin_invoice_lines (line_id, invoice_id, description, account_code, department_id, amount) VALUES (?, ?, ?, ?, ?, ?)',
                [(string) Str::uuid(), $invoiceId, "Banquet package: $pax guests × ".Format::money($evt['price_per_head']), '4200', $dept, $packageNet],
            );
            if ($other > 0) {
                Db::exec(
                    'INSERT INTO fin_invoice_lines (line_id, invoice_id, description, account_code, department_id, amount) VALUES (?, ?, ?, ?, ?, ?)',
                    [(string) Str::uuid(), $invoiceId, 'Other charges (hall setup, extras)', '4200', $dept, JournalPoster::round($net - $packageNet)],
                );
            }
            if ($scNet > 0) {
                Db::exec(
                    'INSERT INTO fin_invoice_lines (line_id, invoice_id, description, account_code, department_id, amount) VALUES (?, ?, ?, ?, ?, ?)',
                    [
                        (string) Str::uuid(), $invoiceId,
                        'Service charge '.rtrim(rtrim(number_format($this->serviceChargeRate() * 100, 2), '0'), '.').'% (for staff, RA 11360)',
                        '2170', null, $scNet,
                    ],
                );
            }

            $this->journals->post(
                'Sales invoice',
                $invoiceId,
                $today,
                "$invoiceNo banquet ".$evt['event_no'].' to '.$evt['customer'],
                [
                    JournalPoster::debit('1110', $total, null, (string) $evt['customer']),
                    JournalPoster::credit('4200', $net, $dept, (string) $evt['event_name']),
                    JournalPoster::credit('2170', $scNet, null, 'Service charge for staff (RA 11360)'),
                    JournalPoster::credit('2200', $vat + $scVat, null, 'Output VAT'),
                ],
                'Posted',
                $me['user_id'],
            );

            $applied = min((float) $evt['deposit_paid'], $total);
            if ($applied > 0) {
                $this->journals->post(
                    'Deposit applied',
                    (string) $evt['event_id'],
                    $today,
                    $evt['event_no'].': deposit applied to '.$invoiceNo,
                    [
                        JournalPoster::debit('2300', $applied),
                        JournalPoster::credit('1110', $applied, null, (string) $evt['customer']),
                    ],
                    'Posted',
                    $me['user_id'],
                );
                Db::exec(
                    "UPDATE fin_invoices SET paid_amount = ?, status = CASE WHEN ? + 0.004 >= total THEN 'Paid' ELSE 'Partially paid' END WHERE invoice_id = ?",
                    [$applied, $applied, $invoiceId],
                );
            }

            Db::exec(
                "UPDATE rest_events SET status = 'Completed', pax = ?, other_charges = ?, service_charge = ?, service_charge_net = ?, total = ?, invoice_id = ? WHERE event_id = ?",
                [$pax, $other, $serviceCharge, $scNet, $total, $invoiceId, $evt['event_id']],
            );

            return [$invoiceNo, $total, (float) $evt['deposit_paid']];
        });

        $this->audit->log('core2.event.complete', ['event_no' => $evt['event_no'], 'invoice_no' => $invoiceNo, 'total' => $total]);

        return [$invoiceNo, $total, $deposit];
    }

    /**
     * @param array<string, mixed> $evt
     * @param array<string, string|null> $me
     */
    public function cancel(array $evt, string $reason, bool $refund, string $cashAccount, array $me): bool
    {
        $reason = mb_substr(trim($reason), 0, 255);
        if ($reason === '') {
            throw new RuleViolation(__('Write why the event is cancelled.'));
        }
        $keep = ! $refund;

        $evt = Db::tx(function () use ($evt, $keep, $reason, $cashAccount, $me): array {
            $evt = $this->lock((string) $evt['event_id']);
            if ($evt['status'] === 'Cancelled') {
                throw new RuleViolation(__('This event is already cancelled.'));
            }
            $this->checkOpen($evt);
            if (! empty($evt['facility_reservation_id'])) {
                Db::exec(
                    "UPDATE facility_reservations SET status = 'Cancelled', review_note = ? WHERE reservation_id = ?",
                    ['Banquet cancelled: '.$reason, $evt['facility_reservation_id']],
                );
            }
            $held = (float) $evt['deposit_paid'];
            if ($held > 0) {
                $this->journals->post(
                    $keep ? 'Cancellation fee' : 'Refund',
                    (string) $evt['event_id'],
                    date('Y-m-d'),
                    $evt['event_no'].($keep ? ': deposit kept as cancellation fee' : ': deposit refunded'),
                    [
                        JournalPoster::debit('2300', $held),
                        $keep
                            ? JournalPoster::credit('4900', $held, $this->banquetDepartment(), 'Cancellation fee')
                            : JournalPoster::credit($cashAccount !== '' ? $cashAccount : '1010', $held, null, 'Refund'),
                    ],
                    'Posted',
                    $me['user_id'],
                );
            }
            $notes = trim(((string) ($evt['notes'] ?? ''))."\nCancelled: ".$reason);
            Db::exec("UPDATE rest_events SET status = 'Cancelled', notes = ? WHERE event_id = ?", [$notes, $evt['event_id']]);

            return $evt;
        });

        $this->audit->log('core2.event.cancel', ['event_no' => $evt['event_no'], 'deposit' => $evt['deposit_paid'], 'kept' => $keep]);

        return $keep;
    }

    /** @return list<array{value: string, label: string}> */
    public function halls(): array
    {
        return array_map(
            static fn (array $f): array => [
                'value' => $f['facility_id'],
                'label' => $f['name'].($f['capacity'] ? ' · '.$f['capacity'].' guests' : ''),
            ],
            Db::all("SELECT facility_id, name, capacity FROM facilities WHERE type = 'Hall' AND is_active = 1 ORDER BY name"),
        );
    }

    /** @return list<array{value: string, label: string}> */
    public function customers(): array
    {
        return array_map(
            static fn (array $c): array => ['value' => $c['customer_id'], 'label' => $c['name']],
            Db::all('SELECT customer_id, name FROM fin_customers WHERE is_active = 1 ORDER BY name'),
        );
    }

    public function upcomingCount(): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM rest_events WHERE status IN ('Inquiry', 'Confirmed') AND event_date >= ?", [date('Y-m-d')]);
    }

    public function toBillCount(): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM rest_events WHERE status = 'Confirmed' AND event_date <= ?", [date('Y-m-d')]);
    }

    /** @return Listed one page of a tab's events: the next one first, or the latest first for all events */
    public function list(string $tab, ListPage $list): array
    {
        $today = date('Y-m-d');
        [$where, $params] = match ($tab) {
            'tobill' => ["e.status = 'Confirmed' AND e.event_date <= ?", [$today]],
            'all' => ['1 = 1', []],
            default => ["e.status IN ('Inquiry', 'Confirmed') AND e.event_date >= ?", [$today]],
        };

        return $list->read(
            'e.*, c.name AS customer, f.name AS hall',
            'rest_events e JOIN fin_customers c ON c.customer_id = e.customer_id JOIN facilities f ON f.facility_id = e.facility_id',
            $where, $params, $tab === 'all' ? 'e.event_date DESC, e.event_no DESC' : 'e.event_date, e.start_time, e.event_no',
            ['e.event_no', 'e.event_name', 'e.event_type', 'c.name', 'f.name', 'e.status'],
        );
    }

    /**
     * Lock the event and read it again, so a double click or a second person waits here and then sees what the first
     * one saved.
     *
     * @return array<string, mixed>
     */
    private function lock(string $eventId): array
    {
        Db::one('SELECT event_id FROM rest_events WHERE event_id = ? FOR UPDATE', [$eventId]);

        return $this->find($eventId) ?? throw new RuleViolation(__('Event not found.'));
    }

    /**
     * The approved booking in the way, if any. Locks the hall first, as ADM Facilities does, so two bookings of one hall
     * made at the same moment cannot both pass.
     *
     * @return array<mixed>|null
     */
    private function hallClash(string $facilityId, string $start, string $end, string $exceptId = ''): ?array
    {
        Db::one('SELECT facility_id FROM facilities WHERE facility_id = ? FOR UPDATE', [$facilityId]);

        return FacilityService::clash($facilityId, $start, $end, $exceptId, lock: true);
    }

    private function banquetDepartment(): ?string
    {
        $id = trim((string) $this->settings->get('rest_banquet_department_id', ''));

        return $id !== '' ? $id : null;
    }

    private function serviceChargeRate(): float
    {
        $rate = $this->settings->get('service_charge_rate', 0.10);

        return max(0.0, min(0.5, is_numeric($rate) ? (float) $rate : 0.10));
    }

    private function appliesServiceCharge(): bool
    {
        $types = array_map('trim', explode(',', (string) $this->settings->get('service_charge_order_types', 'Dine-in,Room service')));

        return $this->serviceChargeRate() > 0 && in_array('Banquets', $types, true);
    }

    /** @return array{0: float, 1: float} */
    private function vatSplit(float $inclusive): array
    {
        $rate = $this->settings->get('vat_rate', 0.12);
        $rate = is_numeric($rate) ? (float) $rate : 0.12;
        $net = JournalPoster::round($inclusive / (1 + $rate));

        return [$net, JournalPoster::round($inclusive - $net)];
    }
}
