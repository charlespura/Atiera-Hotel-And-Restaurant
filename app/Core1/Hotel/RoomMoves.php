<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\JournalPoster;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Lookups;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Str;

/**
 * Moving a guest to another room during the stay. Nights before today stay on the bill at the old price; from tonight
 * (or tomorrow, when tonight is already charged) the guest pays the old rate or the new room's rate.
 */
final class RoomMoves
{
    public function __construct(
        private HotelOperations $hotel,
        private HousekeepingService $housekeeping,
        private Notifier $notifier,
        private AuditTrail $audit,
    ) {}

    /**
     * The clean, free rooms a guest can move to, with each one's rate for the nights left.
     *
     * @param  array<string, mixed>  $res
     * @return list<array<string, mixed>>
     */
    public function choices(array $res, string $today): array
    {
        if ($res['status'] !== 'Checked in') {
            return [];
        }
        $guests = (int) $res['adults'] + (int) $res['children'];
        $departure = (string) $res['departure'];
        $types = [];
        foreach (Db::all('SELECT type_id, name, max_guests FROM hotel_room_types WHERE is_active = 1 OR type_id = ?', [$res['type_id']]) as $type) {
            $id = (string) $type['type_id'];
            if ($id !== (string) $res['type_id'] && ($guests > (int) $type['max_guests'] || $this->hotel->available($id, $today, $departure) < 1)) {
                continue;
            }
            $types[$id] = ['name' => $type['name'], 'rate' => $this->rate($id, $res, $today)];
        }
        $rooms = Db::all(
            "SELECT rm.room_id, rm.room_no, rm.type_id, rm.housekeeping_status FROM hotel_rooms rm
              WHERE rm.is_active = 1 AND rm.housekeeping_status IN ('Clean', 'Inspected') AND rm.room_id <> ?
                AND NOT EXISTS (SELECT 1 FROM hotel_reservations r WHERE r.room_id = rm.room_id AND r.reservation_id <> ?
                    AND (r.status = 'Checked in' OR (r.status = 'Confirmed' AND r.arrival < ? AND r.departure > ?)))
              ORDER BY rm.room_no",
            [(string) $res['room_id'], $res['reservation_id'], $departure, $today],
        );
        $choices = [];
        foreach ($rooms as $room) {
            if (isset($types[$room['type_id']])) {
                $choices[] = $room + ['type_name' => $types[$room['type_id']]['name'], 'rate' => $types[$room['type_id']]['rate'], 'same_type' => $room['type_id'] === $res['type_id']];
            }
        }
        usort($choices, static fn (array $a, array $b): int => $b['same_type'] <=> $a['same_type']);

        return $choices;
    }

    /** @return array<int, array<string, mixed>> the moves of a stay, latest first */
    public function history(string $reservationId): array
    {
        return Db::all(
            'SELECT m.move_id, m.moved_at, m.reason, m.old_rate, m.new_rate, m.needs_repair, a.room_no AS from_room, b.room_no AS to_room, u.username AS moved_by_name
               FROM hotel_room_moves m JOIN hotel_rooms a ON a.room_id = m.from_room_id JOIN hotel_rooms b ON b.room_id = m.to_room_id
               LEFT JOIN users u ON u.user_id = m.moved_by
              WHERE m.reservation_id = ? ORDER BY m.moved_at DESC',
            [$reservationId],
        );
    }

