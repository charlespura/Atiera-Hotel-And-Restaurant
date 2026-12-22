<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\JournalPoster;
use App\Support\Db;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB as LaravelDB;

/**
 * The loyalty points history (loyalty_points): a member's balance is the sum of its rows, and rows are only ever added.
 * The front desk (check-out) and the restaurant POS (payment) both earn through here, inside their own transaction.
 */
final class LoyaltyPoints
{
    public const STAY = 'hotel_reservations';

    public const BILL = 'rest_orders';

    public function __construct(private LoyaltyRules $rules) {}

    /** @return array<string, mixed>|null */
    public function member(string $memberId): ?array
    {
        return $memberId === '' ? null : Db::one('SELECT * FROM loyalty_members WHERE member_id = ?', [$memberId]);
    }

    /**
     * The membership of the guest on a stay: their own profile, else a member with the same email (one person can have
     * two guest profiles).
     *
     * @param  array<string, mixed>  $res  a reservation from HotelOperations::findReservation()
     * @return array<string, mixed>|null
     */
    public function memberOfStay(array $res): ?array
    {
        $member = Db::one('SELECT * FROM loyalty_members WHERE guest_id = ?', [$res['guest_id']]);
        $email = mb_strtolower(trim((string) ($res['guest_email'] ?? '')));

        return $member ?? ($email === '' ? null : Db::one('SELECT * FROM loyalty_members WHERE email = ?', [$email]));
    }

    public function balance(string $memberId): int
    {
        return (int) Db::val('SELECT COALESCE(SUM(points), 0) FROM loyalty_points WHERE member_id = ?', [$memberId]);
    }

    /** Pesos that earned points in the last 12 months, which decide the level. */
    public function spent(string $memberId): float
    {
        return JournalPoster::round(Db::val(
            "SELECT COALESCE(SUM(amount), 0) FROM loyalty_points WHERE member_id = ? AND kind = 'Earned' AND created_at >= ?",
            [$memberId, now()->subMonths(12)->format('Y-m-d H:i:s')],
        ));
    }

    public function level(string $memberId): string
    {
        return $this->rules->level($this->spent($memberId));
    }

    /** Points this stay or bill earned (0 when none). */
    public function earnedOn(string $source, string $sourceId): int
    {
        return (int) Db::val("SELECT COALESCE(SUM(points), 0) FROM loyalty_points WHERE kind = 'Earned' AND source = ? AND source_id = ?", [$source, $sourceId]);
    }

    /**
     * At check-out: points for what the guest paid. Left out: what a company pays (city ledger) and the service charge
     * inside restaurant bills charged to the room (it belongs to the staff). Discounts already lower the amount.
     *
     * @param  array<string, mixed>  $res
     * @return int the points earned, 0 for a guest who is not a member
     */
    public function earnStay(array $res): int
    {
        $member = $this->rules->enabled() ? $this->memberOfStay($res) : null;
        if ($member === null) {
            return 0;
        }
        $paid = (float) Db::val(
            "SELECT COALESCE(SUM(amount), 0) FROM hotel_folio_items WHERE reservation_id = ? AND kind NOT IN ('Payment', 'Deposit', 'Refund')",
            [$res['reservation_id']],
        ) - (float) Db::val(
            "SELECT COALESCE(SUM(o.service_charge), 0) FROM hotel_folio_items f JOIN rest_orders o ON o.order_id = f.source_id
              WHERE f.reservation_id = ? AND f.source = 'rest_orders'",
            [$res['reservation_id']],
        );

        return $this->earn($member, self::STAY, (string) $res['reservation_id'], $paid, 'Stay '.$res['res_no']);
    }

    /**
     * When a restaurant bill is paid: points for the total without the service charge. A bill charged to a room earns
     * nothing here; it is part of the stay and counts at check-out.
     *
     * @param  array<string, mixed>  $order
     */
    public function earnBill(array $order): int
    {
        $member = $this->rules->enabled() ? $this->member((string) ($order['member_id'] ?? '')) : null;
        if ($member === null) {
            return 0;
        }

        return $this->earn($member, self::BILL, (string) $order['order_id'],
            (float) $order['total'] - (float) $order['service_charge'], 'Bill '.$order['order_no']);
    }

    /** @param array<string, mixed> $member */
    private function earn(array $member, string $source, string $sourceId, float $pesos, string $description): int
    {
        if ($member['status'] !== 'Active') {
            return 0;
        }
        $level = $this->level((string) $member['member_id']);
        $points = $pesos > 0 ? $this->rules->pointsFor($pesos, $level) : 0;
        if ($points < 1) {
            return 0;
        }
        $bonus = $this->rules->bonusPercent($level);
        $added = $this->add($member, 'Earned', $points, $pesos, $source, $sourceId,
            $description.($bonus > 0 ? ' · '.$level.' +'.rtrim(rtrim(number_format($bonus, 2, '.', ''), '0'), '.').'%' : ''));

        return $added ? $points : 0;
    }

    /**
     * Add one row to a member's history, inside the caller's Db::tx(). The member is locked first, so two bills using
     * the same points at the same time wait for each other and the balance never goes below zero.
     *
     * @param  array<string, mixed>  $member
     * @return bool false when this stay, bill or code already has its row (sent twice); nothing is added then
     */
    public function add(array $member, string $kind, int $points, float $pesos, string $source, string $sourceId, string $description, ?string $requestedBy = null, ?string $approvedBy = null): bool
    {
        LaravelDB::table('loyalty_members')->where('member_id', $member['member_id'])->lockForUpdate()->value('member_id');
        if ($points < 0) {
            $balance = (int) LaravelDB::table('loyalty_points')->where('member_id', $member['member_id'])->lockForUpdate()->sum('points');
            if ($balance + $points < 0) {
                throw new RuleViolation(__('This member has only :points points.', ['points' => number_format($balance)]));
            }
        }
        $now = now()->format('Y-m-d H:i:s');
        try {
            Db::exec(
                'INSERT INTO loyalty_points (member_id, kind, points, amount, source, source_id, description, requested_by, approved_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$member['member_id'], $kind, $points, JournalPoster::round($pesos), $source, $sourceId, mb_substr($description, 0, 255), $requestedBy, $approvedBy, $now],
            );
        } catch (UniqueConstraintViolationException) {
            return false;
        }
        // Earning, using and points added by a manager restart the expiry clock; a birthday bonus does not.
        if (in_array($kind, ['Earned', 'Used', 'Returned'], true) || ($kind === 'Adjusted' && $points > 0)) {
            Db::exec('UPDATE loyalty_members SET last_activity_at = ?, expiry_warned_at = NULL WHERE member_id = ?', [$now, $member['member_id']]);
        }

        return true;
    }
}
