<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\JournalPoster;
use App\Support\Db;
use App\Support\Format;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

/** Shared CORE1 hotel queries, quoting, overbooking locks, folio room-night posting, and housekeeping tasks. */
final class HotelOperations
{
    public const SOURCES = ['Walk-in', 'Phone', 'Email', 'Online', 'Travel agency', 'Corporate'];

    public const PAY_METHODS = ['Cash', 'Card', 'E-wallet', 'Bank transfer'];

    public const CHARGE_KINDS = ['Restaurant', 'Minibar', 'Transport', 'Laundry', 'Other'];

    public function __construct(
        private Folio $folio,
        private JournalPoster $journals,
        private SeniorPwdDiscount $seniorPwd,
    ) {}

    public function nights(string $arrival, string $departure): int
    {
        return max(0, (int) round((strtotime($departure) - strtotime($arrival)) / 86400));
    }

    public function rateFor(string $typeId, string $date): float
    {
        $season = Db::val(
            'SELECT rate FROM hotel_rates WHERE type_id = ? AND ? BETWEEN start_date AND end_date ORDER BY start_date DESC LIMIT 1',
            [$typeId, $date],
        );

        return (float) ($season ?? Db::val('SELECT base_rate FROM hotel_room_types WHERE type_id = ?', [$typeId]) ?? 0);
    }

    /** @return array{nights: int, total: float, rate: float, fits: bool} */
    public function quote(string $typeId, string $arrival, string $departure, int $guests = 2): array
    {
        $nights = $this->nights($arrival, $departure);
        $type = Db::one('SELECT max_guests, extra_person_rate FROM hotel_room_types WHERE type_id = ?', [$typeId]);
        $extra = max(0, $guests - 2) * (float) ($type['extra_person_rate'] ?? 0);
        $total = 0.0;
        for ($i = 0; $i < $nights; $i++) {
            $total += $this->rateFor($typeId, date('Y-m-d', (int) strtotime("$arrival +$i day"))) + $extra;
        }

        return [
            'nights' => $nights,
            'total' => JournalPoster::round($total),
            'rate' => $nights ? JournalPoster::round($total / $nights) : 0.0,
            'fits' => ! $type || $guests <= (int) $type['max_guests'],
        ];
    }

    public function available(string $typeId, string $arrival, string $departure, ?string $exceptReservation = null): int
    {
        $rooms = (int) Db::val(
            "SELECT COUNT(*) FROM hotel_rooms WHERE type_id = ? AND is_active = 1 AND housekeeping_status <> 'Out of order'",
            [$typeId],
        );
        $holds = Db::all(
            "SELECT arrival, departure FROM hotel_reservations WHERE type_id = ? AND status IN ('Confirmed', 'Checked in')
              AND arrival < ? AND departure > ? AND reservation_id <> ?",
            [$typeId, $departure, $arrival, (string) $exceptReservation],
        );
        $free = $rooms;
        for ($d = $arrival; $d < $departure; $d = date('Y-m-d', (int) strtotime("$d +1 day"))) {
            $taken = count(array_filter($holds, static fn (array $h): bool => $h['arrival'] <= $d && $h['departure'] > $d));
            $free = min($free, $rooms - $taken);
        }

        return max(0, $free);
    }

    public function roomFree(string $roomId, string $arrival, string $departure, ?string $exceptReservation = null): bool
    {
        return ! Db::val(
            "SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status IN ('Confirmed', 'Checked in') AND arrival < ? AND departure > ? AND reservation_id <> ? LIMIT 1",
            [$roomId, $departure, $arrival, (string) $exceptReservation],
        );
    }

    /** Lock a room type first inside Db::tx() so concurrent saves queue behind it. */
    public function lockType(string $typeId): void
    {
        LaravelDB::table('hotel_room_types')->where('type_id', $typeId)->lockForUpdate()->value('type_id');
    }

    /** Lock one room inside Db::tx() after any room-type lock. */
    public function lockRoom(string $roomId): void
    {
        LaravelDB::table('hotel_rooms')->where('room_id', $roomId)->lockForUpdate()->value('room_id');
    }

    /** @return array<string, mixed> */
    public function lockReservation(string $id): array
    {
        $row = LaravelDB::table('hotel_reservations')->where('reservation_id', $id)->lockForUpdate()->first();
        if (! $row) {
            throw new RuleViolation(__('Reservation not found.'));
        }

        return (array) $row;
    }

