<?php

namespace App\Core2\Restaurant;

use App\Core1\Hotel\SeniorPwdDiscount;
use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Settings;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

/**
 * The papers a guest gets at the POS: the bill before payment, the receipt after it, and the slip to sign when the bill
 * goes on a room. They only read what the order and its journal entry already say. Every print is kept, so a copy after
 * the first one says "Reprint".
 */
final class BillPapers
{
    /** Order status => the paper it prints. A void order prints nothing. */
    private const PAPERS = ['Open' => 'Bill', 'Paid' => 'Receipt', 'Charged to room' => 'Room slip'];

    public function __construct(
        private PosService $pos,
        private SeniorPwdDiscount $seniorPwd,
        private Settings $settings,
        private AuditTrail $audit,
    ) {}

    /** Record one more printed copy of this order's paper. @return string its print_id, for paper() */
    public function print(string $orderId, string $userId): string
    {
        [$id, $order, $paper, $copy] = Db::tx(function () use ($orderId, $userId): array {
            // The lock gives two tills printing at once different copy numbers, and keeps the bill as it is meanwhile.
            LaravelDB::table('rest_orders')->where('order_id', $orderId)->lockForUpdate()->first();
            $order = $this->pos->order($orderId) ?? throw new RuleViolation(__('Order not found.'));
            $paper = self::PAPERS[$order['status']] ?? throw new RuleViolation(__('A voided order cannot be printed.'));
            if ((float) $order['total'] <= 0) {
                throw new RuleViolation(__('The order has nothing to bill.'));
            }
            $copy = 1 + (int) Db::val('SELECT COALESCE(MAX(copy_no), 0) FROM rest_bill_prints WHERE order_id = ? AND paper = ?', [$orderId, $paper]);
            $id = (string) Str::uuid();
            Db::exec('INSERT INTO rest_bill_prints (print_id, order_id, paper, copy_no, total, printed_by, printed_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$id, $orderId, $paper, $copy, $order['total'], $userId, date('Y-m-d H:i:s')]);

            return [$id, $order, $paper, $copy];
        });
        $this->audit->log('core2.order.print', ['order_no' => $order['order_no'], 'type' => $paper, 'copy' => $copy, 'total' => (float) $order['total']]);

        return $id;
    }

    /** @return array<string, mixed>|null everything on one printed copy */
    public function paper(string $printId): ?array
    {
        $print = Db::one('SELECT * FROM rest_bill_prints WHERE print_id = ?', [$printId]);
        $order = $print === null ? null : $this->pos->order((string) $print['order_id']);
        if ($print === null || $order === null) {
            return null;
        }
        $id = (string) $order['order_id'];
        if ($print['paper'] === 'Room slip') { // the guest of the room signs, whatever name the table was opened with
            $order['guest_name'] = Db::val("SELECT CONCAT(g.first_name, ' ', g.last_name) FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id WHERE r.reservation_id = ?", [$order['reservation_id']]) ?: $order['guest_name'];
        }

        return [
            'print_id' => $print['print_id'],
            'paper' => $print['paper'],
            'copy' => (int) $print['copy_no'],
            'printed_at' => $print['printed_at'],
            'hotel' => [
                'name' => (string) $this->settings->get('employer_name', 'ATIERA Hotel & Restaurant'),
                'address' => (string) $this->settings->get('employer_address', ''),
                'tin' => (string) $this->settings->get('employer_tin', ''),
            ],
            'cashier' => $this->nameOf((string) ($order['closed_by'] ?? '') ?: (string) $print['printed_by']),
            'dishes' => $this->dishes($id),
            'people' => (int) $order['benefit_count'] > 0
                ? array_map(static fn (array $person): array => array_intersect_key($person, ['kind' => 1, 'full_name' => 1, 'id_no' => 1]), $this->seniorPwd->people(SeniorPwdDiscount::BILL, $id))
                : [],
            'vat' => $print['paper'] === 'Bill' ? null : $this->vat($order),
            'payments' => $print['paper'] === 'Receipt' ? $this->payments($order) : [],
            'order' => array_intersect_key($order, array_flip([
                'order_no', 'outlet', 'order_type', 'table_name', 'room_no', 'guest_name', 'covers', 'subtotal', 'discount', 'points_used', 'points_discount',
                'benefit_vat', 'benefit_discount', 'service_charge', 'total', 'opened_at', 'closed_at',
            ])),
        ];
    }

    /** @return array<int, array<string, mixed>> the dishes to pay for; the same dish sent twice is one row */
    private function dishes(string $orderId): array
    {
        return Db::all(
            "SELECT name, unit_price, SUM(qty) AS qty, SUM(qty * unit_price) AS amount FROM rest_order_lines
              WHERE order_id = ? AND kitchen_status <> 'Void' GROUP BY name, unit_price ORDER BY MIN(created_at), name",
            [$orderId],
        );
    }

    /**
     * How the bill was paid, one row per payment (an order has one for now).
     *
     * @param  array<string, mixed>  $order
     * @return list<array{method: string, reference: ?string, amount: float, received: float, change: float}>
     */
    private function payments(array $order): array
    {
        $total = (float) $order['total'];
        $received = (float) ($order['amount_tendered'] ?? $total);

        return [[
            'method' => (string) $order['payment_method'],
            'reference' => $order['reference_no'] ?? null,
            'amount' => $total,
            'received' => $received,
            'change' => round(max(0, $received - $total), 2),
        ]];
    }

    /**
     * The VAT in the total, read from the journal entry of the sale, so the paper says what the books say.
     *
     * @param  array<string, mixed>  $order
     */
    private function vat(array $order): ?float
    {
        $id = (string) $order['order_id'];
        $entry = $order['status'] === 'Paid'
            ? Db::val("SELECT entry_id FROM fin_journal WHERE source = 'POS sale' AND source_id = ?", [$id])
            : Db::val("SELECT entry_id FROM hotel_folio_items WHERE source = 'rest_orders' AND source_id = ? LIMIT 1", [$id]);

        return $entry ? round((float) Db::val("SELECT COALESCE(SUM(credit - debit), 0) FROM fin_journal_lines WHERE entry_id = ? AND account_code = '2200'", [$entry]), 2) : null;
    }

    private function nameOf(string $userId): string
    {
        $row = Db::one('SELECT u.username, e.first_name, e.last_name FROM users u LEFT JOIN employees e ON e.user_id = u.user_id WHERE u.user_id = ?', [$userId]);

        return $row === null ? '' : (trim($row['first_name'].' '.$row['last_name']) ?: (string) $row['username']);
    }
}
