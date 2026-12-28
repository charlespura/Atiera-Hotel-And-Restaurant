<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Fin\Financials\JournalPoster;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\FieldCrypto;
use App\Support\Format;
use App\Support\Lookups;
use App\Support\ManagerOverride;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * CORE1 Front desk: check-in, folio charges/discounts/payments/refunds, city ledger, check-out, night audit.
 *
 * @phpstan-import-type Transfer from StayTransfers
 *
 * @phpstan-type Due array{nights: int, amount: float, transfers: list<array{trip_no: string, depart_at: string, amount: float}>, total: float}
 */
final class FrontDeskService
{
    public function __construct(
        private HotelOperations $hotel,
        private Folio $folio,
        private BudgetGuard $budgets,
        private FieldCrypto $crypto,
        private ManagerOverride $overrides,
        private Notifier $notifier,
        private Settings $settings,
        private AuditTrail $audit,
        private LoyaltyPoints $loyalty,
        private LoyaltyCodes $codes,
        private SeniorPwdDiscount $seniorPwd,
        private StayTransfers $transfers,
    ) {}

    /** @return array{0: int, 1: float} */
    public function nightAudit(string $date, string $today): array
    {
        if ($date > $today) {
            throw new RuleViolation(__('The night audit cannot run for a future date.'));
        }

        // One stay at a time, so the audit never holds the whole house while a desk checks out or moves a guest. Running
        // it again posts only what is missing.
        $nights = 0;
        $value = 0.0;
        $nextDay = date('Y-m-d', (int) strtotime("$date +1 day"));
        foreach (Db::all("SELECT reservation_id FROM hotel_reservations WHERE status = 'Checked in' AND arrival <= ?", [$date]) as $row) {
            [$res, $posted] = $this->postNights((string) $row['reservation_id'], $nextDay);
            if ($res === null) {
                continue;
            }
            $nights += $posted;
            $value += (float) $res['rate'] * $posted;
            if (! empty($res['room_id']) && (string) $res['departure'] > $nextDay) {
                $this->hotel->createHousekeepingTask((string) $res['room_id'], $nextDay, 'Stayover clean');
            }
        }

        $this->audit->log('core1.night_audit', ['date' => $date, 'nights' => $nights, 'value' => $value]);

        return [$nights, $value];
    }

    /**
     * Post a stay's missing room nights before $until, at the rate and room it has now: read under a lock, so a room
     * move at another desk cannot leave a night at the old price.
     *
     * @return array{0: ?array<string, mixed>, 1: int} the stay (null when it is not in house any more) and the nights posted
     */
    private function postNights(string $reservationId, string $until): array
    {
        return Db::tx(function () use ($reservationId, $until): array {
            if ($this->hotel->lockReservation($reservationId)['status'] !== 'Checked in') {
                return [null, 0];
            }
            $res = $this->hotel->findReservation($reservationId);

            return $res ? [$res, $this->hotel->postRoomNights($res, $until)] : [null, 0];
        });
    }

