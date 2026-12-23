<?php

namespace App\Core2\Restaurant;

use App\Core1\Hotel\Folio;
use App\Core1\Hotel\LoyaltyPoints;
use App\Core1\Hotel\SeniorPwdDiscount;
use App\Exceptions\RuleViolation;
use App\Fin\Financials\JournalPoster;
use App\Log1\Logistics\StockLedger;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB as LaravelDB;

/** Closes a CORE2 sale with its cash/folio posting and recipe stock movements. */
final class SaleCloser
{
    private const PAY_METHODS = ['Cash', 'Card', 'E-wallet'];

    private const ORDER_TYPES = ['Dine-in', 'Take-out', 'Room service'];

    public function __construct(
        private JournalPoster $journals,
        private StockLedger $stock,
        private Folio $folio,
        private AuditTrail $audit,
        private Notifier $notify,
        private Settings $settings,
        private LoyaltyPoints $loyalty,
        private SeniorPwdDiscount $seniorPwd,
    ) {}

    /**
     * @param  array<string, mixed>  $order
     * @param  array<string, mixed>  $options
     */
    public function close(array $order, string $mode, array $options): void
    {
        Db::tx(function () use ($order, $mode, $options): void {
            $row = LaravelDB::table('rest_orders')->where('order_id', $order['order_id'])->lockForUpdate()->first();
            if ($row === null || $row->status !== 'Open') {
                throw new RuleViolation(__('This order is already closed.'));
            }
            $order = (array) $row;
            $outlet = Db::one('SELECT name AS outlet, storeroom_id, department_id FROM rest_outlets WHERE outlet_id = ?', [$order['outlet_id']]);
            if ($outlet === null) {
                throw new RuleViolation(__('This outlet is no longer available.'));
            }
            $order = array_merge($order, $outlet);

            $totals = $this->recalculate((string) $order['order_id']);
            if ($totals['total'] <= 0) {
                throw new RuleViolation(__('The order has nothing to bill.'));
            }
            $order = array_merge($order, $totals);
            $sales = $this->salesByKind($order);
            $departmentId = $order['department_id'] ?: null;
            // The seniors' and PWDs' part of the bill is sold without VAT, and so is the service charge on it.
            $exemptService = $totals['service_charge_exempt'];
            [$serviceNet, $serviceVat] = $this->vatSplit((float) $order['service_charge'] - $exemptService);
            $serviceNet = JournalPoster::round($serviceNet + $exemptService);
            Db::exec('UPDATE rest_orders SET service_charge_net = ? WHERE order_id = ?', [$serviceNet, $order['order_id']]);
            $userId = Auth::id();

            if ($mode === 'room') {
                $reservationId = trim((string) ($options['reservation_id'] ?? ''));
                $reservation = Db::one('SELECT * FROM hotel_reservations WHERE reservation_id = ?', [$reservationId]);
                if (! $reservation || $reservation['status'] !== 'Checked in') {
                    throw new RuleViolation(__('Choose a guest who is checked in.'));
                }
                $guest = Db::one('SELECT first_name, last_name FROM hotel_guests WHERE guest_id = ?', [$reservation['guest_id']]);
                $reservation['guest_name'] = trim((string) ($guest['first_name'] ?? '').' '.(string) ($guest['last_name'] ?? ''));

                $revenue = array_values(array_filter([
                    ['4100', $sales['Food'], $departmentId],
                    ['4110', $sales['Beverage'], $departmentId],
                    ['2170', JournalPoster::round((float) $order['service_charge'] - $exemptService), null],
                    ['4100', $sales['Food exempt'], $departmentId, false],
                    ['4110', $sales['Beverage exempt'], $departmentId, false],
                    ['2170', $exemptService, null, false],
                    [SeniorPwdDiscount::ACCOUNT, -$totals['benefit_discount'], $departmentId, false],
                ], static fn (array $part): bool => abs($part[1]) >= 0.005));
                $this->folio->post(
                    $reservation,
                    'Restaurant',
                    $order['outlet'].' · '.$order['order_no'],
                    (float) $order['total'],
                    ['source' => 'rest_orders', 'source_id' => $order['order_id'], 'revenue' => $revenue],
                );
                LaravelDB::table('rest_orders')->where('order_id', $order['order_id'])->update([
                    'status' => 'Charged to room',
                    'reservation_id' => $reservation['reservation_id'],
                    'payment_method' => 'Room charge',
                    'closed_by' => $userId,
                    'closed_at' => now(),
                ]);
            } else {
                $method = in_array($options['method'] ?? '', self::PAY_METHODS, true) ? $options['method'] : 'Cash';
                $cashAccount = (string) ($options['cash_account'] ?? ($method === 'Cash' ? '1000' : '1010'));
                if (! Db::val('SELECT 1 FROM fin_accounts WHERE account_code = ? AND is_cash = 1 AND is_active = 1', [$cashAccount])) {
                    throw new RuleViolation(__('Choose the cash or bank account.'));
                }
                $tendered = $method === 'Cash' ? (float) ($options['tendered'] ?? 0) : (float) $order['total'];
                if ($method === 'Cash' && $tendered + 0.004 < (float) $order['total']) {
                    throw new RuleViolation(__('The cash received is less than the total of :value1.', ['value1' => Format::money($order['total'])]));
                }
                $reference = trim((string) ($options['reference'] ?? ''));
                if ($method !== 'Cash' && $reference === '') {
                    throw new RuleViolation(__('Enter the card approval or e-wallet reference.'));
                }

                [$foodNet, $foodVat] = $this->vatSplit($sales['Food']);
                [$beverageNet, $beverageVat] = $this->vatSplit($sales['Beverage']);
                $this->journals->post('POS sale', (string) $order['order_id'], date('Y-m-d'),
                    $order['order_no'].' · '.$order['outlet'].' · '.$method,
                    [
                        JournalPoster::debit($cashAccount, (float) $order['total'], null, $method.' '.$reference),
                        JournalPoster::debit(SeniorPwdDiscount::ACCOUNT, $totals['benefit_discount'], $departmentId, 'Senior citizen / PWD 20% discount'),
                        JournalPoster::credit('4100', $foodNet + $sales['Food exempt'], $departmentId, 'Food sales'),
                        JournalPoster::credit('4110', $beverageNet + $sales['Beverage exempt'], $departmentId, 'Beverage sales'),
                        JournalPoster::credit('2200', $foodVat + $beverageVat + $serviceVat, null, 'Output VAT'),
                        JournalPoster::credit('2170', $serviceNet, null, 'Service charge for staff (RA 11360)'),
                    ],
                    'Posted',
                    $userId,
                );
                LaravelDB::table('rest_orders')->where('order_id', $order['order_id'])->update([
                    'status' => 'Paid',
                    'payment_method' => $method,
                    'amount_tendered' => JournalPoster::round($tendered),
                    'reference_no' => mb_substr($reference, 0, 64) ?: null,
                    'closed_by' => $userId,
                    'closed_at' => now(),
                ]);
                $this->loyalty->earnBill($order); // a bill charged to a room counts at check-out instead
            }

            $this->issueRecipeStock($order, $departmentId);
            $this->audit->log('core2.order.close', ['order_no' => $order['order_no'], 'mode' => $mode, 'total' => $order['total']]);
        });
    }

