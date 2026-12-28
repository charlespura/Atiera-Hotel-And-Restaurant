<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\JournalPoster;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Lookups;
use Illuminate\Support\Str;

/**
 * The paper bill of a stay: "Bill so far" while the guest is in house, and the final bill after check-out. It only
 * reads the folio and its journal entries. Every print is kept, and a second copy of a final bill says "Reprint".
 *
 * @phpstan-type BillRow array{date: string, text: string, amount: float}
 * @phpstan-type Bill array{charges: list<BillRow>, off: list<array{text: string, amount: float}>, payments: list<BillRow>, charged: float, vat: float, paid: float,
 *     balance: float, nights: int, nights_amount: float, total: float, due: float, trips: list<BillRow>}
 */
final class StayBill
{
    public const SO_FAR = 'Bill so far';

    public const FINAL = 'Final bill';

    private const PAPERS = ['Checked in' => self::SO_FAR, 'Checked out' => self::FINAL];

    private const PAID = ['Payment', 'Deposit', 'Refund', 'City ledger'];

    public function __construct(
        private HotelOperations $hotel,
        private HotelQueries $queries,
        private FrontDeskService $frontDesk,
        private SeniorPwdDiscount $seniorPwd,
        private HotelDetails $details,
        private AuditTrail $audit,
    ) {}