    /** @return ?array<string, mixed> */
    public function findReservation(string $id): ?array
    {
        return Db::one(
            "SELECT r.*, CONCAT(g.first_name, ' ', g.last_name) AS guest_name, g.email AS guest_email, g.phone AS guest_phone, g.vip, g.blacklisted,
                    t.name AS type_name, t.code AS type_code, rm.room_no, c.name AS customer_name
               FROM hotel_reservations r
               JOIN hotel_guests g ON g.guest_id = r.guest_id
               JOIN hotel_room_types t ON t.type_id = r.type_id
               LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
               LEFT JOIN fin_customers c ON c.customer_id = r.customer_id
              WHERE r.reservation_id = ?",
            [$id],
        );
    }

    public function upsertGuest(string $first, string $last, ?string $email, ?string $phone): string
    {
        $email = $email ? mb_strtolower(trim($email)) : null;
        $found = $email
            ? Db::val('SELECT guest_id FROM hotel_guests WHERE email = ? ORDER BY created_at LIMIT 1', [$email])
            : ($phone ? Db::val('SELECT guest_id FROM hotel_guests WHERE first_name = ? AND last_name = ? AND phone = ? LIMIT 1', [$first, $last, $phone]) : null);
        if ($found) {
            Db::exec('UPDATE hotel_guests SET phone = COALESCE(?, phone) WHERE guest_id = ?', [$phone ?: null, $found]);

            return (string) $found;
        }
        $id = (string) Str::uuid();
        Db::exec(
            'INSERT INTO hotel_guests (guest_id, first_name, last_name, email, phone) VALUES (?, ?, ?, ?, ?)',
            [$id, mb_substr($first, 0, 80), mb_substr($last, 0, 80), $email, $phone ? mb_substr($phone, 0, 40) : null],
        );

        return $id;
    }

    /** @return list<array{value: string, label: string}> */
    public function cashAccounts(): array
    {
        return array_map(
            static fn (array $a): array => ['value' => $a['account_code'], 'label' => $a['account_code'].' · '.$a['name']],
            Db::all('SELECT account_code, name FROM fin_accounts WHERE is_cash = 1 AND is_active = 1 ORDER BY account_code'),
        );
    }

    /**
     * Post the room charge for every night of the stay up to (not including) $until that is not posted yet, with the
     * senior/PWD discount on it when the stay has one.
     *
     * @param array<string, mixed> $res
     */
    public function postRoomNights(array $res, string $until): int
    {
        $posted = 0;
        $last = min($until, (string) $res['departure']);
        for ($night = (string) $res['arrival']; $night < $last; $night = date('Y-m-d', (int) strtotime("$night +1 day"))) {
            if (Db::val("SELECT 1 FROM hotel_folio_items WHERE reservation_id = ? AND source = 'Room night' AND source_id = ?", [$res['reservation_id'], $night])) {
                continue;
            }
            $this->folio->post(
                $res,
                'Room',
                'Room '.($res['room_no'] ?? '').' · night of '.Format::date($night, 'M j'),
                (float) $res['rate'],
                ['source' => 'Room night', 'source_id' => $night, 'date' => $night],
            );
            $posted++;
        }
        if ($posted > 0 && (int) ($res['benefit_count'] ?? 0) > 0) {
            $this->seniorPwd->syncStay((string) $res['reservation_id']);
        }

        return $posted;
    }

    /**
     * At check-in: deposits held in 2300 become payments on the stay (Dr 2300, Cr 1100).
     *
     * @param array<string, mixed> $res
     */
    public function applyDeposits(array $res): void
    {
        $deposits = -(float) Db::val(
            "SELECT COALESCE(SUM(amount), 0) FROM hotel_folio_items WHERE reservation_id = ? AND kind = 'Deposit'",
            [$res['reservation_id']],
        );
        if ($deposits > 0 && empty($res['deposit_applied'])) {
            $this->journals->post(
                'Deposit applied',
                $res['reservation_id'],
                date('Y-m-d'),
                $res['res_no'].': deposit applied at check-in',
                [
                    JournalPoster::debit('2300', $deposits),
                    JournalPoster::credit('1100', $deposits, null, (string) $res['res_no']),
                ],
                'Posted',
                Auth::id(),
            );
        }
        Db::exec('UPDATE hotel_reservations SET deposit_applied = 1 WHERE reservation_id = ?', [$res['reservation_id']]);
    }

    public function createHousekeepingTask(string $roomId, string $date, string $kind, ?string $note = null): void
    {
        LaravelDB::table('hotel_hk_tasks')->insertOrIgnore([
            'task_id' => (string) Str::uuid(),
            'room_id' => $roomId,
            'task_date' => $date,
            'kind' => $kind,
            'notes' => $note,
        ]);
    }
}