    /**
     * @param array<string, mixed> $res
     * @param array<mixed> $guestId
     * @return array<string, mixed>
     */
    public function checkIn(array $res, string $roomId, array $guestId, string $today): array
    {
        if ($res['status'] !== 'Confirmed' || (string) $res['arrival'] > $today) {
            throw new RuleViolation(__('Only a confirmed reservation arriving today (or late) can check in.'));
        }
        if (! empty($res['blacklisted'])) {
            throw new RuleViolation(__('This guest is on the blacklist. A manager must clear the guest profile first.'));
        }
        $roomId = $roomId !== '' ? $roomId : (string) ($res['room_id'] ?? '');
        $room = $roomId !== ''
            ? Db::one('SELECT * FROM hotel_rooms WHERE room_id = ? AND type_id = ? AND is_active = 1', [$roomId, $res['type_id']])
            : null;
        if (! $room) {
            throw new RuleViolation(__('Assign a :value1 room first.', ['value1' => $res['type_name']]));
        }
        if (! in_array($room['housekeeping_status'], ['Clean', 'Inspected'], true)) {
            throw new RuleViolation(__('Room :value1 is :value2. Choose a clean room or ask housekeeping.', ['value1' => $room['room_no'], 'value2' => strtolower((string) $room['housekeeping_status'])]));
        }

        Db::tx(function () use ($res, $room, $today, $guestId): void {
            $this->hotel->lockRoom((string) $room['room_id']);
            $now = $this->hotel->lockReservation((string) $res['reservation_id']);
            if ($now['status'] !== 'Confirmed') {
                throw new RuleViolation(__('This reservation was just checked in, cancelled or changed. Open it again.'));
            }
            if (
                ! $this->hotel->roomFree((string) $room['room_id'], $today, (string) $now['departure'], (string) $now['reservation_id'])
                || Db::val("SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status = 'Checked in' AND reservation_id <> ?", [$room['room_id'], $now['reservation_id']])
            ) {
                throw new RuleViolation(__('Room :value1 is occupied or booked for part of this stay.', ['value1' => $room['room_no']]));
            }

            Db::exec("UPDATE hotel_reservations SET status = 'Checked in', room_id = ?, checked_in_at = ? WHERE reservation_id = ?", [$room['room_id'], date('Y-m-d H:i:s'), $res['reservation_id']]);
            $idType = trim((string) ($guestId['id_type'] ?? ''));
            $idNumber = trim((string) ($guestId['id_number'] ?? ''));
            if ($idType !== '' && $idNumber !== '') {
                Db::exec(
                    "UPDATE hotel_guests SET id_type = ?, id_number = ?, nationality = COALESCE(NULLIF(?, ''), nationality), address = COALESCE(NULLIF(?, ''), address) WHERE guest_id = ?",
                    [
                        mb_substr($idType, 0, 40),
                        $this->crypto->encrypt(mb_substr($idNumber, 0, 60)),
                        mb_substr(trim((string) ($guestId['nationality'] ?? '')), 0, 60),
                        mb_substr(trim((string) ($guestId['address'] ?? '')), 0, 255),
                        $res['guest_id'],
                    ],
                );
            }
            $this->hotel->applyDeposits($res);
        });

        $this->audit->log('core1.checkin', ['res_no' => $res['res_no'], 'room' => $room['room_no']]);

        return $room;
    }

    /**
     * @param array<string, mixed> $managerAuth
     * @param array<string, mixed> $res
     */
    public function postCharge(
        array $res,
        bool $discount,
        float $amount,
        string $description,
        string $kind,
        array $managerAuth,
        string $userId,
        ?string $formKey = null,
        bool $ownUse = false,
    ): float {
        if ($res['status'] !== 'Checked in') {
            throw new RuleViolation(__('Charges are posted while the guest is in house.'));
        }
        $amount = JournalPoster::round($amount);
        if ($this->folio->hasFormKey((string) $res['reservation_id'], $formKey)) {
            return $amount; // the same form sent twice: already posted, so record nothing more
        }
        $description = mb_substr(trim($description), 0, 200);
        if ($amount <= 0 || $description === '') {
            throw new RuleViolation(__('Enter the amount (VAT included) and a description.'));
        }

        if ($discount) {
            $balance = $this->folio->balance((string) $res['reservation_id']);
            if ($amount > $balance) {
                throw new RuleViolation(__('The discount is more than the balance.'));
            }
            $managerAmount = (float) $this->settings->get('hotel_discount_manager_amount', 1000);
            $managerPercent = (float) $this->settings->get('hotel_discount_manager_percent', 10);
            $needsOverride = $amount > $managerAmount || ($balance > 0 && $amount > $balance * $managerPercent / 100);
            $manager = $needsOverride
                ? $this->overrides->require('frontdesk.supervise', (string) ($managerAuth['username'] ?? ''), (string) ($managerAuth['pin'] ?? ''))
                : null;

            $this->folio->post($res, 'Discount', 'Discount: '.$description, -$amount, [
                'requested_by' => $userId,
                'approved_by' => $manager['user_id'] ?? null,
            ] + Folio::formKey($formKey));
            $this->audit->log('core1.folio.discount', [
                'res_no' => $res['res_no'],
                'amount' => $amount,
                'reason' => $description,
                'approved_by' => $manager['username'] ?? null,
            ]);
        } else {
            $kind = in_array($kind, HotelOperations::CHARGE_KINDS, true) ? $kind : 'Other';
            // Together, so a charge is never left on the bill without the discount it was entered with.
            Db::tx(function () use ($res, $kind, $description, $amount, $formKey, $ownUse): void {
                $itemId = $this->folio->post($res, $kind, $description, $amount, Folio::formKey($formKey));
                if ($ownUse) {
                    $this->seniorPwd->markOwnUse($res, $itemId, true);
                }
            });
        }

        return $amount;
    }