    /**
     * Loyalty points lower the total but not the service charge: that belongs to the staff, not to the program. Seniors
     * and PWDs pay their share of the bill (by the number of diners) without VAT and less 20%, and their part of the
     * service charge is worked out on that lower amount.
     *
     * @return array{subtotal: float, discount: float, points_discount: float, service_charge: float, service_charge_exempt: float,
     *     benefit_net: float, benefit_vat: float, benefit_discount: float, total: float}
     */
    public function recalculate(string $orderId): array
    {
        $subtotal = JournalPoster::round(Db::val(
            "SELECT COALESCE(SUM(qty * unit_price), 0) FROM rest_order_lines WHERE order_id = ? AND kitchen_status <> 'Void'",
            [$orderId],
        ));
        $order = Db::one('SELECT discount, points_discount, order_type, covers, benefit_count FROM rest_orders WHERE order_id = ?', [$orderId]);
        $discount = min($subtotal, (float) ($order['discount'] ?? 0));
        $share = SeniorPwdDiscount::share($subtotal, (int) ($order['benefit_count'] ?? 0), (int) ($order['covers'] ?? 1));
        ['net' => $net, 'vat' => $vat, 'discount' => $twenty] = $this->seniorPwd->split($share);
        $points = min(JournalPoster::round($subtotal - $discount - $vat - $twenty), (float) ($order['points_discount'] ?? 0));
        $rate = $this->serviceChargeApplies((string) ($order['order_type'] ?? '')) ? $this->serviceChargeRate() : 0.0;
        $exemptService = JournalPoster::round(($net - $twenty) * $rate);
        $serviceCharge = JournalPoster::round(JournalPoster::round(max(0, $subtotal - $discount - $share) * $rate) + $exemptService);
        $total = JournalPoster::round($subtotal - $discount - $vat - $twenty - $points + $serviceCharge);

        Db::exec('UPDATE rest_orders SET subtotal = ?, discount = ?, service_charge = ?, total = ?, benefit_net = ?, benefit_vat = ?, benefit_discount = ? WHERE order_id = ?', [
            $subtotal, $discount, $serviceCharge, $total, $net, $vat, $twenty, $orderId,
        ]);

        return ['subtotal' => $subtotal, 'discount' => $discount, 'points_discount' => $points, 'service_charge' => $serviceCharge, 'service_charge_exempt' => $exemptService,
            'benefit_net' => $net, 'benefit_vat' => $vat, 'benefit_discount' => $twenty, 'total' => $total];
    }