    /**
     * @param  array<string, mixed>  $res
     * @param  array{room_id: string, reason: string, new_rate: bool, needs_repair: bool}  $in  new_rate: charge the new room's
     *                                                                                          rate; needs_repair: the old room goes out of order
     * @return array{room_no: string, rate: float}
     */
    public function move(array $res, array $in, string $userId, string $today): array
    {
        $reason = mb_substr(trim($in['reason']), 0, 255);
        $room = Db::one('SELECT rm.*, t.name AS type_name, t.max_guests FROM hotel_rooms rm JOIN hotel_room_types t ON t.type_id = rm.type_id WHERE rm.room_id = ? AND rm.is_active = 1', [$in['room_id']]);
        if ($res['status'] !== 'Checked in' || empty($res['room_id'])) {
            throw new RuleViolation(__('This guest is not in house.'));
        }
        if (! $room || $room['room_id'] === $res['room_id']) {
            throw new RuleViolation(__('Choose the room the guest moves to.'), field: 'room_id');
        }
        if ($reason === '') {
            throw new RuleViolation(__('Write why the guest moves.'), field: 'reason');
        }
        $guests = (int) $res['adults'] + (int) $res['children'];
        if ($room['type_id'] !== $res['type_id'] && $guests > (int) $room['max_guests']) {
            throw new RuleViolation(__(':value1 sleeps up to :value2 guests.', ['value1' => $room['type_name'], 'value2' => (int) $room['max_guests']]), field: 'room_id');
        }

        $rate = Db::tx(function () use ($res, $room, $in, $reason, $userId, $today): float {
            $id = (string) $res['reservation_id'];
            // Always the same order (types, rooms, stay), so two desks wait for each other instead of blocking.
            $types = array_unique([(string) $res['type_id'], (string) $room['type_id']]);
            $rooms = [(string) $res['room_id'], (string) $room['room_id']];
            sort($types);
            sort($rooms);
            array_walk($types, fn (string $type) => $this->hotel->lockType($type));
            array_walk($rooms, fn (string $one) => $this->hotel->lockRoom($one));
            $now = $this->hotel->lockReservation($id);
            if ($now['status'] !== 'Checked in' || $now['room_id'] !== $res['room_id']) {
                throw new RuleViolation(__('This stay was just changed at another desk. Open it again.'));
            }
            $departure = (string) $now['departure'];
            $status = (string) Db::val('SELECT housekeeping_status FROM hotel_rooms WHERE room_id = ?', [$room['room_id']]);
            if (! in_array($status, ['Clean', 'Inspected'], true)) {
                throw new RuleViolation(__('Room :value1 is :value2. Choose a clean room or ask housekeeping.', ['value1' => $room['room_no'], 'value2' => strtolower($status)]), field: 'room_id');
            }
            if (Db::val("SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status = 'Checked in'", [$room['room_id']])
                || ! $this->hotel->roomFree((string) $room['room_id'], $today, $departure, $id)) {
                throw new RuleViolation(__('Room :value1 is occupied or booked for part of this stay.', ['value1' => $room['room_no']]), field: 'room_id');
            }
            if ($room['type_id'] !== $now['type_id'] && $this->hotel->available((string) $room['type_id'], $today, $departure, $id) < 1) {
                throw new RuleViolation(__('Every :value1 is booked on a night of this stay. Choose another room.', ['value1' => $room['type_name']]), field: 'room_id');
            }

            $this->hotel->postRoomNights($now + ['room_no' => $res['room_no'], 'guest_name' => $res['guest_name']], $today);
            $rate = $in['new_rate'] ? $this->rate((string) $room['type_id'], $now, $today) : (float) $now['rate'];
            $charged = Db::one("SELECT COUNT(*) AS nights, COALESCE(SUM(amount), 0) AS amount FROM hotel_folio_items WHERE reservation_id = ? AND source = 'Room night'", [$id]) ?? [];
            $left = max(0, $this->hotel->nights((string) $now['arrival'], $departure) - (int) ($charged['nights'] ?? 0));
            Db::exec('UPDATE hotel_reservations SET room_id = ?, type_id = ?, rate = ?, stay_total = ? WHERE reservation_id = ?',
                [$room['room_id'], $room['type_id'], $rate, JournalPoster::round((float) ($charged['amount'] ?? 0) + $rate * $left), $id]);
            Db::exec('INSERT INTO hotel_room_moves (move_id, reservation_id, from_room_id, to_room_id, old_rate, new_rate, reason, needs_repair, moved_by, moved_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [(string) Str::uuid(), $id, $now['room_id'], $room['room_id'], $now['rate'], $rate, $reason, $in['needs_repair'] ? 1 : 0, $userId, date('Y-m-d H:i:s')]);
            if ($in['needs_repair']) {
                $this->housekeeping->setRoomStatus((string) $now['room_id'], 'Out of order', $reason);
            } else {
                Db::exec("UPDATE hotel_rooms SET housekeeping_status = 'Dirty' WHERE room_id = ? AND housekeeping_status <> 'Out of order'", [$now['room_id']]);
            }
            $this->hotel->createHousekeepingTask((string) $now['room_id'], $today, Lookups::typeSystemName('housekeeping_task', 'checkout') ?? 'Checkout clean', 'Guest moved to room '.$room['room_no']);

            return $rate;
        });

        $this->notifier->permission('housekeeping.manage', null, 'hotel_hk_tasks', (string) $res['room_id'], $in['needs_repair'] ? 'Room to repair and clean' : 'Room to clean',
            'The guest of room '.$res['room_no'].' moved to room '.$room['room_no'].'. Reason: '.$reason.($in['needs_repair'] ? '. The room is out of order until it is fixed.' : ''));
        $this->audit->log('core1.room_move', ['res_no' => $res['res_no'], 'from' => $res['room_no'], 'to' => $room['room_no'], 'old_rate' => (float) $res['rate'], 'new_rate' => $rate, 'reason' => $reason]);

        return ['room_no' => (string) $room['room_no'], 'rate' => $rate];
    }

    /**
     * A room type's average rate for the nights of the stay not charged yet.
     *
     * @param  array<string, mixed>  $res
     */
    private function rate(string $typeId, array $res, string $today): float
    {
        $tonight = Db::val("SELECT 1 FROM hotel_folio_items WHERE reservation_id = ? AND source = 'Room night' AND source_id = ?", [$res['reservation_id'], $today]);
        $from = $tonight ? date('Y-m-d', (int) strtotime("$today +1 day")) : $today;
        $quote = $this->hotel->quote($typeId, $from, (string) $res['departure'], (int) $res['adults'] + (int) $res['children']);

        return $quote['nights'] > 0 ? $quote['rate'] : (float) $res['rate'];
    }
}