    /** @param array<string, mixed> $res */
    public function payment(array $res, float $amount, string $method, string $reference, string $cashAccount, ?string $formKey = null): float
    {
        $amount = JournalPoster::round($amount);
        if ($this->folio->hasFormKey((string) $res['reservation_id'], $formKey)) {
            return $amount;
        }
        $method = in_array($method, HotelOperations::PAY_METHODS, true) ? $method : 'Cash';
        if (! in_array($res['status'], ['Checked in', 'Checked out'], true) || $amount <= 0) {
            throw new RuleViolation(__('Enter the amount received.'));
        }
        if ($method !== 'Cash' && trim($reference) === '') {
            throw new RuleViolation(__('Enter the card approval or transfer reference.'));
        }
        $this->folio->post($res, 'Payment', 'Payment · '.$method, -$amount, [
            'method' => $method,
            'reference' => $reference,
            'cash_account' => $cashAccount !== '' ? $cashAccount : ($method === 'Cash' ? '1000' : '1010'),
        ] + Folio::formKey($formKey));

        return $amount;
    }

    /**
     * The loyalty points this stay can take now and has taken. The part of the stay a company pays (city ledger) does
     * not count: points are for what the guest pays.
     *
     * @param  array<string, mixed>  $res
     * @param  array<string, mixed>  $member
     * @return array{min: int, max: int, points: int, amount: float} min and max can still be used; points and amount are on the stay
     */
    public function stayPoints(array $res, array $member): array
    {
        $id = (string) $res['reservation_id'];
        $on = $this->codes->onBill(LoyaltyPoints::STAY, $id);
        if ($res['status'] !== 'Checked in') {
            return ['min' => 0, 'max' => 0] + $on;
        }
        $charges = (float) Db::val("SELECT COALESCE(SUM(amount), 0) FROM hotel_folio_items WHERE reservation_id = ? AND kind NOT IN ('Payment', 'Deposit', 'Refund')", [$id]);

        return $this->codes->usable($member, $charges + $on['amount'], $this->folio->balance($id), $on['amount']) + $on;
    }

    /**
     * Email the guest a one-time code for using this many points on the stay.
     *
     * @param  array<string, mixed>  $res
     * @return ?string the code, only in local development
     */
    public function sendPointsCode(array $res, int $points, string $userId): ?string
    {
        $member = $this->memberInHouse($res);

        return $this->codes->send($member, LoyaltyPoints::STAY, (string) $res['reservation_id'], 'stay '.$res['res_no'], $points, $this->stayPoints($res, $member), $userId);
    }

