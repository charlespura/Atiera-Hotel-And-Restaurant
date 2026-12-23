<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\FieldCrypto;
use App\Support\Settings;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

/**
 * The senior citizen (RA 9994) and PWD (RA 10754) discount on a stay or a restaurant bill: no VAT, and 20% off the price
 * without VAT, on the part the senior or PWD uses. A shared table or room is divided by the people sharing it.
 * Rules and examples: docs/senior-pwd-discount.md.
 */
final class SeniorPwdDiscount
{
    public const BILL = 'rest_orders';

    public const STAY = 'hotel_reservations';

    public const KINDS = ['Senior citizen', 'PWD'];

    /** Its own account, so FIN shows sales in full and the discount as a deduction from them. */
    public const ACCOUNT = '4800';

    public const FOLIO_KIND = 'Senior/PWD discount';

    private const RATE = 0.20;

    public function __construct(
        private Folio $folio,
        private Settings $settings,
        private FieldCrypto $crypto,
        private AuditTrail $audit,
    ) {}

    /** The part of an amount used by $people of the $sharing people. */
    public static function share(float $amount, int $people, int $sharing): float
    {
        return $people > 0 ? round($amount * min(1, $people / max(1, $sharing)), 2) : 0.0;
    }

    /**
     * What an amount with VAT becomes for a senior or PWD: 1,120.00 is 1,000.00 without VAT, less 200.00.
     *
     * @return array{net: float, vat: float, discount: float} net: the VAT-exempt sale; vat and discount come off the bill
     */
    public function split(float $amount): array
    {
        $rate = $this->settings->get('vat_rate', 0.12);
        $net = round($amount / (1 + (is_numeric($rate) ? (float) $rate : 0.12)), 2);

        return ['net' => $net, 'vat' => round($amount - $net, 2), 'discount' => round($net * self::RATE, 2)];
    }

    /** @return array<int, array<string, mixed>> the seniors and PWDs on a bill or stay, with their ID numbers masked */
    public function people(string $billType, string $billId): array
    {
        $rows = Db::all('SELECT person_id, kind, full_name, id_no FROM senior_pwd_guests WHERE bill_type = ? AND bill_id = ? ORDER BY created_at, full_name', [$billType, $billId]);

        return array_map(fn (array $row): array => ['id_no' => $this->crypto->mask($this->crypto->decrypt($row['id_no']))] + $row, $rows);
    }

    /**
     * Save who gets the discount on a bill or stay, inside Db::tx() with that bill or stay locked. A person already on
     * the list keeps the saved ID number when the form sends it blank (staff only see it masked).
     *
     * @param  array<array-key, mixed>  $people  rows with kind, full_name, id_no and, for someone already saved, person_id
     * @return int how many people
     */
    public function savePeople(string $billType, string $billId, array $people, int $sharing, string $userId): int
    {
        $saved = array_column(Db::all('SELECT person_id, id_no FROM senior_pwd_guests WHERE bill_type = ? AND bill_id = ?', [$billType, $billId]), 'id_no', 'person_id');
        $rows = [];
        $numbers = [];
        foreach (array_values($people) as $index => $person) {
            $person = array_map(static fn ($value): string => is_scalar($value) ? trim((string) $value) : '', (array) $person);
            $kind = $person['kind'] ?? '';
            $name = mb_substr($person['full_name'] ?? '', 0, 160);
            $number = mb_substr($person['id_no'] ?? '', 0, 60);
            $old = $saved[$person['person_id'] ?? ''] ?? null;
            if (! in_array($kind, self::KINDS, true) || $name === '' || ($number === '' && $old === null)) {
                throw new RuleViolation(__('Write the name and the ID number of each senior citizen or PWD, as printed on the ID.'), field: "people.$index.id_no");
            }
            $stored = $number !== '' ? (string) $this->crypto->encrypt($number) : (string) $old;
            $plain = mb_strtoupper((string) preg_replace('/[^\pL\pN]/u', '', $number !== '' ? $number : (string) $this->crypto->decrypt($old)));
            if (in_array($plain, $numbers, true)) {
                throw new RuleViolation(__('The same ID number is on the list twice.'), field: "people.$index.id_no");
            }
            $numbers[] = $plain;
            $rows[] = [(string) Str::uuid(), $billType, $billId, $kind, $name, $stored, $userId, date('Y-m-d H:i:s')];
        }
        if (count($rows) > $sharing) {
            throw new RuleViolation(__('There are more seniors and PWDs on the list than people sharing. Correct the number of people first.'), field: 'sharing');
        }
        Db::exec('DELETE FROM senior_pwd_guests WHERE bill_type = ? AND bill_id = ?', [$billType, $billId]);
        foreach ($rows as $row) {
            Db::exec('INSERT INTO senior_pwd_guests (person_id, bill_type, bill_id, kind, full_name, id_no, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', $row);
        }

        return count($rows);
    }

