<?php

namespace Atiera\Core1\Hotel;

use RuntimeException;

/**
 * CORE1 Front desk: check-in, folio charges, discounts, payments and refunds, moving a balance to the city ledger
 * (a FIN invoice), check-out, and the night audit. Each folio line posts to FIN (see app/Support/core1/core1.php).
 * Discounts above the set limits and refunds need a manager's approval (app/Support/system/manager-approval.php).
 * Needs app/Support/core1/core1.php and app/Support/system/manager-approval.php, which the controller loads. Refusals are
 * RuntimeException, as the core1.php helpers throw them.
 */
final class FrontDeskService
{
    /**
     * Posts tonight's room charges for every guest in house on $date (not in the future) and plans tomorrow's
     * stay-over cleaning. Returns [room nights posted, their value].
     */
    public function nightAudit(string $date, string $today): array
    {
        if ($date > $today) {
            throw new RuntimeException('The night audit cannot run for a future date.');
        }
        $result = erp_tx(static function () use ($date) {
            $nights = 0;
            $value = 0.0;
            foreach (hr_all("SELECT reservation_id FROM hotel_reservations WHERE status = 'Checked in' AND arrival <= ?", [$date]) as $row) {
                $res = hotel_reservation($row['reservation_id']);
                $before = (int) hr_val("SELECT COUNT(*) FROM hotel_folio_items WHERE reservation_id = ? AND source = 'Room night'", [$res['reservation_id']]);
                $nights += hotel_post_room_nights($res, date('Y-m-d', strtotime("$date +1 day")));
                $value += (float) $res['rate'] * ((int) hr_val("SELECT COUNT(*) FROM hotel_folio_items WHERE reservation_id = ? AND source = 'Room night'", [$res['reservation_id']]) - $before);
                if ($res['room_id'] && $res['departure'] > date('Y-m-d', strtotime("$date +1 day"))) {
                    hotel_hk_task($res['room_id'], date('Y-m-d', strtotime("$date +1 day")), 'Stayover clean');
                }
            }
            return [$nights, $value];
        });
        hr_audit('core1.night_audit', ['date' => $date, 'nights' => $result[0], 'value' => $result[1]]);
        return $result;
    }

    /**
     * Checks a confirmed guest in (arriving today or late, not blacklisted) to a clean or inspected room of the
     * booked type that is free; held deposits are applied to the stay. $guestId: id_type, id_number (stored
     * encrypted), nationality, address, saved when the ID is given. Returns the room.
     */
    public function checkIn(array $res, string $roomId, array $guestId, string $today): array
    {
        if ($res['status'] !== 'Confirmed' || $res['arrival'] > $today) {
            throw new RuntimeException('Only a confirmed reservation arriving today (or late) can check in.');
        }
        if ($res['blacklisted']) {
            throw new RuntimeException('This guest is on the blacklist. A manager must clear the guest profile first.');
        }
        $roomId = $roomId ?: $res['room_id'];
        $room = $roomId ? hr_one('SELECT * FROM hotel_rooms WHERE room_id = ? AND type_id = ? AND is_active = 1', [$roomId, $res['type_id']]) : null;
        if (!$room) {
            throw new RuntimeException('Assign a ' . $res['type_name'] . ' room first.');
        }
        if (!in_array($room['housekeeping_status'], ['Clean', 'Inspected'], true)) {
            throw new RuntimeException('Room ' . $room['room_no'] . ' is ' . strtolower($room['housekeeping_status']) . '. Choose a clean room or ask housekeeping.');
        }
        erp_tx(static function () use ($res, $room, $today, $guestId) {
            hotel_lock_room($room['room_id']); // first statement: see the overbooking guard in core1.php
            $now = hotel_reservation_locked($res['reservation_id']);
            if ($now['status'] !== 'Confirmed') {
                throw new RuntimeException('This reservation was just checked in, cancelled or changed. Open it again.');
            }
            if (!hotel_room_free($room['room_id'], $today, $now['departure'], $now['reservation_id'])
                || hr_val("SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status = 'Checked in' AND reservation_id <> ?", [$room['room_id'], $now['reservation_id']])) {
                throw new RuntimeException('Room ' . $room['room_no'] . ' is occupied or booked for part of this stay.');
            }
            hr_exec("UPDATE hotel_reservations SET status = 'Checked in', room_id = ?, checked_in_at = NOW() WHERE reservation_id = ?", [$room['room_id'], $res['reservation_id']]);
            if ($guestId['id_type'] !== '' && $guestId['id_number'] !== '') {
                hr_exec(
                    'UPDATE hotel_guests SET id_type = ?, id_number = ?, nationality = COALESCE(NULLIF(?, \'\'), nationality), address = COALESCE(NULLIF(?, \'\'), address) WHERE guest_id = ?',
                    [mb_substr($guestId['id_type'], 0, 40), hr_encrypt(mb_substr($guestId['id_number'], 0, 60)), mb_substr($guestId['nationality'], 0, 60), mb_substr($guestId['address'], 0, 255), $res['guest_id']]
                );
            }
            hotel_apply_deposits($res);
        });
        hr_audit('core1.checkin', ['res_no' => $res['res_no'], 'room' => $room['room_no']]);
        return $room;
    }