    /**
     * Take the points of the guest's code off the stay, as a discount line on the folio.
     *
     * @param  array<string, mixed>  $res
     * @return array{points: int, amount: float}
     */
    public function usePoints(array $res, string $code, string $userId): array
    {
        $this->memberInHouse($res);
        $checked = $this->codes->check(LoyaltyPoints::STAY, (string) $res['reservation_id'], $code);
        [$points, $amount, $memberNo] = Db::tx(function () use ($res, $checked, $userId): array {
            $res['status'] = $this->hotel->lockReservation((string) $res['reservation_id'])['status'];
            $member = $this->memberInHouse($res);
            $amount = $this->codes->spend($member, $checked, $this->stayPoints($res, $member), 'Used on stay '.$res['res_no'], $userId);
            $this->folio->post($res, 'Discount', 'Loyalty points: '.number_format((int) $checked['points']).' points · '.$member['member_no'], -$amount,
                ['source' => 'loyalty_codes', 'source_id' => $checked['code_id']]);

            return [(int) $checked['points'], $amount, $member['member_no']];
        });
        $this->audit->log('core1.loyalty.use', ['member_no' => $memberNo, 'res_no' => $res['res_no'], 'points' => $points, 'amount' => $amount]);

        return ['points' => $points, 'amount' => $amount];
    }

    /**
     * Take the points off the stay again (the guest changed their mind): the member gets them back and the folio its amount.
     *
     * @param  array<string, mixed>  $res
     */
    public function returnPoints(array $res, string $userId): int
    {
        $points = Db::tx(function () use ($res, $userId): int {
            if ($this->hotel->lockReservation((string) $res['reservation_id'])['status'] !== 'Checked in') {
                throw new RuleViolation(__('This guest is not in house.'));
            }
            $back = $this->codes->giveBack(LoyaltyPoints::STAY, (string) $res['reservation_id'], 'Taken off stay '.$res['res_no'], $userId);
            foreach ($back as $row) {
                $this->folio->post($res, 'Discount', 'Loyalty points taken off: '.number_format($row['points']).' points', $row['amount'],
                    ['source' => 'loyalty_return', 'source_id' => $row['code_id']]);
            }

            return array_sum(array_column($back, 'points'));
        });
        if ($points === 0) {
            throw new RuleViolation(__('There are no points on this bill.'));
        }
        $this->audit->log('core1.loyalty.return', ['res_no' => $res['res_no'], 'points' => $points]);

        return $points;
    }

    /**
     * @param  array<string, mixed>  $res
     * @return array<string, mixed>
     */
    private function memberInHouse(array $res): array
    {
        if ($res['status'] !== 'Checked in') {
            throw new RuleViolation(__('Points are used while the guest is in house.'));
        }

        return $this->loyalty->memberOfStay($res) ?? throw new RuleViolation(__('Loyalty member not found.'));
    }

    /**
     * @param array<string, mixed> $res
     * @return array{0: float, 1: array<string, mixed>, 2: string}
     */
    public function moveToCityLedger(array $res, string $customerId, string $userId): array
    {
        $customer = Db::one('SELECT * FROM fin_customers WHERE customer_id = ? AND is_active = 1', [$customerId !== '' ? $customerId : (string) $res['customer_id']]);
        if (! $customer) {
            throw new RuleViolation(__('Choose the company or agency, and make sure there is a balance to move.'));
        }

        // Lock the stay and read its balance inside the lock, so a double click or a second desk cannot move the same
        // balance twice (two invoices for one stay).
        [$invoiceNo, $balance] = Db::tx(function () use ($res, $customer, $userId): array {
            $now = $this->hotel->lockReservation((string) $res['reservation_id']);
            $balance = $this->folio->balance((string) $res['reservation_id']);
            if ($now['status'] !== 'Checked in' || $balance <= 0) {
                throw new RuleViolation(__('Choose the company or agency, and make sure there is a balance to move.'));
            }
            $invoiceId = (string) Str::uuid();
            $invoiceNo = $this->budgets->nextNumber('SI');
            Db::exec(
                "INSERT INTO fin_invoices (invoice_id, invoice_no, customer_id, invoice_date, due_date, description, source, source_id, net_amount, vat_amount, total, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, 'Core 1 folio', ?, ?, 0, ?, ?)",
                [
                    $invoiceId, $invoiceNo, $customer['customer_id'], now()->toDateString(), now()->addDays((int) $customer['terms_days'])->toDateString(),
                    'Stay '.$res['res_no'].' · '.$res['guest_name'], $res['reservation_id'],
                    $balance, $balance, $userId,
                ],
            );
            Db::exec(
                'INSERT INTO fin_invoice_lines (line_id, invoice_id, description, account_code, department_id, amount) VALUES (?, ?, ?, ?, ?, ?)',
                [(string) Str::uuid(), $invoiceId, 'Guest folio '.$res['res_no'].' (room and charges, VAT included)', '1100', $this->folio->department(), $balance],
            );
            $this->folio->post($res, 'City ledger', 'Moved to '.$customer['name'].' ('.$invoiceNo.')', -$balance, [
                'source' => 'fin_invoices',
                'source_id' => $invoiceId,
                'customer_name' => $customer['name'],
            ]);

            return [$invoiceNo, $balance];
        });

        $this->audit->log('core1.folio.city_ledger', ['res_no' => $res['res_no'], 'invoice_no' => $invoiceNo, 'amount' => $balance]);

        return [$balance, $customer, $invoiceNo];
    }