    /**
     * Give the discount on a stay, change it, or take it off again (no people). Every room night, posted already or
     * later, gets it, and every charge marked as used only by the senior or PWD.
     *
     * @param  array<string, mixed>  $res
     * @param  array<array-key, mixed>  $people
     * @return float the discount and VAT now off the stay
     */
    public function saveOnStay(array $res, array $people, int $sharing, string $userId): float
    {
        $id = (string) $res['reservation_id'];
        $sharing = max(1, min(20, $sharing));
        $count = Db::tx(function () use ($id, $people, $sharing, $userId): int {
            $this->lockInHouse($id);
            $count = $this->savePeople(self::STAY, $id, $people, $sharing, $userId);
            Db::exec('UPDATE hotel_reservations SET benefit_count = ?, benefit_sharing = ? WHERE reservation_id = ?', [$count, $count > 0 ? $sharing : 0, $id]);
            $this->syncStay($id);

            return $count;
        });
        $amount = $this->onStay($id);
        $this->audit->log('core1.senior_pwd', ['res_no' => $res['res_no'], 'people' => $count, 'sharing' => $sharing, 'amount' => $amount]);

        return $amount;
    }

    /**
     * Mark a charge on the folio as used only by the senior or PWD (their own laundry or airport ride), or not.
     *
     * @param  array<string, mixed>  $res
     */
    public function markOwnUse(array $res, string $itemId, bool $ownUse): void
    {
        $id = (string) $res['reservation_id'];
        Db::tx(function () use ($id, $itemId, $ownUse): void {
            if ((int) $this->lockInHouse($id)['benefit_count'] === 0) {
                throw new RuleViolation(__('Add the senior citizen or PWD to this stay first.'));
            }
            $item = Db::one('SELECT kind, amount, source FROM hotel_folio_items WHERE item_id = ? AND reservation_id = ?', [$itemId, $id]);
            if (! $item || ! in_array($item['kind'], HotelOperations::CHARGE_KINDS, true) || (float) $item['amount'] <= 0 || $item['source'] === self::BILL) {
                throw new RuleViolation(__('Only an extra charge can get this discount here. Room nights get it by themselves, and a restaurant bill gets it at the POS.'));
            }
            Db::exec('UPDATE hotel_folio_items SET own_use = ? WHERE item_id = ?', [$ownUse ? 1 : 0, $itemId]);
            $this->syncStay($id);
        });
    }

    /**
     * Bring the discount lines of a stay in line with its charges and the people on it: each charge should have
     * exactly its discount, so only the difference is posted. Safe to run at any time.
     */
    public function syncStay(string $reservationId): void
    {
        Db::tx(function () use ($reservationId): void {
            $stay = $this->lockInHouse($reservationId);
            $charges = Db::all(
                "SELECT c.item_id, c.description, c.amount, c.posted_date, c.source, c.own_use, COALESCE(SUM(b.benefit_net), 0) AS net,
                        COALESCE(SUM(b.benefit_vat), 0) AS vat, COALESCE(SUM(b.benefit_discount), 0) AS discount
                   FROM hotel_folio_items c LEFT JOIN hotel_folio_items b ON b.benefit_of = c.item_id
                  WHERE c.reservation_id = ? AND c.benefit_of IS NULL AND (c.source = 'Room night' OR c.own_use = 1 OR b.item_id IS NOT NULL)
                  GROUP BY c.item_id, c.description, c.amount, c.posted_date, c.source, c.own_use ORDER BY c.posted_date",
                [$reservationId],
            );
            $people = (int) $stay['benefit_count'];
            foreach ($charges as $charge) {
                $share = match (true) {
                    $people === 0 => 0.0,
                    $charge['source'] === 'Room night' => self::share((float) $charge['amount'], $people, (int) $stay['benefit_sharing']),
                    default => (int) $charge['own_use'] === 1 ? (float) $charge['amount'] : 0.0,
                };
                $due = $this->split($share);
                $net = round($due['net'] - (float) $charge['net'], 2);
                $vat = round($due['vat'] - (float) $charge['vat'], 2);
                $discount = round($due['discount'] - (float) $charge['discount'], 2);
                if (abs($vat) < 0.005 && abs($discount) < 0.005) {
                    continue;
                }
                $this->folio->post($stay, self::FOLIO_KIND, ($vat + $discount > 0 ? 'Senior/PWD: 20% off and no VAT · ' : 'Senior/PWD discount changed · ').$charge['description'], -($vat + $discount), [
                    'source' => 'Senior/PWD',
                    'date' => (string) $charge['posted_date'],
                    'revenue' => [['2200', -$vat, null, false], [self::ACCOUNT, -$discount, $this->folio->department(), false]],
                    'benefit' => ['benefit_of' => $charge['item_id'], 'benefit_net' => $net, 'benefit_vat' => $vat, 'benefit_discount' => $discount],
                ]);
            }
        });
    }