    /**
     * Posts a charge ($kind from HOTEL_CHARGE_KINDS, else Other) or, with $discount, a discount to an in-house
     * guest's folio. A discount above the set amount or percentage of the balance needs a manager's approval.
     * Returns the amount.
     */
    public function postCharge(array $res, bool $discount, string $amount, string $description, string $kind, array $me): float
    {
        if ($res['status'] !== 'Checked in') {
            throw new RuntimeException('Charges are posted while the guest is in house.');
        }
        $amount = fin_round(erp_number($amount));
        $description = mb_substr($description, 0, 200);
        if ($amount <= 0 || $description === '') {
            throw new RuntimeException('Enter the amount (VAT included) and a description.');
        }
        if ($discount) {
            if ($amount > hotel_folio_balance($res['reservation_id'])) {
                throw new RuntimeException('The discount is more than the balance.');
            }
            $balance = hotel_folio_balance($res['reservation_id']);
            $managerAmount = erp_amount_setting('hotel_discount_manager_amount', 1000);
            $managerPercent = erp_amount_setting('hotel_discount_manager_percent', 10);
            $manager = ($amount > $managerAmount || ($balance > 0 && $amount > $balance * $managerPercent / 100))
                ? hr_manager_override_require('frontdesk.supervise') : null;
            hotel_folio_post(
                $res,
                'Discount',
                'Discount: ' . $description,
                -$amount,
                ['requested_by' => $me['user_id'], 'approved_by' => $manager['user_id'] ?? null]
            );
            hr_audit('core1.folio.discount', ['res_no' => $res['res_no'], 'amount' => $amount, 'reason' => $description, 'approved_by' => $manager['username'] ?? null]);
        } else {
            $kind = isset(HOTEL_CHARGE_KINDS[$kind]) ? $kind : 'Other';
            hotel_folio_post($res, $kind, $description, $amount);
        }
        return $amount;
    }

    /** Records a payment on the folio of a guest in house or checked out; returns the amount. */
    public function payment(array $res, string $amount, string $method, string $reference, string $cashAccount): float
    {
        $amount = fin_round(erp_number($amount));
        $method = in_array($method, HOTEL_PAY_METHODS, true) ? $method : 'Cash';
        if (!in_array($res['status'], ['Checked in', 'Checked out'], true) || $amount <= 0) {
            throw new RuntimeException('Enter the amount received.');
        }
        if ($method !== 'Cash' && $reference === '') {
            throw new RuntimeException('Enter the card approval or transfer reference.');
        }
        hotel_folio_post($res, 'Payment', 'Payment · ' . $method, -$amount, ['method' => $method, 'reference' => $reference, 'cash_account' => $cashAccount ?: ($method === 'Cash' ? '1000' : '1010')]);
        return $amount;
    }