    /**
     * The first day a guest leaving today does not pay a night for. A stay is always at least one night.
     *
     * @param  array<string, mixed>  $res
     */
    private static function chargedUntil(array $res, string $today): string
    {
        return $today < $res['departure'] ? max($today, date('Y-m-d', (int) strtotime($res['arrival'].' +1 day'))) : (string) $res['departure'];
    }

    /**
     * What a guest in house pays when they leave today: the balance, plus the nights and transfers not on the bill yet.
     *
     * @param  array<string, mixed>  $res  a stay with its balance and nights_charged (HotelQueries::frontDeskList)
     * @param  ?list<Transfer>  $open  its open transfers, when the caller already read them
     * @return Due
     */
    public function due(array $res, string $today, ?array $open = null): array
    {
        $open ??= $this->transfers->open([(string) $res['reservation_id']])[(string) $res['reservation_id']] ?? [];
        $charged = array_flip(array_filter(explode(',', (string) ($res['nights_charged'] ?? ''))));
        $until = self::chargedUntil($res, $today);
        $nights = 0;
        for ($night = (string) $res['arrival']; $night < $until; $night = date('Y-m-d', (int) strtotime("$night +1 day"))) {
            $nights += isset($charged[$night]) ? 0 : 1;
        }
        $rate = (float) $res['rate'];
        $off = $this->seniorPwd->split(SeniorPwdDiscount::share($rate, (int) ($res['benefit_count'] ?? 0), (int) ($res['benefit_sharing'] ?? 0)));
        $amount = JournalPoster::round($nights * ($rate - $off['vat'] - $off['discount']));

        $transfers = array_map(static fn (array $trip): array => ['trip_no' => $trip['trip_no'], 'depart_at' => $trip['depart_at'], 'amount' => (float) $trip['charge_amount']], $open);

        return ['nights' => $nights, 'amount' => $amount, 'transfers' => $transfers,
            'total' => JournalPoster::round((float) $res['balance'] + $amount + array_sum(array_column($transfers, 'amount')))];
    }

    /**
     * Each stay of a front desk list with what it pays when leaving today.
     *
     * @param  array<int, array<string, mixed>>  $stays
     * @return list<array<string, mixed>>
     */
    public function withDue(array $stays, string $today): array
    {
        $open = $this->transfers->open(array_map(strval(...), array_column($stays, 'reservation_id')));

        return array_values(array_map(fn (array $stay): array => ['due' => $this->due($stay, $today, $open[(string) $stay['reservation_id']] ?? [])] + $stay, $stays));
    }

    /**
     * Charge what is still missing when the guest leaves: the nights, and the transfers that did not finish yet. The
     * guest pays for the ride to the airport before it starts, because nobody can collect the fee afterwards.
     *
     * @param  array<string, mixed>  $res
     * @return array{0: ?array<string, mixed>, 1: int, 2: int} the stay (null when it is not in house any more), the nights and the transfers posted
     */
    private function postRest(array $res, string $today): array
    {
        $id = (string) $res['reservation_id'];

        return Db::tx(function () use ($res, $id, $today): array {
            [$now, $nights] = $this->postNights($id, self::chargedUntil($res, $today));
            $open = $now === null ? [] : $this->transfers->open([$id])[$id] ?? [];
            foreach ($open as $trip) {
                $this->transfers->charge($now, $trip);
            }

            return [$now, $nights, count($open)];
        });
    }

