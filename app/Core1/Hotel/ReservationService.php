<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Fin\Financials\JournalPoster;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Mail\SendGuestEmail;
use App\Support\Mail\StaffNote;
use App\Support\Settings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** CORE1 Reservations: creation, request confirmation/decline, room assignment, changes, deposits, cancellation/no-show. */
final class ReservationService
{
    public function __construct(
        private HotelOperations $hotel,
        private Folio $folio,
        private JournalPoster $journals,
        private BudgetGuard $budgets,
        private Settings $settings,
        private AuditTrail $audit,
    ) {}

    public function deposits(string $reservationId): float
    {
        return -(float) Db::val(
            "SELECT COALESCE(SUM(amount), 0) FROM hotel_folio_items WHERE reservation_id = ? AND kind IN ('Deposit', 'Refund')",
            [$reservationId],
        );
    }

    /**
     * @param array<mixed> $in
     * @return array{0: string, 1: string, 2: int, 3: float}
     */
    public function create(array $in, string $userId, string $today): array
    {
        $type = Db::one('SELECT * FROM hotel_room_types WHERE type_id = ? AND is_active = 1', [$in['type_id'] ?? '']);
        $arrival = $in['arrival'] ?? null;
        $departure = $in['departure'] ?? null;
        $adults = max(1, (int) ($in['adults'] ?? 1));
        $children = max(0, (int) ($in['children'] ?? 0));
        $first = mb_substr(trim((string) ($in['first_name'] ?? '')), 0, 80);
        $last = mb_substr(trim((string) ($in['last_name'] ?? '')), 0, 80);
        $email = trim((string) ($in['email'] ?? ''));
        $phone = trim((string) ($in['phone'] ?? ''));
        $source = in_array($in['source'] ?? '', HotelOperations::SOURCES, true) ? (string) $in['source'] : 'Phone';

        if (! $type || ! $arrival || ! $departure || $departure <= $arrival || $first === '' || $last === '') {
            throw new RuleViolation(__('Enter the guest name, the room type, and an arrival before the departure.'));
        }
        if ($arrival < $today) {
            throw new RuleViolation(__('The arrival date is in the past.'));
        }
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuleViolation(__('Enter a valid email address.'));
        }

        $quote = $this->hotel->quote((string) $type['type_id'], $arrival, $departure, $adults + $children);
        if (! $quote['fits']) {
            throw new RuleViolation(__(':value1 sleeps up to :value2 guests.', ['value1' => $type['name'], 'value2' => (int) $type['max_guests']]));
        }
        $enteredRate = round((float) ($in['rate'] ?? 0), 2);
        $rate = $enteredRate > 0 ? $enteredRate : $quote['rate'];
        $customerId = trim((string) ($in['customer_id'] ?? ''));
        $customer = $customerId !== '' ? Db::one('SELECT customer_id FROM fin_customers WHERE customer_id = ? AND is_active = 1', [$customerId]) : null;
        $id = (string) Str::uuid();

        $no = Db::tx(function () use ($id, $first, $last, $email, $phone, $type, $arrival, $departure, $adults, $children, $rate, $quote, $source, $customer, $userId, $in): string {
            $this->hotel->lockType((string) $type['type_id']);
            if ($this->hotel->available((string) $type['type_id'], $arrival, $departure) < 1) {
                throw new RuleViolation(__('No :value1 is free for every night of that stay. Check the Availability tab.', ['value1' => $type['name']]));
            }
            $guestId = $this->hotel->upsertGuest($first, $last, $email !== '' ? $email : null, $phone !== '' ? $phone : null);
            if (Db::val('SELECT blacklisted FROM hotel_guests WHERE guest_id = ?', [$guestId])) {
                throw new RuleViolation(__('This guest is on the blacklist. Check the guest profile before booking.'));
            }
            $no = $this->budgets->nextNumber('RES');
            Db::exec(
                "INSERT INTO hotel_reservations (reservation_id, res_no, guest_id, type_id, arrival, departure, adults, children, rate, stay_total, source, customer_id, status,
                                                  special_requests, deposit_required, created_by, confirmed_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Confirmed', ?, ?, ?, ?)",
                [
                    $id, $no, $guestId, $type['type_id'], $arrival, $departure, $adults, $children,
                    JournalPoster::round($rate), JournalPoster::round($rate * $quote['nights']),
                    $source, $customer['customer_id'] ?? null,
                    mb_substr(trim((string) ($in['special_requests'] ?? '')), 0, 500) ?: null,
                    JournalPoster::round($rate * max(0, (int) $this->settings->get('hotel_deposit_nights', '1'))),
                    $userId, $userId,
                ],
            );

            return $no;
        });