    /**
     * Food and beverage sales after discounts: with VAT, and the seniors' and PWDs' exempt part without VAT (before
     * their 20%, which has its own account).
     *
     * @param  array<string, mixed>  $order
     * @return array{Food: float, Beverage: float, 'Food exempt': float, 'Beverage exempt': float}
     */
    public function salesByKind(array $order): array
    {
        $byKind = ['Food' => 0.0, 'Beverage' => 0.0];
        foreach (Db::all("SELECT kind, qty, unit_price FROM rest_order_lines WHERE order_id = ? AND kitchen_status <> 'Void'", [$order['order_id']]) as $line) {
            if (isset($byKind[$line['kind']])) {
                $byKind[$line['kind']] += (float) $line['qty'] * (float) $line['unit_price'];
            }
        }

        $subtotal = array_sum($byKind);
        $exempt = (float) $order['benefit_net'];
        $sales = JournalPoster::round((float) $order['total'] - (float) ($order['service_charge'] ?? 0) - $exempt + (float) $order['benefit_discount']);
        $food = $subtotal > 0 ? JournalPoster::round($byKind['Food'] * ($sales / $subtotal)) : 0.0;
        $foodExempt = $subtotal > 0 ? JournalPoster::round($byKind['Food'] * ($exempt / $subtotal)) : 0.0;

        return ['Food' => $food, 'Beverage' => JournalPoster::round($sales - $food), 'Food exempt' => $foodExempt, 'Beverage exempt' => JournalPoster::round($exempt - $foodExempt)];
    }

    private function serviceChargeRate(): float
    {
        $rate = $this->settings->get('service_charge_rate', 0.10);
        $rate = is_numeric($rate) ? (float) $rate : 0.10;

        return max(0.0, min(0.5, $rate));
    }

    private function serviceChargeApplies(string $orderType): bool
    {
        $types = array_values(array_intersect(
            array_map('trim', explode(',', (string) $this->settings->get('service_charge_order_types', 'Dine-in,Room service'))),
            self::ORDER_TYPES,
        ));

        return $this->serviceChargeRate() > 0 && in_array($orderType, $types, true);
    }

    /** @return array{0: float, 1: float} */
    private function vatSplit(float $inclusive): array
    {
        $rate = $this->settings->get('vat_rate', 0.12);
        $rate = is_numeric($rate) ? (float) $rate : 0.12;
        $net = JournalPoster::round($inclusive / (1 + $rate));

        return [$net, JournalPoster::round($inclusive - $net)];
    }

    /** @param array<string, mixed> $order */
    private function issueRecipeStock(array $order, ?string $departmentId): void
    {
        if (empty($order['storeroom_id'])) {
            return;
        }

        $needs = Db::all(
            "SELECT r.item_id, i.name, i.unit, i.category, SUM(r.qty * l.qty) AS need FROM rest_order_lines l
               JOIN rest_recipe_lines r ON r.menu_item_id = l.menu_item_id JOIN inventory_items i ON i.item_id = r.item_id
              WHERE l.order_id = ? AND l.kitchen_status <> 'Void' GROUP BY r.item_id, i.name, i.unit, i.category",
            [$order['order_id']],
        );
        $short = [];
        $issued = [];
        foreach ($needs as $need) {
            LaravelDB::table('inventory_items')->where('item_id', $need['item_id'])->lockForUpdate()->first();
            $stock = LaravelDB::table('inventory_stock')->where('item_id', $need['item_id'])
                ->where('storeroom_id', $order['storeroom_id'])->lockForUpdate()->value('qty');
            $onHand = (float) ($stock ?? 0);
            $take = round(min($onHand, (float) $need['need']), 3);
            if ($take > 0) {
                $issued[] = [
                    $need['category'],
                    $this->stock->move(
                        $need['item_id'],
                        $order['storeroom_id'],
                        -$take,
                        null,
                        [
                            'type' => 'Issue',
                            'ref_type' => 'rest_orders',
                            'ref_id' => $order['order_id'],
                            'ref_no' => $order['order_no'],
                            'department_id' => $departmentId,
                            'note' => 'Recipe usage',
                        ],
                    ),
                ];
            }
            if ($take + 0.0005 < (float) $need['need']) {
                $short[] = $need['name'].' '.StockLedger::quantity((float) $need['need'] - $take).' '.$need['unit'];
            }
        }
        if ($issued !== [] && $departmentId !== null) {
            $this->stock->postIssue('POS cost of sales', $order['order_id'], $departmentId, 'Cost of sales '.$order['order_no'], $issued);
        }
        if ($short !== []) {
            Db::exec('UPDATE rest_orders SET stock_note = ? WHERE order_id = ?', [
                'Storeroom short: '.mb_substr(implode(', ', $short), 0, 480),
                $order['order_id'],
            ]);
            $this->notify->permission(
                'inventory.manage',
                null,
                'rest_orders',
                $order['order_id'],
                'Recipe stock short',
                $order['order_no'].' used more than the storeroom shows: '.implode(', ', $short).'. Check the count.',
            );
        }
    }
}