    /**
     * Take the whole amount due and check the guest out, in one step. $expected is the total the desk showed the
     * guest: when the bill changed meanwhile, nothing is taken.
     *
     * @param  array<string, mixed>  $res
     * @param  array{method: string, reference: string, cash_account: string, form_key: ?string}  $in
     * @return array{paid: float, link?: string, points?: int, posted?: int, transfers?: int, balance?: float}
     */
    public function settle(array $res, float $expected, array $in, string $today): array
    {
        $id = (string) $res['reservation_id'];
        if ($res['status'] !== 'Checked in') {
            throw new RuleViolation(__('This guest is not in house.'));
        }
        if (! $this->folio->hasFormKey($id, $in['form_key'])) {
            [$now] = $this->postRest($res, $today);
            $balance = $this->folio->balance($id);
            if ($now === null || abs($balance - $expected) >= 0.01) {
                throw new RuleViolation(__('The bill just changed to :amount. Check it with the guest, then try again.', ['amount' => Format::money($balance)]));
            }
            if ($balance > 0) {
                $this->payment($now, $balance, $in['method'], $in['reference'], $in['cash_account'], $in['form_key']);
            }
        }

        return ['paid' => max(0.0, $expected)] + $this->checkOut($res, $today);
    }

    /**
     * @param array<string, mixed> $res
     * @return array{posted?: int, transfers?: int, balance?: float, link?: string, points?: int} points: loyalty points the stay earned
     */
    public function checkOut(array $res, string $today): array
    {
        if ($res['status'] !== 'Checked in') {
            throw new RuleViolation(__('This guest is not in house.'));
        }
        $until = self::chargedUntil($res, $today);
        [$now, $posted, $transfers] = $this->postRest($res, $today);
        if ($now === null) {
            throw new RuleViolation(__('This guest is not in house.'));
        }
        $res = $now;
        $balance = $this->folio->balance((string) $res['reservation_id']);
        if (abs($balance) >= 0.01) {
            return ['posted' => $posted, 'transfers' => $transfers, 'balance' => $balance];
        }

        $token = bin2hex(random_bytes(16));
        $points = Db::tx(function () use ($res, $until, $token): int {
            // Lock the stay and check it again: a double click or a second desk stops here, and nothing can be put on
            // the folio between the zero balance above and the check-out.
            $now = $this->hotel->lockReservation((string) $res['reservation_id']);
            if ($now['status'] !== 'Checked in') {
                throw new RuleViolation(__('This guest is not in house.'));
            }
            if (abs($this->folio->balance((string) $res['reservation_id'])) >= 0.01 || $this->transfers->open([(string) $res['reservation_id']]) !== []) {
                throw new RuleViolation(__('The balance just changed. Open the stay again.'));
            }
            Db::exec(
                "UPDATE hotel_reservations SET status = 'Checked out', checked_out_at = ?, departure = ?, feedback_token = ? WHERE reservation_id = ?",
                [date('Y-m-d H:i:s'), $until > $res['departure'] ? $res['departure'] : $until, $token, $res['reservation_id']],
            );
            if (! empty($res['room_id'])) {
                Db::exec("UPDATE hotel_rooms SET housekeeping_status = 'Dirty' WHERE room_id = ? AND housekeeping_status <> 'Out of order'", [$res['room_id']]);
                $kind = Lookups::typeSystemName('housekeeping_task', 'checkout') ?? 'Checkout clean';
                $this->hotel->createHousekeepingTask((string) $res['room_id'], date('Y-m-d'), $kind);
            }

            return $this->loyalty->earnStay($res);
        });

        if (! empty($res['room_id'])) {
            $this->notifier->permission(
                'housekeeping.manage',
                null,
                'hotel_hk_tasks',
                (string) $res['room_id'],
                'Room to clean',
                'Room '.($res['room_no'] ?? '').' checked out and needs a check-out clean.',
            );
        }

        $link = url('/booking/feedback.php?t='.$token);
        if (! empty($res['guest_email']) && ! app()->isLocal()) {
            try {
                $html = '<p>Thank you for your stay. Tell us how it went; it takes a minute.</p>'
                    .'<p><a href="'.e($link).'">Rate your stay</a></p>';
                Mail::html($html, static function ($message) use ($res): void {
                    $message->to((string) $res['guest_email'])->subject('Thank you for staying at ATIERA');
                });
            } catch (Throwable $exception) {
                Log::warning('Checkout feedback email failed; request will continue.', ['exception' => $exception]);
            }
        }

        $this->audit->log('core1.checkout', ['res_no' => $res['res_no'], 'room' => $res['room_no']] + ($points > 0 ? ['loyalty_points' => $points] : []));

        return ['link' => $link, 'points' => $points];
    }

