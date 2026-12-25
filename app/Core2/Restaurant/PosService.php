<?php

namespace App\Core2\Restaurant;

use App\Core1\Hotel\HotelOperations;
use App\Core1\Hotel\LoyaltyCodes;
use App\Core1\Hotel\LoyaltyMembers;
use App\Core1\Hotel\LoyaltyPoints;
use App\Core1\Hotel\LoyaltyRules;
use App\Core1\Hotel\SeniorPwdDiscount;
use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Fin\Financials\JournalPoster;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\ManagerOverride;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/** CORE2 Point of sale: open orders, dish lines, kitchen send, manager-approved voids/discounts, and closing bills. */
final class PosService
{
    public const ORDER_TYPES = ['Dine-in', 'Take-out', 'Room service'];

    public const PAY_METHODS = ['Cash', 'Card', 'E-wallet'];

    public function __construct(
        private SaleCloser $closer,
        private HotelOperations $hotel,
        private BudgetGuard $budgets,
        private ManagerOverride $overrides,
        private Settings $settings,
        private AuditTrail $audit,
        private Notifier $notifier,
        private LoyaltyMembers $members,
        private LoyaltyPoints $loyalty,
        private LoyaltyRules $loyaltyRules,
        private LoyaltyCodes $codes,
        private SeniorPwdDiscount $seniorPwd,
    ) {}

    /** @return list<array<string, mixed>> */
    public function outlets(): array
    {
        return Db::all('SELECT * FROM rest_outlets WHERE is_active = 1 ORDER BY name');
    }

    /**
     * The outlet the POS opens with: the one asked for or used last, else the first one that has tables.
     *
     * @param  list<array<string, mixed>>  $outlets
     */
    public function startOutlet(array $outlets, string ...$wanted): string
    {
        $ids = array_map(static fn (array $outlet): string => (string) $outlet['outlet_id'], $outlets);
        $withTables = array_column(Db::all('SELECT DISTINCT outlet_id FROM rest_tables WHERE is_active = 1'), 'outlet_id');

        return array_values(array_intersect($wanted, $ids))[0] ?? array_values(array_intersect($ids, $withTables))[0] ?? $ids[0] ?? '';
    }

    /** @return list<array<string, mixed>> */
    public function menu(): array
    {
        return Db::all('SELECT * FROM rest_menu_items WHERE is_available = 1 ORDER BY category, name');
    }

    /**
     * @param array<string, string|null> $me
     * @param array<mixed> $in
     * @return array{0: string, 1: bool}
     */
    public function open(string $outletId, array $in, array $me): array
    {
        $outlet = Db::one('SELECT * FROM rest_outlets WHERE outlet_id = ? AND is_active = 1', [$outletId]);
        $type = in_array($in['order_type'] ?? '', self::ORDER_TYPES, true) ? (string) $in['order_type'] : 'Dine-in';
        $table = $type === 'Dine-in'
            ? Db::one('SELECT * FROM rest_tables WHERE table_id = ? AND outlet_id = ? AND is_active = 1', [$in['table_id'] ?? '', $outletId])
            : null;
        $res = $type === 'Room service' ? $this->hotel->findReservation((string) ($in['reservation_id'] ?? '')) : null;

        if (! $outlet) {
            throw new RuleViolation(__('Choose the outlet.'));
        }
        if ($type === 'Dine-in' && ! $table) {
            throw new RuleViolation(__('Choose the table.'));
        }
        if ($type === 'Room service' && (! $res || $res['status'] !== 'Checked in')) {
            throw new RuleViolation(__('Choose the in-house guest for room service.'));
        }
        if ($table && ($open = Db::val("SELECT order_id FROM rest_orders WHERE table_id = ? AND status = 'Open'", [$table['table_id']]))) {
            return [(string) $open, false];
        }

        $id = (string) Str::uuid();
        Db::exec(
            'INSERT INTO rest_orders (order_id, order_no, outlet_id, order_type, table_id, reservation_id, guest_name, covers, server_id, opened_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id,
                $this->budgets->nextNumber('ORD'),
                $outletId,
                $type,
                $table['table_id'] ?? null,
                $res['reservation_id'] ?? null,
                mb_substr(trim((string) ($in['guest_name'] ?? '')), 0, 120) ?: ($res['guest_name'] ?? null),
                max(1, min(60, (int) ($in['covers'] ?? 1))),
                $me['employee_id'] ?? null,
                $me['user_id'],
            ],
        );