    /** Record one more printed copy of this stay's bill. @return string its print_id, for paper() */
    public function print(string $reservationId, string $userId): string
    {
        [$id, $resNo, $paper, $copy, $bill] = Db::tx(function () use ($reservationId, $userId): array {
            // The lock gives two desks printing at once different copy numbers.
            $this->hotel->lockReservation($reservationId);
            $res = $this->hotel->findReservation($reservationId) ?? throw new RuleViolation(__('Reservation not found.'));
            $paper = self::PAPERS[$res['status']] ?? throw new RuleViolation(__('The bill can be printed once the guest has checked in.'));
            $now = date('Y-m-d H:i:s');
            $bill = $this->bill($res, $paper, substr($now, 0, 10));
            $copy = 1 + (int) Db::val('SELECT COALESCE(MAX(copy_no), 0) FROM hotel_bill_prints WHERE reservation_id = ? AND paper = ?', [$reservationId, $paper]);
            $id = (string) Str::uuid();
            Db::exec('INSERT INTO hotel_bill_prints (print_id, reservation_id, paper, copy_no, total, balance, printed_by, printed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $reservationId, $paper, $copy, $bill['total'], $bill['due'], $userId, $now]);

            return [$id, (string) $res['res_no'], $paper, $copy, $bill];
        });
        $this->audit->log('core1.bill.print', ['res_no' => $resNo, 'type' => $paper, 'copy' => $copy, 'total' => $bill['total'], 'balance' => $bill['due']]);

        return $id;
    }

    /**
     * Everything on one printed copy. When the bill changed after it was printed, this copy cannot be opened again: it
     * would show other amounts than the paper the guest has.
     *
     * @return array{paper: string, copy: int, printed_at: string, printed_by: string, hotel: array{name: string, address: string, tin: string}, stay: array<string, mixed>,
     *     nights: int, people: array<int, array<string, mixed>>, bill: Bill}
     */
    public function paper(string $reservationId, string $printId): array
    {
        $print = Db::one('SELECT * FROM hotel_bill_prints WHERE print_id = ? AND reservation_id = ?', [$printId, $reservationId]);
        $res = $print === null ? null : $this->hotel->findReservation($reservationId);
        if ($print === null || $res === null) {
            throw new RuleViolation(__('This printed bill was not found.'));
        }
        $paper = (string) $print['paper'];
        $bill = $this->bill($res, $paper, substr((string) $print['printed_at'], 0, 10));
        if ((self::PAPERS[$res['status']] ?? null) !== $paper || abs($bill['total'] - (float) $print['total']) >= 0.01 || abs($bill['due'] - (float) $print['balance']) >= 0.01) {
            throw new RuleViolation(__('The bill changed after this copy. Print it again.'));
        }

        return [
            'paper' => $paper,
            'copy' => (int) $print['copy_no'],
            'printed_at' => (string) $print['printed_at'],
            'printed_by' => $this->nameOf((string) $print['printed_by']),
            'hotel' => $this->details->forPaper(),
            'stay' => $res,
            'nights' => $this->hotel->nights((string) $res['arrival'], (string) $res['departure']),
            'people' => (int) $res['benefit_count'] > 0 ? $this->seniorPwd->people(SeniorPwdDiscount::STAY, $reservationId) : [],
            'bill' => $bill,
        ];
    }

    /**
     * @param  array<string, mixed>  $res
     * @return Bill
     */
    private function bill(array $res, string $paper, string $day): array
    {
        $id = (string) $res['reservation_id'];
        $charges = $payments = $nights = $off = [];
        $sums = ['charged' => 0.0, 'paid' => 0.0, 'vat_off' => 0.0, 'senior' => 0.0, 'discount' => 0.0, 'points' => 0.0];
        foreach ($this->queries->folioItems($id) as $item) {
            $amount = (float) $item['amount'];
            if (in_array($item['kind'], self::PAID, true)) {
                $payments[] = ['date' => (string) $item['posted_date'], 'text' => $this->paymentText($item), 'amount' => -$amount];
                $sums['paid'] -= $amount;

                continue;
            }
            $sums['charged'] += $amount;
            if ($item['source'] === 'Room night') {
                $nights[] = $item['source_id'];
            }
            if ($item['kind'] === SeniorPwdDiscount::FOLIO_KIND) {
                $sums['vat_off'] += (float) $item['benefit_vat'];
                $sums['senior'] += (float) $item['benefit_discount'];
            } elseif ($item['kind'] === 'Discount') {
                // The reason staff typed is for the hotel, so the guest reads only "Discount".
                $sums[in_array($item['source'], ['loyalty_codes', 'loyalty_return'], true) ? 'points' : 'discount'] -= $amount;
            } else {
                $charges[] = ['date' => (string) $item['posted_date'], 'text' => $this->chargeText($item), 'amount' => $amount];
            }
        }
        foreach (['discount' => __('Discount'), 'vat_off' => __('Senior/PWD: no VAT'), 'senior' => __('Senior/PWD: 20% off'), 'points' => __('Loyalty points')] as $key => $text) {
            if (abs($sums[$key]) >= 0.005) {
                $off[] = ['text' => $text, 'amount' => -JournalPoster::round($sums[$key])];
            }
        }

        $charged = JournalPoster::round($sums['charged']);
        $paid = JournalPoster::round($sums['paid']);
        $balance = JournalPoster::round($charged - $paid);
        $soFar = $paper === self::SO_FAR;
        // The same sum the front desk screen shows as "To pay when leaving".
        $due = $soFar ? $this->frontDesk->due(['balance' => $balance, 'nights_charged' => implode(',', $nights)] + $res, $day) : ['nights' => 0, 'amount' => 0.0, 'total' => $balance];

        return [
            'charges' => $charges, 'off' => $off, 'payments' => $payments, 'charged' => $charged, 'vat' => $this->vat($id), 'paid' => $paid, 'balance' => $balance,
            'nights' => $due['nights'], 'nights_amount' => $due['amount'], 'total' => JournalPoster::round($charged + $due['amount']), 'due' => $due['total'],
            'trips' => $soFar ? $this->openTrips($id) : [],
        ];
    }

    /** The VAT in the charges, read from their journal entries, so the bill says what the books say. */
    private function vat(string $reservationId): float
    {
        return JournalPoster::round(Db::val(
            "SELECT COALESCE(SUM(l.credit - l.debit), 0) FROM hotel_folio_items f JOIN fin_journal_lines l ON l.entry_id = f.entry_id
              WHERE f.reservation_id = ? AND l.account_code = '2200'",
            [$reservationId],
        ));
    }

    /** @return list<BillRow> transfers with a fee that goes on the bill only when the trip is finished */
    private function openTrips(string $reservationId): array
    {
        $trips = array_filter(
            Db::all("SELECT trip_no, trip_type, depart_at, charge_amount FROM fleet_trips WHERE reservation_id = ? AND charge_amount > 0 AND status IN ('Requested', 'Approved', 'Dispatched') ORDER BY depart_at", [$reservationId]),
            static fn (array $trip): bool => Lookups::typeBehavior('fleet_trip_type', (string) $trip['trip_type']) === 'guest_transfer',
        );

        return array_values(array_map(static fn (array $trip): array => [
            'date' => (string) $trip['depart_at'], 'text' => __('Transfer :number', ['number' => (string) $trip['trip_no']]), 'amount' => (float) $trip['charge_amount'],
        ], $trips));
    }

    /** @param array<string, mixed> $item */
    private function chargeText(array $item): string
    {
        $text = (string) $item['description'];
        $kind = (string) $item['kind'];

        // What the desk typed ("Barong, dry clean") needs its kind in front; other lines already say what they are.
        return $item['source'] === 'manual' && $kind !== 'Other' && ! str_starts_with($text, $kind) ? __($kind).': '.$text : $text;
    }

    /** @param array<string, mixed> $item */
    private function paymentText(array $item): string
    {
        if ($item['kind'] === 'City ledger') {
            return (string) preg_replace('/^Moved to /', __('Billed to').' ', (string) $item['description']);
        }

        return implode(' · ', array_filter([__((string) $item['kind']), $item['method'] ? __((string) $item['method']) : null, $item['reference_no']]));
    }

    private function nameOf(string $userId): string
    {
        $row = Db::one('SELECT u.username, e.first_name, e.last_name FROM users u LEFT JOIN employees e ON e.user_id = u.user_id WHERE u.user_id = ?', [$userId]);

        return $row === null ? '' : (trim($row['first_name'].' '.$row['last_name']) ?: (string) $row['username']);
    }
}