    /**
     * @param array<string, mixed> $managerAuth
     * @param array<string, mixed> $res
     */
    public function refundBalance(array $res, string $cashAccount, array $managerAuth, string $userId): float
    {
        if ($this->folio->balance((string) $res['reservation_id']) >= 0) {
            throw new RuleViolation(__('There is nothing to refund.'));
        }
        $manager = $this->overrides->require('frontdesk.supervise', (string) ($managerAuth['username'] ?? ''), (string) ($managerAuth['pin'] ?? ''));

        // Lock the stay, then read the balance again: a double click or a second desk waits here and finds nothing
        // left to refund, instead of paying the overpayment out twice.
        $balance = Db::tx(function () use ($res, $cashAccount, $userId, $manager): float {
            $this->hotel->lockReservation((string) $res['reservation_id']);
            $balance = $this->folio->balance((string) $res['reservation_id']);
            if ($balance >= 0) {
                throw new RuleViolation(__('There is nothing to refund.'));
            }
            $this->folio->post($res, 'Refund', 'Refund of overpayment', -$balance, [
                'cash_account' => $cashAccount !== '' ? $cashAccount : '1000',
                'requested_by' => $userId,
                'approved_by' => $manager['user_id'],
            ]);

            return $balance;
        });
        $this->audit->log('core1.folio.refund', ['res_no' => $res['res_no'], 'amount' => -$balance, 'approved_by' => $manager['username']]);

        return -$balance;
    }

    /** @return list<array<string, mixed>> */
    public function managerActionReport(string $day): array
    {
        return Db::all(
            "SELECT f.created_at AS event_at, f.kind AS action, r.res_no AS reference, f.description AS reason,
                    ABS(f.amount) AS amount, COALESCE(CONCAT(rp.first_name, ' ', rp.last_name), ru.username) AS requested_by,
                    COALESCE(CONCAT(ap.first_name, ' ', ap.last_name), au.username) AS approved_by
               FROM hotel_folio_items f
               JOIN hotel_reservations r ON r.reservation_id = f.reservation_id
               LEFT JOIN users ru ON ru.user_id = f.requested_by
               LEFT JOIN users au ON au.user_id = f.approved_by
               LEFT JOIN employees rp ON rp.user_id = ru.user_id
               LEFT JOIN employees ap ON ap.user_id = au.user_id
              WHERE f.kind IN ('Discount', 'Refund') AND f.requested_by IS NOT NULL AND DATE(f.created_at) = ?
              ORDER BY f.created_at DESC",
            [$day],
        );
    }

    /** @return array{arrivals: int, inhouse: int, departures: int} */
    public function counts(): array
    {
        return [
            'arrivals' => (int) Db::val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Confirmed' AND arrival <= CURDATE()"),
            'inhouse' => (int) Db::val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Checked in'"),
            'departures' => (int) Db::val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Checked in' AND departure <= CURDATE()"),
        ];
    }
}