        return [$id, true];
    }

    /** @return ?array<string, mixed> */
    public function order(string $orderId): ?array
    {
        return Db::one(
            'SELECT o.*, ou.name AS outlet, ou.storeroom_id, ou.department_id, t.name AS table_name, rm.room_no
               FROM rest_orders o
               JOIN rest_outlets ou ON ou.outlet_id = o.outlet_id
               LEFT JOIN rest_tables t ON t.table_id = o.table_id
               LEFT JOIN hotel_reservations r ON r.reservation_id = o.reservation_id
               LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
              WHERE o.order_id = ?',
            [$orderId],
        );
    }

    /** @return list<array<string, mixed>> */
    public function lines(string $orderId): array
    {
        return Db::all(
            'SELECT * FROM rest_order_lines WHERE order_id = ? ORDER BY created_at, line_id',
            [$orderId],
        );
    }

    /** @param array<mixed> $order */
    public function add(array $order, string $menuItemId, int $qty, string $notes): void
    {
        $this->addDishes($order, [['menu_item_id' => $menuItemId, 'qty' => $qty, 'notes' => $notes]]);
    }

    /**
     * Add dishes to an open order. A dish already on it with the same note, and not sent to the kitchen yet, gets a
     * higher quantity instead of a second line.
     *
     * @param  array<string, mixed>  $order
     * @param  list<array{menu_item_id: string, qty: int, notes: string}>  $dishes
     */
    public function addDishes(array $order, array $dishes): void
    {
        $id = (string) $order['order_id'];
        Db::tx(function () use ($id, $dishes): void {
            $this->lockOpen($id);
            foreach ($dishes as $dish) {
                $menu = Db::one('SELECT * FROM rest_menu_items WHERE menu_item_id = ? AND is_available = 1', [$dish['menu_item_id']]);
                if (! $menu) {
                    throw new RuleViolation(__('That dish is not available.'));
                }
                $qty = max(1, min(50, $dish['qty']));
                $notes = mb_substr(trim($dish['notes']), 0, 255);
                $line = Db::one(
                    "SELECT line_id, qty FROM rest_order_lines WHERE order_id = ? AND menu_item_id = ? AND sent_at IS NULL AND kitchen_status = 'New' AND COALESCE(notes, '') = ? AND unit_price = ? ORDER BY created_at LIMIT 1",
                    [$id, $menu['menu_item_id'], $notes, $menu['price']],
                );
                if ($line && (int) $line['qty'] + $qty <= 50) {
                    Db::exec('UPDATE rest_order_lines SET qty = ? WHERE line_id = ?', [(int) $line['qty'] + $qty, $line['line_id']]);

                    continue;
                }
                Db::exec('INSERT INTO rest_order_lines (line_id, order_id, menu_item_id, name, kind, qty, unit_price, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [(string) Str::uuid(), $id, $menu['menu_item_id'], $menu['name'], $menu['kind'], $qty, $menu['price'], $notes ?: null]);
            }
            $this->closer->recalculate($id);
        });
    }

    /**
     * Change the quantity or the note of a dish not sent to the kitchen yet; quantity 0 takes it off.
     *
     * @param  array<string, mixed>  $order
     */
    public function changeLine(array $order, string $lineId, int $qty, string $notes): void
    {
        if ($qty < 1) {
            $this->remove($order, $lineId);

            return;
        }
        Db::tx(function () use ($order, $lineId, $qty, $notes): void {
            $locked = $this->lockOpen((string) $order['order_id']);
            $line = Db::one('SELECT qty, sent_at FROM rest_order_lines WHERE line_id = ? AND order_id = ?', [$lineId, $order['order_id']]);
            if (! $line || ! empty($line['sent_at'])) {
                throw new RuleViolation(__('This dish was already sent to the kitchen. Add a new one, or void it.'));
            }
            if ($qty < (int) $line['qty']) {
                $this->refusePointsOn($locked);
            }
            Db::exec('UPDATE rest_order_lines SET qty = ?, notes = ? WHERE line_id = ?', [min(50, $qty), mb_substr(trim($notes), 0, 255) ?: null, $lineId]);
            $this->closer->recalculate((string) $order['order_id']);
        });
    }

    /** @param array<string, mixed> $order */
    public function remove(array $order, string $lineId): void
    {
        Db::tx(function () use ($order, $lineId): void {
            $this->refusePointsOn($this->lockOpen((string) $order['order_id']));
            Db::exec('DELETE FROM rest_order_lines WHERE line_id = ? AND order_id = ? AND sent_at IS NULL', [$lineId, $order['order_id']]);
            $this->closer->recalculate((string) $order['order_id']);
        });
    }

    /** @param array<string, mixed> $order */
    public function send(array $order): int
    {
        return Db::exec(
            "UPDATE rest_order_lines SET sent_at = ? WHERE order_id = ? AND sent_at IS NULL AND kitchen_status = 'New'",
            [date('Y-m-d H:i:s'), $order['order_id']],
        );
    }

    /** @param array<string, mixed> $order */
    public function served(array $order): void
    {
        Db::exec(
            "UPDATE rest_order_lines SET kitchen_status = 'Served' WHERE order_id = ? AND kitchen_status = 'Ready'",
            [$order['order_id']],
        );
    }

    /**
     * @param array<string, mixed> $managerAuth
     * @param array<string, mixed> $order
     */
    public function voidLine(array $order, string $lineId, string $reason, string $userId, array $managerAuth): void
    {
        $reason = mb_substr(trim($reason), 0, 255);
        if ($reason === '') {
            throw new RuleViolation(__('Write why the dish is voided.'));
        }
        $this->refusePointsOn($order); // before a manager types a PIN for nothing; checked again under the lock
        $manager = $this->overrides->require('pos.supervise', (string) ($managerAuth['username'] ?? ''), (string) ($managerAuth['pin'] ?? ''));

        // Lock the order and check the dish again inside the lock: a double click, or a void racing the bill being
        // closed, finds the dish already voided or the order closed instead of voiding twice.
        $line = Db::tx(function () use ($order, $lineId, $reason, $userId, $manager): array {
            $this->refusePointsOn($this->lockOpen((string) $order['order_id']));
            $line = Db::one(
                'SELECT name, qty, unit_price, sent_at, kitchen_status FROM rest_order_lines WHERE line_id = ? AND order_id = ?',
                [$lineId, $order['order_id']],
            );
            if (! $line || empty($line['sent_at']) || $line['kitchen_status'] === 'Void') {
                throw new RuleViolation(__('Only a dish already sent to the kitchen can be voided.'));
            }
            Db::exec(
                "UPDATE rest_order_lines SET kitchen_status = 'Void', void_reason = ?, void_requested_by = ?, void_approved_by = ?, void_requested_at = ?
                  WHERE line_id = ? AND order_id = ? AND kitchen_status <> 'Void'",
                [$reason, $userId, $manager['user_id'], date('Y-m-d H:i:s'), $lineId, $order['order_id']],
            );
            $this->closer->recalculate((string) $order['order_id']);

            return $line;
        });
        $this->audit->log('core2.order.void_line', [
            'order_no' => $order['order_no'],
            'dish' => $line['name'],
            'qty' => (int) $line['qty'],
            'amount' => (float) $line['qty'] * (float) $line['unit_price'],
            'reason' => $reason,
            'approved_by' => $manager['username'],
        ]);
        $this->tellManagers($order, 'Voided dish on '.$order['order_no'],
            $line['name'].' x'.(int) $line['qty'].' ('.Format::money((float) $line['qty'] * (float) $line['unit_price']).') on '.$order['order_no'],
            $reason, $userId, $manager, false);
    }

    /**
     * @param array<string, mixed> $managerAuth
     * @param array<string, mixed> $order
     */
    public function discount(array $order, string $kind, float $value, string $reason, string $userId, array $managerAuth): float
    {
        $reason = mb_substr(trim($reason), 0, 255);
        if (Db::val('SELECT status FROM rest_orders WHERE order_id = ?', [$order['order_id']]) !== 'Open') {
            throw new RuleViolation(__('This order is already closed.'));
        }
        $this->refusePointsOn($order);
        $this->refuseSeniorPwdOn($order);
        $totals = $this->closer->recalculate((string) $order['order_id']);
        $amount = $this->discountAmount($kind, $value, $totals['subtotal']);

        if ($reason === '' || $amount <= 0 || $amount > $totals['subtotal']) {
            throw new RuleViolation(__('Write the reason, and enter a positive discount within the bill.'));
        }

        $limitPercent = (float) $this->settings->get('pos_discount_manager_percent', 10);
        $manager = $amount > $totals['subtotal'] * $limitPercent / 100
            ? $this->overrides->require('pos.supervise', (string) ($managerAuth['username'] ?? ''), (string) ($managerAuth['pin'] ?? ''))
            : null;

        // Lock the order, check it is still open and work the discount out again from the bill as it is now, so a
        // discount cannot land on a bill that was closed (or changed) while the manager typed the PIN.
        [$amount, $totals] = Db::tx(function () use ($order, $kind, $value, $reason, $userId, $manager, $limitPercent): array {
            $locked = $this->lockOpen((string) $order['order_id']);
            $this->refusePointsOn($locked);
            $this->refuseSeniorPwdOn($locked);
            $totals = $this->closer->recalculate((string) $order['order_id']);
            $amount = $this->discountAmount($kind, $value, $totals['subtotal']);
            if ($amount <= 0 || $amount > $totals['subtotal']) {
                throw new RuleViolation(__('Write the reason, and enter a positive discount within the bill.'));
            }
            if ($manager === null && $amount > $totals['subtotal'] * $limitPercent / 100) {
                throw new RuleViolation(__('The bill changed. This discount now needs a manager PIN.'));
            }
            Db::exec(
                'UPDATE rest_orders SET discount = ?, discount_reason = ?, discount_requested_by = ?, discount_approved_by = ?, discount_requested_at = ? WHERE order_id = ?',
                [$amount, $reason, $userId, $manager['user_id'] ?? null, date('Y-m-d H:i:s'), $order['order_id']],
            );
            $this->closer->recalculate((string) $order['order_id']);

            return [$amount, $totals];
        });
        $this->audit->log('core2.order.discount', [
            'order_no' => $order['order_no'],
            'amount' => $amount,
            'subtotal' => $totals['subtotal'],
            'reason' => $reason,
            'approved_by' => $manager['username'] ?? null,
        ]);
        if ($manager !== null) {
            $this->tellManagers($order, 'Discount approved on '.$order['order_no'],
                'A '.Format::money($amount).' discount on '.$order['order_no'].' (bill '.Format::money($totals['subtotal']).')',
                $reason, $userId, $manager, false);
        }

        return $amount;
    }

    /**
     * Give the senior citizen / PWD discount on an open bill, change who gets it, or take it off (no people). The bill is
     * divided by the number of diners, and their share has no VAT and 20% off. No manager PIN: it is the law.
     *
     * @param  array<string, mixed>  $order
     * @param  array<array-key, mixed>  $people
     * @return float the VAT and discount now off the bill
     */
    public function seniorPwd(array $order, array $people, int $diners, string $userId): float
    {
        $id = (string) $order['order_id'];
        [$count, $amount] = Db::tx(function () use ($id, $people, $diners, $userId): array {
            $locked = $this->lockOpen($id);
            $this->refusePointsOn($locked);
            if ($people !== [] && (float) $locked['discount'] > 0) {
                throw new RuleViolation(__('This bill already has a discount. A guest gets one or the other: take that discount off first.'));
            }
            $diners = max(1, min(60, $diners));
            $count = $this->seniorPwd->savePeople(SeniorPwdDiscount::BILL, $id, $people, $diners, $userId);
            Db::exec('UPDATE rest_orders SET benefit_count = ?, covers = ? WHERE order_id = ?', [$count, $diners, $id]);
            $totals = $this->closer->recalculate($id);

            return [$count, JournalPoster::round($totals['benefit_vat'] + $totals['benefit_discount'])];
        });
        $this->audit->log('core2.order.senior_pwd', ['order_no' => $order['order_no'], 'people' => $count, 'diners' => $diners, 'amount' => $amount]);

        return $amount;
    }

    /** @return array<int, array<string, mixed>> the seniors and PWDs on a bill, with their ID numbers masked */
    public function seniorPwdPeople(string $orderId): array
    {
        return $this->seniorPwd->people(SeniorPwdDiscount::BILL, $orderId);
    }

    /**
     * Take the manual discount off an open bill again.
     *
     * @param  array<string, mixed>  $order
     */
    public function removeDiscount(array $order): void
    {
        Db::tx(function () use ($order): void {
            $this->refusePointsOn($this->lockOpen((string) $order['order_id']));
            Db::exec('UPDATE rest_orders SET discount = 0, discount_reason = NULL, discount_requested_by = NULL, discount_approved_by = NULL, discount_requested_at = NULL WHERE order_id = ?', [$order['order_id']]);
            $this->closer->recalculate((string) $order['order_id']);
        });
        $this->audit->log('core2.order.discount_removed', ['order_no' => $order['order_no'], 'amount' => (float) $order['discount']]);
    }

    /**
     * Put a loyalty member on an open bill, found by their exact member number, email or phone.
     *
     * @param  array<string, mixed>  $order
     * @return array<string, mixed> the member
     */
    public function attachMember(array $order, string $lookup, string $userId): array
    {
        if (! $this->loyaltyRules->enabled()) {
            throw new RuleViolation(__('The loyalty program is paused.'));
        }
        $member = $this->members->lookup($lookup);
        if ($member['status'] !== 'Active') {
            throw new RuleViolation(__('This membership is paused. The front desk can help the guest.'));
        }
        $this->members->refuseOwn($member, $userId);
        Db::tx(function () use ($order, $member, $userId): void {
            $this->refusePointsOn($this->lockOpen((string) $order['order_id']));
            Db::exec('UPDATE rest_orders SET member_id = ?, member_added_by = ? WHERE order_id = ?', [$member['member_id'], $userId, $order['order_id']]);
        });
        $this->audit->log('core2.order.member', ['order_no' => $order['order_no'], 'member_no' => $member['member_no']]);

        return $member;
    }

    /** @param  array<string, mixed>  $order */
    public function detachMember(array $order): void
    {
        Db::tx(function () use ($order): void {
            $this->refusePointsOn($this->lockOpen((string) $order['order_id']));
            Db::exec('UPDATE rest_orders SET member_id = NULL, member_added_by = NULL WHERE order_id = ?', [$order['order_id']]);
        });
        $this->audit->log('core2.order.member', ['order_no' => $order['order_no'], 'member_no' => null]);
    }

    /**
     * Email the member on the bill a one-time code for using this many points.
     *
     * @param  array<string, mixed>  $order
     * @return ?string the code, only in local development
     */
    public function sendPointsCode(array $order, int $points, string $userId): ?string
    {
        $member = $this->memberOn($order);
        $this->refuseSeniorPwdOn($order);

        return $this->codes->send($member, LoyaltyPoints::BILL, (string) $order['order_id'], 'bill '.$order['order_no'], $points, $this->pointsFor($order, $member), $userId);
    }

    /**
     * Take the points of the guest's code off the bill.
     *
     * @param  array<string, mixed>  $order
     * @return array{points: int, amount: float}
     */
    public function usePoints(array $order, string $code, string $userId): array
    {
        $checked = $this->codes->check(LoyaltyPoints::BILL, (string) $order['order_id'], $code);
        [$amount, $memberNo] = Db::tx(function () use ($order, $checked, $userId): array {
            $this->lockOpen((string) $order['order_id']);
            $this->closer->recalculate((string) $order['order_id']);
            $now = $this->lockOpen((string) $order['order_id']);
            $this->refuseSeniorPwdOn($now);
            $member = $this->memberOn($now);
            $amount = $this->codes->spend($member, $checked, $this->pointsFor($now, $member), 'Used on bill '.$order['order_no'], $userId);
            Db::exec('UPDATE rest_orders SET points_used = points_used + ?, points_discount = points_discount + ? WHERE order_id = ?', [(int) $checked['points'], $amount, $order['order_id']]);
            $this->closer->recalculate((string) $order['order_id']);

            return [$amount, $member['member_no']];
        });
        $this->audit->log('core1.loyalty.use', ['member_no' => $memberNo, 'order_no' => $order['order_no'], 'points' => (int) $checked['points'], 'amount' => $amount]);

        return ['points' => (int) $checked['points'], 'amount' => $amount];
    }

    /**
     * Take the points off an open bill again: the member gets them back.
     *
     * @param  array<string, mixed>  $order
     */
    public function returnPoints(array $order, string $userId): int
    {
        $points = Db::tx(function () use ($order, $userId): int {
            $this->lockOpen((string) $order['order_id']);

            return $this->givePointsBack($order, $userId);
        });
        if ($points === 0) {
            throw new RuleViolation(__('There are no points on this bill.'));
        }

        return $points;
    }

    /**
     * Inside Db::tx() with the order locked.
     *
     * @param  array<string, mixed>  $order
     */
    private function givePointsBack(array $order, string $userId): int
    {
        $points = array_sum(array_column($this->codes->giveBack(LoyaltyPoints::BILL, (string) $order['order_id'], 'Taken off bill '.$order['order_no'], $userId), 'points'));
        if ($points > 0) {
            Db::exec('UPDATE rest_orders SET points_used = 0, points_discount = 0 WHERE order_id = ?', [$order['order_id']]);
            $this->closer->recalculate((string) $order['order_id']);
            $this->audit->log('core1.loyalty.return', ['order_no' => $order['order_no'], 'points' => $points]);
        }

        return $points;
    }

    /**
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    private function memberOn(array $order): array
    {
        return $this->loyalty->member((string) ($order['member_id'] ?? '')) ?? throw new RuleViolation(__('Put the loyalty member on the bill first.'));
    }

    /**
     * @param  array<string, mixed>  $order
     * @param  array<string, mixed>  $member
     * @return array{min: int, max: int}
     */
    private function pointsFor(array $order, array $member): array
    {
        return $order['status'] !== 'Open' || (int) ($order['benefit_count'] ?? 0) > 0 ? ['min' => 0, 'max' => 0]
            : $this->codes->usable($member, (float) $order['subtotal'] - (float) $order['discount'], (float) $order['total'], (float) $order['points_discount']);
    }

    /**
     * Points were worked out from the bill as it was, so whatever lowers it, or changes whose points they are, waits
     * until they are off.
     *
     * @param  array<string, mixed>  $order
     */
    private function refusePointsOn(array $order): void
    {
        if ((int) ($order['points_used'] ?? 0) > 0) {
            throw new RuleViolation(__('Take the loyalty points off the bill first.'));
        }
    }

    /**
     * The senior/PWD discount is not added to another discount or to points: the guest gets one or the other.
     *
     * @param  array<string, mixed>  $order
     */
    private function refuseSeniorPwdOn(array $order): void
    {
        if ((int) ($order['benefit_count'] ?? 0) > 0) {
            throw new RuleViolation(__('This bill has the senior citizen / PWD discount. A guest gets one or the other: take that one off first.'));
        }
    }

    /**
     * The loyalty part of the order screen: the member on the bill, the points that can be used and the points it earned.
     *
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    public function loyalty(array $order): array
    {
        $member = $this->loyalty->member((string) ($order['member_id'] ?? ''));

        return [
            'enabled' => $this->loyaltyRules->enabled(),
            'member' => $member ? $this->members->card($member) : null,
            'earned' => $member ? $this->loyalty->earnedOn(LoyaltyPoints::BILL, (string) $order['order_id']) : 0,
            'use' => $member ? $this->pointsFor($order, $member) + ['points' => (int) $order['points_used'], 'amount' => (float) $order['points_discount']] : null,
            'pending' => $member && $order['status'] === 'Open' ? $this->codes->pending(LoyaltyPoints::BILL, (string) $order['order_id']) : null,
        ];
    }

    /**
     * @param array<string, mixed> $order
     * @param array<mixed> $data
     * @return array<string, mixed>
     */
    public function close(array $order, string $how, array $data): array
    {
        $this->closer->close($order, $how, $data);

        return $this->order((string) $order['order_id']) ?? $order;
    }

    /**
     * @param array<string, mixed> $managerAuth
     * @param array<string, mixed> $order
     */
    public function voidOrder(array $order, string $reason, string $userId, array $managerAuth): void
    {
        $reason = mb_substr(trim($reason), 0, 255);
        if ($reason === '') {
            throw new RuleViolation(__('Write why the order is voided.'));
        }
        $manager = $this->overrides->require('pos.supervise', (string) ($managerAuth['username'] ?? ''), (string) ($managerAuth['pin'] ?? ''));

        // Lock the order and check it is still open: a double click, or a void racing the bill being paid, stops here
        // instead of voiding a paid bill or reporting the void twice.
        $order = Db::tx(function () use ($order, $reason, $userId, $manager): array {
            $now = date('Y-m-d H:i:s');
            $locked = $this->lockOpen((string) $order['order_id']);
            if ($this->givePointsBack($order, $userId) > 0) {
                $locked = $this->lockOpen((string) $order['order_id']); // the total without the points
            }
            Db::exec(
                "UPDATE rest_orders SET status = 'Void', void_reason = ?, void_requested_by = ?, void_approved_by = ?, void_requested_at = ?, closed_by = ?, closed_at = ? WHERE order_id = ?",
                [$reason, $userId, $manager['user_id'], $now, $userId, $now, $order['order_id']],
            );
            Db::exec("UPDATE rest_order_lines SET kitchen_status = 'Void' WHERE order_id = ? AND kitchen_status <> 'Served'", [$order['order_id']]);

            return array_merge($order, ['total' => $locked['total']]);
        });
        $this->audit->log('core2.order.void', [
            'order_no' => $order['order_no'],
            'amount' => $order['total'],
            'reason' => $reason,
            'approved_by' => $manager['username'],
        ]);
        $this->tellManagers($order, 'Voided order '.$order['order_no'],
            $order['order_no'].' ('.Format::money((float) $order['total']).')', $reason, $userId, $manager, true);
    }

    private function discountAmount(string $kind, float $value, float $subtotal): float
    {
        return $kind === 'percent'
            ? JournalPoster::round($subtotal * min(100, $value) / 100)
            : JournalPoster::round($value);
    }

    /**
     * Lock one order row inside Db::tx() and make sure it is still open (the same check SaleCloser::close makes).
     *
     * @return array<string, mixed>
     */
    private function lockOpen(string $orderId): array
    {
        $row = LaravelDB::table('rest_orders')->where('order_id', $orderId)->lockForUpdate()->first();
        if ($row === null || $row->status !== 'Open') {
            throw new RuleViolation(__('This order is already closed.'));
        }

        return (array) $row;
    }

    /**
     * A void or discount approved with a manager PIN is reported to the other POS supervisors of the outlet's department
     * and to the approving manager when someone else asked. Only whole-order voids are emailed; the rest stay in the bell.
     * Ordinary orders send nothing.
     *
     * @param  array{user_id: string, username: string}  $manager
     * @param array<mixed> $order
     */
    private function tellManagers(array $order, string $title, string $what, string $reason, string $userId, array $manager, bool $email): void
    {
        try {
            $this->sendManagerNotice($order, $title, $what, $reason, $userId, $manager, $email);
        } catch (Throwable $exception) {
            Log::warning('POS manager notice failed.', ['exception' => $exception, 'order_id' => $order['order_id'] ?? null]);
        }
    }

    /**
     * @param  array{user_id: string, username: string}  $manager
     * @param array<mixed> $order
     */
    private function sendManagerNotice(array $order, string $title, string $what, string $reason, string $userId, array $manager, bool $email): void
    {
        $departmentId = Db::val('SELECT department_id FROM rest_outlets WHERE outlet_id = ?', [$order['outlet_id'] ?? '']);
        $departmentId = $departmentId !== null && $departmentId !== false ? (string) $departmentId : null;
        $who = Db::one('SELECT u.username, e.first_name, e.last_name FROM users u LEFT JOIN employees e ON e.user_id = u.user_id WHERE u.user_id = ?', [$userId]);
        $by = $who ? (trim($who['first_name'].' '.$who['last_name']) ?: (string) $who['username']) : 'a cashier';
        $message = $what.' was '.(str_starts_with($title, 'Discount') ? 'given' : 'voided').' by '.$by
            .' with '.$manager['username']."'s manager PIN. Reason: ".$reason;
        $this->notifier->permission('pos.supervise', $departmentId, 'rest_orders', (string) $order['order_id'], $title, $message,
            ['action' => false, 'alerts' => $email, 'except' => [$manager['user_id'], $userId]]);
        if ((string) $manager['user_id'] !== $userId) {
            $this->notifier->user('employee', (string) $manager['user_id'], $departmentId, 'rest_orders', (string) $order['order_id'], $title,
                'You approved this. '.$message, $email);
        }
    }

    public function openCount(string $outletId): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM rest_orders WHERE status = 'Open' AND outlet_id = ?", [$outletId]);
    }

    /** @return list<array<string, mixed>> */
    public function openOrders(string $outletId): array
    {
        return Db::all(
            "SELECT o.*, t.name AS table_name, rm.room_no,
                    (SELECT COUNT(*) FROM rest_order_lines l WHERE l.order_id = o.order_id AND l.kitchen_status = 'Ready') AS ready,
                    (SELECT COUNT(*) FROM rest_order_lines l WHERE l.order_id = o.order_id AND l.sent_at IS NULL AND l.kitchen_status = 'New') AS unsent
               FROM rest_orders o
               LEFT JOIN rest_tables t ON t.table_id = o.table_id
               LEFT JOIN hotel_reservations r ON r.reservation_id = o.reservation_id
               LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
              WHERE o.outlet_id = ? AND o.status = 'Open'
              ORDER BY o.opened_at DESC",
            [$outletId],
        );
    }

    /** @return list<array<string, mixed>> */
    public function managerActionReport(string $day): array
    {
        return Db::all(
            "SELECT q.* FROM (
                SELECT l.void_requested_at AS event_at, 'Dish void' AS action, o.order_no AS reference, l.name AS item,
                       l.qty * l.unit_price AS amount, l.void_reason AS reason,
                       COALESCE(CONCAT(rp.first_name, ' ', rp.last_name), ru.username) AS requested_by,
                       COALESCE(CONCAT(ap.first_name, ' ', ap.last_name), au.username) AS approved_by
                  FROM rest_order_lines l JOIN rest_orders o ON o.order_id = l.order_id
                  LEFT JOIN users ru ON ru.user_id = l.void_requested_by LEFT JOIN users au ON au.user_id = l.void_approved_by
                  LEFT JOIN employees rp ON rp.user_id = ru.user_id LEFT JOIN employees ap ON ap.user_id = au.user_id
                 WHERE l.void_requested_at IS NOT NULL AND DATE(l.void_requested_at) = ?
                UNION ALL
                SELECT o.void_requested_at, 'Order void', o.order_no, o.order_type, o.total, o.void_reason,
                       COALESCE(CONCAT(rp.first_name, ' ', rp.last_name), ru.username),
                       COALESCE(CONCAT(ap.first_name, ' ', ap.last_name), au.username)
                  FROM rest_orders o LEFT JOIN users ru ON ru.user_id = o.void_requested_by LEFT JOIN users au ON au.user_id = o.void_approved_by
                  LEFT JOIN employees rp ON rp.user_id = ru.user_id LEFT JOIN employees ap ON ap.user_id = au.user_id
                 WHERE o.void_requested_at IS NOT NULL AND o.status = 'Void' AND DATE(o.void_requested_at) = ?
                UNION ALL
                SELECT o.discount_requested_at, 'Discount', o.order_no, o.order_type, o.discount, o.discount_reason,
                       COALESCE(CONCAT(rp.first_name, ' ', rp.last_name), ru.username),
                       COALESCE(CONCAT(ap.first_name, ' ', ap.last_name), au.username)
                  FROM rest_orders o LEFT JOIN users ru ON ru.user_id = o.discount_requested_by LEFT JOIN users au ON au.user_id = o.discount_approved_by
                  LEFT JOIN employees rp ON rp.user_id = ru.user_id LEFT JOIN employees ap ON ap.user_id = au.user_id
                 WHERE o.discount_requested_at IS NOT NULL AND o.discount > 0 AND DATE(o.discount_requested_at) = ?
            ) q ORDER BY q.event_at DESC",
            [$day, $day, $day],
        );
    }
}