    /** What the discount takes off a stay so far. */
    public function onStay(string $reservationId): float
    {
        return round(-(float) Db::val('SELECT COALESCE(SUM(amount), 0) FROM hotel_folio_items WHERE reservation_id = ? AND benefit_of IS NOT NULL', [$reservationId]), 2);
    }

    /**
     * The sales to seniors and PWDs from $from to $to, one row per bill or stay, for the BIR record. The ID numbers are
     * masked unless $showIds.
     *
     * @return array{rows: array<int, array<string, mixed>>, net: float, vat: float, discount: float}
     */
    public function report(string $from, string $to, bool $showIds): array
    {
        $rows = Db::all(
            "SELECT 'rest_orders' AS bill_type, o.order_id AS bill_id, o.order_no AS bill_no, DATE(o.closed_at) AS sale_date, o.benefit_net AS net, o.benefit_vat AS vat, o.benefit_discount AS discount
               FROM rest_orders o WHERE o.benefit_count > 0 AND o.status IN ('Paid', 'Charged to room') AND DATE(o.closed_at) BETWEEN ? AND ?
             UNION ALL
             SELECT 'hotel_reservations', r.reservation_id, r.res_no, MAX(f.posted_date), SUM(f.benefit_net), SUM(f.benefit_vat), SUM(f.benefit_discount)
               FROM hotel_folio_items f JOIN hotel_reservations r ON r.reservation_id = f.reservation_id
              WHERE f.benefit_of IS NOT NULL AND f.posted_date BETWEEN ? AND ?
              GROUP BY r.reservation_id, r.res_no HAVING ABS(SUM(f.benefit_net)) >= 0.005
              ORDER BY sale_date, bill_no",
            [$from, $to, $from, $to],
        );
        $people = [];
        foreach (array_chunk(array_column($rows, 'bill_id'), 500) as $ids) {
            foreach (Db::all('SELECT bill_type, bill_id, kind, full_name, id_no FROM senior_pwd_guests WHERE bill_id IN ('.implode(', ', array_fill(0, count($ids), '?')).') ORDER BY full_name', $ids) as $person) {
                $number = $this->crypto->decrypt($person['id_no']);
                $people[$person['bill_type'].$person['bill_id']][] = ['kind' => $person['kind'], 'full_name' => $person['full_name'], 'id_no' => $showIds ? (string) $number : $this->crypto->mask($number)];
            }
        }
        $rows = array_map(static fn (array $row): array => $row + ['people' => $people[$row['bill_type'].$row['bill_id']] ?? []], $rows);

        return ['rows' => $rows] + array_map(static fn (string $column): float => round(array_sum(array_map('floatval', array_column($rows, $column))), 2),
            ['net' => 'net', 'vat' => 'vat', 'discount' => 'discount']);
    }

    /** @return array<string, mixed> the stay, locked inside Db::tx() */
    private function lockInHouse(string $reservationId): array
    {
        $stay = (array) LaravelDB::table('hotel_reservations')->where('reservation_id', $reservationId)->lockForUpdate()->first();
        if (($stay['status'] ?? '') !== 'Checked in') {
            throw new RuleViolation(__('This guest is not in house.'));
        }

        return $stay;
    }
}
