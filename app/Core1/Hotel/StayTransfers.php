<?php

namespace App\Core1\Hotel;

use App\Support\Db;
use App\Support\Format;
use App\Support\Lookups;
use App\Support\Notifications\Notifier;

/**
 * The fee of a guest's airport transfer on the bill of their stay. It goes on the bill when the trip finishes, or at
 * check-out when the guest leaves first (the ride to the airport usually ends after that). A transfer is charged once,
 * whichever comes first, and a charged transfer that is then cancelled or rejected comes off the bill again.
 *
 * @phpstan-type Transfer array{trip_id: string, trip_no: string, trip_type: string, reservation_id: string, pickup: string, destination: string, depart_at: string, charge_amount: string}
 */
final class StayTransfers
{
    private const SOURCE = 'fleet_trips';

    private const TAKEN_OFF = 'fleet_trips_off';

    public function __construct(
        private Folio $folio,
        private HotelOperations $hotel,
        private Notifier $notifier,
    ) {}

    /**
     * The transfers of these stays that are still to finish and not on the bill yet.
     *
     * @param  list<string>  $reservationIds
     * @return array<string, list<Transfer>> by reservation id
     */
    public function open(array $reservationIds): array
    {
        $open = [];
        foreach (array_chunk($reservationIds, 500) as $ids) {
            $trips = Db::all(
                'SELECT t.trip_id, t.trip_no, t.trip_type, t.reservation_id, t.pickup, t.destination, t.depart_at, t.charge_amount FROM fleet_trips t
                  WHERE t.reservation_id IN ('.implode(', ', array_fill(0, count($ids), '?')).") AND t.charge_amount > 0 AND t.status IN ('Requested', 'Approved', 'Dispatched')
                    AND NOT EXISTS (SELECT 1 FROM hotel_folio_items f WHERE f.reservation_id = t.reservation_id AND f.source = ? AND f.source_id = t.trip_id)
                  ORDER BY t.depart_at, t.trip_no",
                [...$ids, self::SOURCE],
            );
            foreach ($trips as $trip) {
                if ($this->hasFee($trip)) {
                    /** @var Transfer $trip */
                    $open[(string) $trip['reservation_id']][] = $trip;
                }
            }
        }

        return $open;
    }

    /** @param array<string, mixed> $trip */
    public function hasFee(array $trip): bool
    {
        return ! empty($trip['reservation_id']) && (float) $trip['charge_amount'] > 0
            && Lookups::typeBehavior('fleet_trip_type', (string) $trip['trip_type']) === 'guest_transfer';
    }

    /**
     * Put a transfer's fee on the bill; a second time changes nothing.
     *
     * @param  array<string, mixed>  $res
     * @param  array<string, mixed>  $trip
     */
    public function charge(array $res, array $trip): void
    {
        $this->folio->post($res, 'Transport', 'Transfer '.$trip['trip_no'].': '.$trip['pickup'].' → '.$trip['destination'],
            (float) $trip['charge_amount'], ['source' => self::SOURCE, 'source_id' => $trip['trip_id']]);
    }

    /**
     * The trip finished: charge its fee when check-out did not already. Call inside Db::tx().
     *
     * @param  array<string, mixed>  $trip
     * @return bool true when the fee is on the bill
     */
    public function finished(array $trip): bool
    {
        if (! $this->hasFee($trip)) {
            return false;
        }
        $id = (string) $trip['reservation_id'];
        // The lock makes a check-out at the same moment wait, so the fee is on the bill before or after it, never lost.
        $this->hotel->lockReservation($id);
        $res = $this->hotel->findReservation($id);
        if ($res === null || ! in_array($res['status'], ['Confirmed', 'Checked in', 'Checked out'], true)) {
            return false;
        }
        $late = $res['status'] === 'Checked out' && $this->line($id, self::SOURCE, (string) $trip['trip_id']) === null;
        $this->charge($res, $trip);
        if ($late) {
            // Only a stay checked out before the fee was collected at check-out gets here.
            $this->tellDesk($id, 'Transfer fee to collect', $res['guest_name'].' ('.$res['res_no'].') checked out before transfer '.$trip['trip_no'].' finished. '
                .Format::money($trip['charge_amount']).' is on the bill, not paid yet.');
        }

        return true;
    }

    /**
     * The trip was cancelled or rejected: take a fee that was already charged off the bill, with the senior/PWD
     * discount it had. Call inside Db::tx().
     *
     * @param  array<string, mixed>  $trip
     */
    public function calledOff(array $trip): void
    {
        $id = (string) ($trip['reservation_id'] ?? '');
        if ($id === '' || (float) $trip['charge_amount'] <= 0) {
            return;
        }
        $this->hotel->lockReservation($id);
        $res = $this->hotel->findReservation($id);
        $charge = $this->line($id, self::SOURCE, (string) $trip['trip_id']);
        if ($res === null || $charge === null) {
            return;
        }
        $this->folio->post($res, 'Transport', 'Transfer '.$trip['trip_no'].' cancelled', -(float) $charge['amount'], ['source' => self::TAKEN_OFF, 'source_id' => $trip['trip_id']]);
        $off = Db::one('SELECT COALESCE(SUM(benefit_net), 0) AS net, COALESCE(SUM(benefit_vat), 0) AS vat, COALESCE(SUM(benefit_discount), 0) AS discount FROM hotel_folio_items WHERE benefit_of = ?', [$charge['item_id']]);
        $vat = (float) ($off['vat'] ?? 0);
        $discount = (float) ($off['discount'] ?? 0);
        if (abs($vat) + abs($discount) >= 0.005) {
            $this->folio->post($res, SeniorPwdDiscount::FOLIO_KIND, 'Senior/PWD discount changed · Transfer '.$trip['trip_no'].' cancelled', $vat + $discount, [
                'source' => 'Senior/PWD',
                'revenue' => [['2200', $vat, null, false], [SeniorPwdDiscount::ACCOUNT, $discount, $this->folio->department(), false]],
                'benefit' => ['benefit_of' => $charge['item_id'], 'benefit_net' => -(float) $off['net'], 'benefit_vat' => -$vat, 'benefit_discount' => -$discount],
            ]);
        }
        Db::exec('UPDATE hotel_folio_items SET own_use = 0 WHERE item_id = ?', [$charge['item_id']]);
        if ($res['status'] === 'Checked out' && $this->folio->balance($id) < 0) {
            $this->tellDesk($id, 'Transfer fee to refund', 'Transfer '.$trip['trip_no'].' of '.$res['guest_name'].' ('.$res['res_no'].') was cancelled after check-out. '
                .'Refund '.Format::money(-$this->folio->balance($id)).' at the front desk.');
        }
    }

    /** @return ?array<string, mixed> */
    private function line(string $reservationId, string $source, string $sourceId): ?array
    {
        return Db::one('SELECT item_id, amount FROM hotel_folio_items WHERE reservation_id = ? AND source = ? AND source_id = ?', [$reservationId, $source, $sourceId]);
    }

    private function tellDesk(string $reservationId, string $title, string $message): void
    {
        $this->notifier->permission('frontdesk.manage', null, 'hotel_reservations', $reservationId, $title, $message, ['action' => true]);
    }
}