        $this->audit->log('core1.reservation.create', ['res_no' => $no, 'arrival' => $arrival, 'nights' => $quote['nights']]);

        return [$id, $no, $quote['nights'], $rate];
    }

    /** @param array<string, mixed> $res */
    public function confirm(array $res, string $userId): void
    {
        Db::tx(function () use ($res, $userId): void {
            $this->hotel->lockType((string) $res['type_id']);
            $now = $this->hotel->lockReservation((string) $res['reservation_id']);
            if ($now['status'] !== 'Request') {
                throw new RuleViolation(__('This is not a booking request (it may have just been confirmed or declined).'));
            }
            if ($this->hotel->available((string) $now['type_id'], (string) $now['arrival'], (string) $now['departure']) < 1) {
                throw new RuleViolation(__('The room type is now full for those dates. Offer another type, or decline the request.'));
            }
            Db::exec(
                "UPDATE hotel_reservations SET status = 'Confirmed', confirmed_by = ?, deposit_required = ? WHERE reservation_id = ?",
                [$userId, JournalPoster::round((float) $now['rate'] * max(0, (int) $this->settings->get('hotel_deposit_nights', '1'))), $now['reservation_id']],
            );
        });

        if (! empty($res['guest_email']) && ! app()->isLocal()) {
            $this->emailGuest(
                $res,
                'Your ATIERA booking '.$res['res_no'].' is confirmed',
                '<p>Dear '.e((string) $res['guest_name']).',</p><p>Your '.e((string) $res['type_name']).' from '.e(Format::date((string) $res['arrival'])).' to '.e(Format::date((string) $res['departure']))
                .' is confirmed (reference '.e((string) $res['res_no']).'). Check-in is from '.e((string) $this->settings->get('hotel_checkin_time', '14:00')).'.</p><p>ATIERA Hotel &amp; Restaurant</p>',
                'the booking is confirmed',
            );
        }

        $this->audit->log('core1.reservation.confirm', ['res_no' => $res['res_no']]);
    }

    /** @param array<string, mixed> $res */
    public function decline(array $res, string $note): void
    {
        $note = mb_substr(trim($note), 0, 255);
        if ($res['status'] !== 'Request' || $note === '') {
            throw new RuleViolation(__('Write why the request is declined (for example: fully booked).'));
        }
        Db::exec("UPDATE hotel_reservations SET status = 'Cancelled', cancel_reason = ? WHERE reservation_id = ?", [$note, $res['reservation_id']]);

        if (! empty($res['guest_email']) && ! app()->isLocal()) {
            $this->emailGuest(
                $res,
                'About your ATIERA booking request '.$res['res_no'],
                '<p>Dear '.e((string) $res['guest_name']).',</p><p>We are sorry, we cannot confirm your request: '.e($note).'.</p><p>ATIERA Hotel &amp; Restaurant</p>',
                'the request was declined',
            );
        }
    }

    /**
     * @param array<string, mixed> $res
     * @return array<string, mixed>
     */
    public function assign(array $res, string $roomId): array
    {
        $room = Db::one(
            "SELECT * FROM hotel_rooms WHERE room_id = ? AND type_id = ? AND is_active = 1 AND housekeeping_status <> 'Out of order'",
            [$roomId, $res['type_id']],
        );
        if ($res['status'] === 'Checked in') {
            throw new RuleViolation(__('This guest is already in a room. Use Move room at the front desk, so the bill and housekeeping follow.'));
        }
        if ($res['status'] !== 'Confirmed' || ! $room) {
            throw new RuleViolation(__('Choose a :value1 room that is not out of order.', ['value1' => $res['type_name']]));
        }

        Db::tx(function () use ($res, $room): void {
            $this->hotel->lockRoom((string) $room['room_id']);
            $now = $this->hotel->lockReservation((string) $res['reservation_id']);
            if ($now['status'] !== 'Confirmed') {
                throw new RuleViolation(__('This reservation is no longer confirmed.'));
            }
            if (! $this->hotel->roomFree((string) $room['room_id'], (string) $now['arrival'], (string) $now['departure'], (string) $now['reservation_id'])) {
                throw new RuleViolation(__('Room :value1 is taken for part of this stay.', ['value1' => $room['room_no']]));
            }
            Db::exec('UPDATE hotel_reservations SET room_id = ? WHERE reservation_id = ?', [$room['room_id'], $now['reservation_id']]);
        });

        return $room;
    }

    /**
     * @param array<string, mixed> $res
     * @return array{0: int, 1: float, 2: bool}
     */
    public function modify(array $res, ?string $arrival, ?string $departure, int $adults, ?string $rateInput, string $today): array
    {
        $adults = max(1, $adults);
        if (! in_array($res['status'], ['Request', 'Confirmed'], true) || ! $arrival || ! $departure || $departure <= $arrival || $arrival < $today) {
            throw new RuleViolation(__('Only a future reservation can be changed, with an arrival before the departure.'));
        }
        $quote = $this->hotel->quote((string) $res['type_id'], $arrival, $departure, $adults + (int) $res['children']);
        $enteredRate = round((float) ($rateInput ?? 0), 2);
        $rate = $enteredRate > 0 ? $enteredRate : $quote['rate'];

        $unassigned = Db::tx(function () use ($res, $arrival, $departure, $adults, $rate, $quote): bool {
            $this->hotel->lockType((string) $res['type_id']);
            if (! empty($res['room_id'])) {
                $this->hotel->lockRoom((string) $res['room_id']);
            }
            $now = $this->hotel->lockReservation((string) $res['reservation_id']);
            if (! in_array($now['status'], ['Request', 'Confirmed'], true)) {
                throw new RuleViolation(__('Only a future reservation can be changed (this one changed status meanwhile).'));
            }
            if ($now['room_id'] !== $res['room_id']) {
                throw new RuleViolation(__('Someone changed the room on this reservation just now. Open it again and repeat the change.'));
            }
            if ($now['status'] === 'Confirmed' && $this->hotel->available((string) $now['type_id'], $arrival, $departure, (string) $now['reservation_id']) < 1) {
                throw new RuleViolation(__('No :value1 is free for the new dates.', ['value1' => $res['type_name']]));
            }
            $unassigned = ! empty($now['room_id']) && ! $this->hotel->roomFree((string) $now['room_id'], $arrival, $departure, (string) $now['reservation_id']);
            Db::exec(
                'UPDATE hotel_reservations SET arrival = ?, departure = ?, adults = ?, rate = ?, stay_total = ?, room_id = '.($unassigned ? 'NULL' : 'room_id').' WHERE reservation_id = ?',
                [$arrival, $departure, $adults, JournalPoster::round($rate), JournalPoster::round($rate * $quote['nights']), $now['reservation_id']],
            );

            return $unassigned;
        });

        $this->audit->log('core1.reservation.modify', ['res_no' => $res['res_no'], 'arrival' => $arrival, 'departure' => $departure]);

        return [$quote['nights'], $rate, $unassigned];
    }

    /** @param array<string, mixed> $res */
    public function deposit(array $res, float $amount, string $method, string $reference, string $cashAccount, ?string $formKey = null): float
    {
        $amount = JournalPoster::round($amount);
        if ($this->folio->hasFormKey((string) $res['reservation_id'], $formKey)) {
            return $amount;
        }
        $method = in_array($method, HotelOperations::PAY_METHODS, true) ? $method : 'Cash';
        if ($res['status'] !== 'Confirmed' || $amount <= 0) {
            throw new RuleViolation(__('Deposits are taken on confirmed reservations before check-in. After check-in, record payments at the front desk.'));
        }
        if ($method !== 'Cash' && trim($reference) === '') {
            throw new RuleViolation(__('Enter the card approval or transfer reference.'));
        }
        Db::tx(function () use ($res, $method, $amount, $reference, $cashAccount, $formKey): void {
            if ($this->hotel->lockReservation((string) $res['reservation_id'])['status'] !== 'Confirmed') {
                throw new RuleViolation(__('This reservation was just checked in, cancelled or changed. Open it again.'));
            }
            $this->folio->post($res, 'Deposit', 'Deposit · '.$method, -$amount, [
                'method' => $method,
                'reference' => $reference,
                'cash_account' => $cashAccount ?: '1010',
            ] + Folio::formKey($formKey));
        });
        $this->audit->log('core1.reservation.deposit', ['res_no' => $res['res_no'], 'amount' => $amount]);

        return $amount;
    }

    /**
     * @param array<string, mixed> $res
     * @return array{0: float, 1: bool}
     */
    public function cancel(array $res, bool $noShow, string $note, bool $keepDeposit, string $cashAccount, string $today): array
    {
        $action = $noShow ? 'no_show' : 'cancel';
        $note = mb_substr(trim($note), 0, 255);
        if (! in_array($res['status'], ['Request', 'Confirmed'], true)) {
            throw new RuleViolation(__('Only a reservation that has not checked in can be cancelled.'));
        }
        if ($noShow && $res['arrival'] > $today) {
            throw new RuleViolation(__('A no-show can only be recorded on or after the arrival date.'));
        }
        if ($note === '' && ! $noShow) {
            throw new RuleViolation(__('Write the reason for cancelling.'));
        }
        $keep = $keepDeposit || $noShow;

        $held = Db::tx(function () use ($res, $keep, $action, $note, $cashAccount): float {
            // Lock the booking and read it again, so it cannot be cancelled while another desk checks the guest in or takes
            // a deposit.
            $now = $this->hotel->lockReservation((string) $res['reservation_id']);
            if (! in_array($now['status'], ['Request', 'Confirmed'], true)) {
                throw new RuleViolation(__('This reservation was just checked in, cancelled or changed. Open it again.'));
            }
            $held = $this->deposits((string) $res['reservation_id']);
            if ($held > 0 && $keep) {
                $this->journals->post(
                    'Cancellation fee',
                    $res['reservation_id'],
                    date('Y-m-d'),
                    $res['res_no'].': deposit kept ('.($action === 'no_show' ? 'no-show' : 'cancellation').')',
                    [
                        JournalPoster::debit('2300', $held),
                        JournalPoster::credit('4900', $held, $this->folio->department(), 'Cancellation / no-show fee'),
                    ],
                    'Posted',
                    Auth::id(),
                );
            } elseif ($held > 0) {
                $this->folio->post($res, 'Refund', 'Deposit refunded', $held, [
                    'from_account' => '2300',
                    'cash_account' => $cashAccount ?: '1010',
                    'source' => 'Refund',
                    'source_id' => $res['reservation_id'],
                ]);
            }
            Db::exec(
                'UPDATE hotel_reservations SET status = ?, cancel_reason = ? WHERE reservation_id = ?',
                [$action === 'no_show' ? 'No-show' : 'Cancelled', $note ?: ($action === 'no_show' ? 'Guest did not arrive' : null), $res['reservation_id']],
            );

            return $held;
        });

        $this->audit->log('core1.reservation.'.$action, ['res_no' => $res['res_no'], 'deposit' => $held, 'deposit_kept' => $keep]);

        return [$held, $keep];
    }

    /** @return array{upcoming: int, requests: int} */
    public function counts(): array
    {
        return [
            'upcoming' => (int) Db::val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Confirmed' AND arrival BETWEEN ? AND ?", self::nextTwoWeeks()),
            'requests' => (int) Db::val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Request'"),
        ];
    }

    /** @return array{0: string, 1: string} today and the day two weeks from now */
    private static function nextTwoWeeks(): array
    {
        return [date('Y-m-d'), date('Y-m-d', strtotime('+14 days'))];
    }

    /** @return list<array<string, mixed>> */
    public function activeTypes(): array
    {
        return Db::all('SELECT * FROM hotel_room_types WHERE is_active = 1 ORDER BY sort_order, name');
    }

    /**
     * What each active room type costs for a stay, and how many rooms of it are free every night.
     *
     * @return list<array<string, mixed>>
     */
    public function quotes(string $arrival, string $departure, int $guests): array
    {
        return array_map(function (array $type) use ($arrival, $departure, $guests): array {
            $id = (string) $type['type_id'];

            return ['type_id' => $id, 'name' => $type['name'], 'max_guests' => (int) $type['max_guests'], 'free' => $this->hotel->available($id, $arrival, $departure)]
                + $this->hotel->quote($id, $arrival, $departure, $guests);
        }, $this->activeTypes());
    }

    /**
     * One page of a tab's reservations, found by number, guest, email, phone or room.
     *
     * @return array{rows: array<int, array<string, mixed>>, page: int, pages: int, total: int}
     */
    public function list(string $tab, string $query, int $page = 1, int $perPage = 50): array
    {
        [$where, $params] = match ($tab) {
            'requests' => ["r.status = 'Request'", []],
            'all' => ['1 = 1', []],
            default => ["r.status = 'Confirmed' AND r.arrival BETWEEN ? AND ?", self::nextTwoWeeks()],
        };
        if ($query !== '') {
            $where .= " AND (r.res_no LIKE ? OR CONCAT(g.first_name, ' ', g.last_name) LIKE ? OR g.email LIKE ? OR g.phone LIKE ? OR rm.room_no = ?)";
            array_push($params, "%$query%", "%$query%", "%$query%", "%$query%", $query);
        }
        $from = "FROM hotel_reservations r
               JOIN hotel_guests g ON g.guest_id = r.guest_id
               JOIN hotel_room_types t ON t.type_id = r.type_id
               LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
              WHERE $where";
        $total = (int) Db::val("SELECT COUNT(*) $from", $params);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $rows = Db::all(
            "SELECT r.*, CONCAT(g.first_name, ' ', g.last_name) AS guest_name, g.vip, t.code, rm.room_no $from
              ORDER BY ".($tab === 'all' ? 'r.created_at DESC, r.reservation_id' : 'r.arrival, r.created_at, r.reservation_id')." LIMIT $perPage OFFSET ".(($page - 1) * $perPage),
            $params,
        );

        return ['page' => $page, 'pages' => $pages, 'total' => $total, 'rows' => array_map(fn (array $row): array => $row + [
            'nights' => $this->hotel->nights((string) $row['arrival'], (string) $row['departure']),
        ], $rows)];
    }

    /** @return array{dates: list<string>, rows: list<array<string, mixed>>} */
    public function availabilityMatrix(string $from, int $days = 14): array
    {
        $types = $this->activeTypes();
        $dates = [];
        for ($i = 0; $i < $days; $i++) {
            $dates[] = date('Y-m-d', (int) strtotime("$from +$i day"));
        }

        return [
            'dates' => $dates,
            'rows' => array_map(fn (array $type): array => [
                'type_id' => $type['type_id'],
                'code' => $type['code'],
                'name' => $type['name'],
                'free' => array_map(
                    fn (string $date): int => $this->hotel->available((string) $type['type_id'], $date, date('Y-m-d', (int) strtotime("$date +1 day"))),
                    $dates,
                ),
            ], $types),
        ];
    }

    /**
     * Email the guest in the background. $news says in the staff note what the guest does not know yet.
     *
     * @param array<string, mixed> $res
     */
    private function emailGuest(array $res, string $subject, string $html, string $news): void
    {
        SendGuestEmail::later((string) $res['guest_email'], $subject, $html, new StaffNote(
            'reservation.manage', null, 'hotel_reservations', (string) $res['reservation_id'], 'Guest email not sent: '.$res['res_no'],
            'The email telling '.$res['guest_name'].' that '.$news.' could not be sent to '.$res['guest_email'].'. Please call or message the guest.',
        ));
    }
}