    /**
     * Moves an in-house guest's balance to a company or agency (the reservation's own when $customerId is '') as a
     * FIN invoice. Returns [balance, customer, invoice number].
     */
    public function moveToCityLedger(array $res, string $customerId, array $me): array
    {
        $customer = hr_one('SELECT * FROM fin_customers WHERE customer_id = ? AND is_active = 1', [$customerId ?: (string) $res['customer_id']]);
        $balance = hotel_folio_balance($res['reservation_id']);
        if ($res['status'] !== 'Checked in' || !$customer || $balance <= 0) {
            throw new RuntimeException('Choose the company or agency, and make sure there is a balance to move.');
        }
        $invoiceNo = erp_tx(static function () use ($res, $customer, $balance, $me) {
            $invoiceId = hr_uuid();
            $invoiceNo = erp_next_no('SI');
            // Revenue and VAT were posted with each folio charge; the invoice only moves the balance to the company.
            hr_exec(
                "INSERT INTO fin_invoices (invoice_id, invoice_no, customer_id, invoice_date, due_date, description, source, source_id, net_amount, vat_amount, total, created_by)
                     VALUES (?, ?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL ? DAY), ?, 'Core 1 folio', ?, ?, 0, ?, ?)",
                [$invoiceId, $invoiceNo, $customer['customer_id'], (int) $customer['terms_days'], 'Stay ' . $res['res_no'] . ' · ' . $res['guest_name'], $res['reservation_id'], $balance, $balance, $me['user_id']]
            );
            hr_exec(
                'INSERT INTO fin_invoice_lines (line_id, invoice_id, description, account_code, department_id, amount) VALUES (?, ?, ?, ?, ?, ?)',
                [hr_uuid(), $invoiceId, 'Guest folio ' . $res['res_no'] . ' (room and charges, VAT included)', '1100', hotel_department(), $balance]
            );
            hotel_folio_post(
                $res,
                'City ledger',
                'Moved to ' . $customer['name'] . ' (' . $invoiceNo . ')',
                -$balance,
                ['source' => 'fin_invoices', 'source_id' => $invoiceId, 'customer_name' => $customer['name']]
            );
            return $invoiceNo;
        });
        hr_audit('core1.folio.city_ledger', ['res_no' => $res['res_no'], 'invoice_no' => $invoiceNo, 'amount' => $balance]);
        return [$balance, $customer, $invoiceNo];
    }

    /**
     * Checks a guest out: room nights not charged yet are posted first; with a balance left, nothing else happens.
     * Otherwise the room goes to housekeeping and the guest gets a feedback link (emailed, not in local mode).
     * Returns ['posted' => nights, 'balance' => left] or ['link' => feedback link] once checked out.
     */
    public function checkOut(array $res, string $today): array
    {
        if ($res['status'] !== 'Checked in') {
            throw new RuntimeException('This guest is not in house.');
        }
        $until = max(min($today, $res['departure']), date('Y-m-d', strtotime($res['arrival'] . ' +1 day')));
        $until = $today < $res['departure'] ? $until : $res['departure'];
        $posted = erp_tx(static fn () => hotel_post_room_nights($res, $until));
        $balance = hotel_folio_balance($res['reservation_id']);
        if (abs($balance) >= 0.01) {
            return ['posted' => $posted, 'balance' => $balance];
        }
        $token = bin2hex(random_bytes(16));
        erp_tx(static function () use ($res, $until, $token) {
            hr_exec(
                "UPDATE hotel_reservations SET status = 'Checked out', checked_out_at = NOW(), departure = ?, feedback_token = ? WHERE reservation_id = ?",
                [$until > $res['departure'] ? $res['departure'] : $until, $token, $res['reservation_id']]
            );
            hr_exec("UPDATE hotel_rooms SET housekeeping_status = 'Dirty' WHERE room_id = ? AND housekeeping_status <> 'Out of order'", [$res['room_id']]);
            hotel_hk_task($res['room_id'], date('Y-m-d'), hr_configurable_type_system_name('housekeeping_task', 'checkout') ?? 'Checkout clean');
        });
        hr_notify_permission('housekeeping.manage', null, 'hotel_hk_tasks', (string) $res['room_id'], 'Room to clean', 'Room ' . $res['room_no'] . ' checked out and needs a check-out clean.');
        $link = hr_absolute_url('/booking/feedback.php?t=' . $token);
        if ($res['guest_email'] && !hr_is_local()) {
            hr_send_link_email($res['guest_email'], 'Thank you for staying at ATIERA', 'Thank you for your stay. Tell us how it went; it takes a minute.', 'Rate your stay', $link);
        }
        hr_audit('core1.checkout', ['res_no' => $res['res_no'], 'room' => $res['room_no']]);
        return ['link' => $link];
    }

    /** Refunds an overpaid folio, with a manager's approval; returns the amount refunded. */
    public function refundBalance(array $res, string $cashAccount, array $me): float
    {
        $balance = hotel_folio_balance($res['reservation_id']);
        if ($balance >= 0) {
            throw new RuntimeException('There is nothing to refund.');
        }
        $manager = hr_manager_override_require('frontdesk.supervise');
        hotel_folio_post(
            $res,
            'Refund',
            'Refund of overpayment',
            -$balance,
            ['cash_account' => $cashAccount ?: '1000', 'requested_by' => $me['user_id'], 'approved_by' => $manager['user_id']]
        );
        hr_audit('core1.folio.refund', ['res_no' => $res['res_no'], 'amount' => -$balance, 'approved_by' => $manager['username']]);
        return -$balance;
    }

    /** Discounts and refunds approved by a manager on one day, for the voids, discounts and refunds report. */
    public function managerActionReport(string $day): array
    {
        return hr_all("SELECT f.created_at AS event_at, f.kind AS action, r.res_no AS reference, f.description AS reason,
                              ABS(f.amount) AS amount, COALESCE(CONCAT(rp.first_name, ' ', rp.last_name), ru.username) AS requested_by,
                              COALESCE(CONCAT(ap.first_name, ' ', ap.last_name), au.username) AS approved_by
                         FROM hotel_folio_items f JOIN hotel_reservations r ON r.reservation_id = f.reservation_id
                         LEFT JOIN users ru ON ru.user_id = f.requested_by LEFT JOIN users au ON au.user_id = f.approved_by
                         LEFT JOIN employees rp ON rp.user_id = ru.user_id LEFT JOIN employees ap ON ap.user_id = au.user_id
                        WHERE f.kind IN ('Discount','Refund') AND f.requested_by IS NOT NULL AND DATE(f.created_at) = ?
                        ORDER BY f.created_at DESC", [$day]);
    }

    /** Tab counts: arrivals due, guests in house, and departures due. */
    public function counts(): array
    {
        return [
            'arrivals' => (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Confirmed' AND arrival <= CURDATE()"),
            'inhouse' => (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Checked in'"),
            'departures' => (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Checked in' AND departure <= CURDATE()"),
        ];
    }
}
