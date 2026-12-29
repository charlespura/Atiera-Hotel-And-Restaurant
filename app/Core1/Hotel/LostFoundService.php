<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Files\UploadStore;
use App\Support\Format;
use App\Support\ListPage;
use App\Support\Lookups;
use App\Support\Mail\SendGuestEmail;
use App\Support\Mail\StaffNote;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * CORE1 Lost & Found: found items, storage custody, guest inquiries, matching, release, and disposal.
 *
 * @phpstan-import-type Listed from ListPage
 */
final class LostFoundService
{
    public const AREAS = ['Room', 'Restaurant', 'Other'];

    public const INQUIRY_SOURCES = ['Front desk', 'Phone', 'Email'];

    public const OPEN_STATUSES = ['Reported', 'In storage', 'Matched', 'For disposal'];

    public const COURIERS = ['LBC', 'J&T Express', 'JRS Express', '2GO Express', 'Lalamove', 'Grab Express', 'Other'];

    private const KEEP_MORE_DAYS = 30;

    private const CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const ITEM_COLUMNS = "i.*, rm.room_no, o.name AS outlet_name,
            CONCAT(fe.first_name, ' ', fe.last_name) AS finder_name, fe.user_id AS finder_user_id,
            q.ref_no AS inquiry_ref, q.guest_name AS owner_name, q.email AS owner_email, q.phone AS owner_phone";

    private const ITEM_FROM = 'lost_items i
       LEFT JOIN hotel_rooms rm ON rm.room_id = i.room_id
       LEFT JOIN rest_outlets o ON o.outlet_id = i.outlet_id
       LEFT JOIN employees fe ON fe.employee_id = i.found_by_employee_id
       LEFT JOIN lost_inquiries q ON q.inquiry_id = i.inquiry_id';

    private const ITEM_SELECT = 'SELECT '.self::ITEM_COLUMNS.' FROM '.self::ITEM_FROM;

    /** An item in one of these states is finished and only in the history. */
    private const FINISHED = ['Claimed', 'Shipped', 'Disposed'];

    public function __construct(
        private BudgetGuard $budgets,
        private UploadStore $uploads,
        private Notifier $notifier,
        private Settings $settings,
        private AuditTrail $audit,
    ) {}

    public static function holdUntil(string $behavior, string $foundAt, int $holdDays = 180, int $perishableDays = 1): string
    {
        $days = $behavior === 'perishable' ? max(0, $perishableDays) : max(1, $holdDays);

        return date('Y-m-d', (int) strtotime(substr($foundAt, 0, 10)." +$days days"));
    }

    /**
     * @param array<string, mixed> $item
     * @return list<string>
     */
    public static function disposalMethods(array $item): array
    {
        if (($item['behavior'] ?? '') === 'cash') {
            return ['Turn over to FIN'];
        }

        return array_merge(['Donate', 'Destroy'], ! empty($item['found_by_employee_id']) ? ['Give to finder'] : []);
    }

    public static function newClaimCode(): string
    {
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= self::CODE_CHARS[random_int(0, strlen(self::CODE_CHARS) - 1)];
        }

        return $code;
    }

    public static function claimCodeHash(string $itemId, string $code): string
    {
        return hash('sha256', $itemId.'|'.strtoupper((string) preg_replace('/\s+/', '', $code)));
    }

    /** @param array<string, mixed> $item */
    public static function placeLabel(array $item): string
    {
        $parts = [];
        if (! empty($item['room_no'])) {
            $parts[] = 'Room '.$item['room_no'];
        }
        if (! empty($item['outlet_name'])) {
            $parts[] = $item['outlet_name'];
        }
        if (! empty($item['found_place'])) {
            $parts[] = $item['found_place'];
        }

        return $parts !== [] ? implode(' · ', $parts) : (string) ($item['found_area'] ?? '');
    }

    /** @return ?array<string, mixed> */
    public function find(string $id): ?array
    {
        return $id === '' ? null : Db::one(self::ITEM_SELECT.' WHERE i.item_id = ?', [$id]);
    }

    /** @return ?array<string, mixed> */
    public function findInquiry(string $id): ?array
    {
        return $id === '' ? null : Db::one(
            'SELECT q.*, i.tag_no FROM lost_inquiries q LEFT JOIN lost_items i ON i.item_id = q.item_id WHERE q.inquiry_id = ?',
            [$id],
        );
    }

    /** @return list<array<string, mixed>> */
    public function openItems(): array
    {
        return Db::all(
            self::ITEM_SELECT." WHERE i.status IN ('Reported', 'In storage', 'Matched', 'For disposal')
              ORDER BY CASE i.status WHEN 'Reported' THEN 1 WHEN 'For disposal' THEN 2 WHEN 'Matched' THEN 3 WHEN 'In storage' THEN 4 ELSE 5 END,
                       i.hold_until IS NULL, i.hold_until, i.found_at",
        );
    }

    /** @return Listed one page of the finished items, all or in one status, the latest first */
    public function history(string $status, ListPage $list): array
    {
        $states = in_array($status, self::FINISHED, true) ? [$status] : self::FINISHED;

        return $list->read(
            self::ITEM_COLUMNS, self::ITEM_FROM, 'i.status IN ('.implode(', ', array_fill(0, count($states), '?')).')', $states,
            'COALESCE(i.released_at, i.disposed_at, i.updated_at) DESC, i.tag_no DESC',
            ['i.description', 'i.tag_no', 'i.category', 'rm.room_no', 'o.name', 'i.found_place', 'i.found_area', 'i.storage_location', 'q.guest_name', 'i.status'],
        );
    }

    /** @return array<string, int> how many finished items there are per status */
    public function historyCounts(): array
    {
        return array_map('intval', array_column(Db::all("SELECT status, COUNT(*) AS n FROM lost_items WHERE status IN ('Claimed', 'Shipped', 'Disposed') GROUP BY status ORDER BY status"), 'n', 'status'));
    }

    /** @return list<array<string, mixed>> */
    public function reportedBy(string $userId): array
    {
        return Db::all(self::ITEM_SELECT.' WHERE i.reported_by = ? ORDER BY i.found_at DESC LIMIT 300', [$userId]);
    }

    /** @return list<array<string, mixed>> the inquiries still being worked on */
    public function inquiries(): array
    {
        return Db::all(
            "SELECT q.*, i.tag_no, i.status AS item_status
               FROM lost_inquiries q
               LEFT JOIN lost_items i ON i.item_id = q.item_id
              WHERE q.status IN ('Open', 'Matched')
              ORDER BY q.status = 'Open' DESC, q.created_at DESC LIMIT 2000",
        );
    }

    /** @return Listed one page of the inquiries closed as not found, newest first */
    public function closedInquiries(ListPage $list): array
    {
        return $list->read(
            'q.*, i.tag_no, i.status AS item_status', 'lost_inquiries q LEFT JOIN lost_items i ON i.item_id = q.item_id',
            "q.status = 'Not found'", [], 'q.created_at DESC, q.ref_no DESC', ['q.description', 'q.ref_no', 'q.source', 'q.guest_name', 'q.phone', 'q.email'],
        );
    }

    /** @return list<array<string, mixed>> */
    public function events(string $itemId): array
    {
        return Db::all(
            "SELECT ev.*, CONCAT(e.first_name, ' ', e.last_name) AS who
               FROM lost_item_events ev
               LEFT JOIN employees e ON e.user_id = ev.user_id
              WHERE ev.item_id = ?
              ORDER BY ev.created_at, ev.event_id",
            [$itemId],
        );
    }

    /** @return array<string, int> to_receive, stored, matched, disposal, expiring, inquiries */
    public function counts(): array
    {
        $expiringDate = date('Y-m-d', strtotime('+14 days'));
        $row = Db::one(
            "SELECT COALESCE(SUM(status = 'Reported'), 0) AS to_receive,
                    COALESCE(SUM(status IN ('In storage', 'Matched')), 0) AS stored,
                    COALESCE(SUM(status = 'Matched'), 0) AS matched,
                    COALESCE(SUM(status = 'For disposal'), 0) AS disposal,
                    COALESCE(SUM(status = 'In storage' AND hold_until <= ?), 0) AS expiring
               FROM lost_items
              WHERE status IN ('Reported', 'In storage', 'Matched', 'For disposal')",
            [$expiringDate],
        ) ?? [];
        $row['inquiries'] = (int) Db::val("SELECT COUNT(*) FROM lost_inquiries WHERE status = 'Open'");

        return array_map('intval', $row);
    }

    /** @return list<array<string, mixed>> */
    public function roomGuests(?string $roomId, string $foundAt): array
    {
        if (! $roomId) {
            return [];
        }
        $day = substr($foundAt, 0, 10);
        $prevDay = date('Y-m-d', (int) strtotime("$day -1 day"));

        return Db::all(
            "SELECT r.reservation_id, r.res_no, r.arrival, r.departure, r.status, g.guest_id,
                    CONCAT(g.first_name, ' ', g.last_name) AS guest_name, g.email, g.phone
               FROM hotel_reservations r
               JOIN hotel_guests g ON g.guest_id = r.guest_id
              WHERE r.room_id = ? AND r.status IN ('Checked in', 'Checked out') AND r.arrival <= ? AND r.departure >= ?
              ORDER BY r.departure DESC LIMIT 3",
            [$roomId, $day, $prevDay],
        );
    }

    /**
     * @param array<string, mixed> $item
     * @return list<array<string, mixed>>
     */
    public function inquiriesFor(array $item): array
    {
        $day = substr((string) $item['found_at'], 0, 10);
        $from = date('Y-m-d', (int) strtotime("$day -14 days"));
        $to = date('Y-m-d', (int) strtotime("$day +1 day"));
        $reservations = array_column($this->roomGuests($item['room_id'] ?? null, (string) $item['found_at']), 'reservation_id');

        $rows = Db::all(
            "SELECT q.* FROM lost_inquiries q
              WHERE q.status = 'Open'
                AND (q.category = ? OR q.category IS NULL OR q.lost_on IS NULL OR q.lost_on BETWEEN ? AND ?)
              ORDER BY q.created_at DESC LIMIT 50",
            [$item['category'], $from, $to],
        );
        foreach ($rows as &$q) {
            $q['score'] = ($q['category'] === $item['category'] ? 2 : 0)
                + (! empty($q['lost_on']) && abs(strtotime((string) $q['lost_on']) - strtotime($day)) <= 2 * 86400 ? 1 : 0)
                + (! empty($q['reservation_id']) && in_array($q['reservation_id'], $reservations, true) ? 3 : 0);
        }
        unset($q);
        usort($rows, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($rows, 0, 10);
    }

    /**
     * @param array<string, mixed> $inquiry
     * @return list<array<string, mixed>>
     */
    public function itemsFor(array $inquiry): array
    {
        $since = ! empty($inquiry['lost_on'])
            ? date('Y-m-d', (int) strtotime((string) $inquiry['lost_on'].' -1 day'))
            : date('Y-m-d', (int) strtotime((string) $inquiry['created_at'].' -60 days'));
        $room = ! empty($inquiry['reservation_id'])
            ? Db::val('SELECT room_id FROM hotel_reservations WHERE reservation_id = ?', [$inquiry['reservation_id']])
            : null;
        $rows = Db::all(
            self::ITEM_SELECT." WHERE i.status IN ('Reported', 'In storage') AND i.found_at >= ? AND (i.category = ? OR ? IS NULL OR i.room_id = ?)
              ORDER BY i.found_at LIMIT 50",
            [$since, (string) $inquiry['category'], $inquiry['category'], $room],
        );
        foreach ($rows as &$i) {
            $i['score'] = ($i['category'] === $inquiry['category'] ? 2 : 0) + ($room && $i['room_id'] === $room ? 3 : 0);
        }
        unset($i);
        usort($rows, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($rows, 0, 15);
    }

    /**
     * @param array<string, string|null> $me
     * @param array<mixed> $in
     * @return array<string, mixed>
     */
    public function report(array $me, bool $canManage, array $in, ?UploadedFile $photo): array
    {
        $category = (string) ($in['category'] ?? '');
        $behavior = Lookups::typeBehavior('lost_item_category', $category) ?? 'standard';
        $area = in_array($in['found_area'] ?? '', self::AREAS, true) ? (string) $in['found_area'] : 'Other';
        $foundAtObj = \DateTime::createFromFormat('Y-m-d\TH:i', (string) ($in['found_at'] ?? ''));
        $foundAt = $foundAtObj ? $foundAtObj->format('Y-m-d H:i:00') : null;
        $description = mb_substr(trim((string) ($in['description'] ?? '')), 0, 500);
        $room = $area === 'Room' && ! empty($in['room_id']) ? Db::one('SELECT room_id, room_no FROM hotel_rooms WHERE room_id = ?', [$in['room_id']]) : null;
        $outlet = $area === 'Restaurant' && ! empty($in['outlet_id']) ? Db::one('SELECT outlet_id, name FROM rest_outlets WHERE outlet_id = ?', [$in['outlet_id']]) : null;
        $finder = $canManage && ! empty($in['found_by_employee_id']) ? (string) $in['found_by_employee_id'] : ($me['employee_id'] ?? null);

        if (! Lookups::typeIsActive('lost_item_category', $category)) {
            throw new RuleViolation(__('Choose what kind of item it is.'), field: 'category');
        }
        if ($description === '') {
            throw new RuleViolation(__('Describe the item: colour, brand, what is inside.'), field: 'description');
        }
        if (! $foundAt || strtotime($foundAt) > time() + 300) {
            throw new RuleViolation(__('Enter when the item was found (not in the future).'), field: 'found_at');
        }
        if (strtotime($foundAt) < strtotime('-60 days')) {
            throw new RuleViolation(__('Items found more than 60 days ago: ask the Lost & Found desk to log them.'), field: 'found_at');
        }
        if ($area === 'Room' && ! $room) {
            throw new RuleViolation(__('Choose the room where the item was found.'), field: 'room_id');
        }
        if ($area === 'Restaurant' && ! $outlet) {
            throw new RuleViolation(__('Choose the restaurant or bar where the item was found.'), field: 'outlet_id');
        }
        if ($area === 'Other' && trim((string) ($in['found_place'] ?? '')) === '') {
            throw new RuleViolation(__('Say where the item was found (lobby, pool, parking…).'), field: 'found_place');
        }
        if ($finder && $finder !== ($me['employee_id'] ?? null) && ! Db::val('SELECT 1 FROM employees WHERE employee_id = ?', [$finder])) {
            throw new RuleViolation(__('Choose the employee who found the item.'), field: 'found_by_employee_id');
        }

        $photoPath = $photo ? $this->uploads->store($photo, 'lostfound', ['jpg', 'jpeg', 'png'], 8 * 1048576) : null;
        $id = (string) Str::uuid();

        $tag = Db::tx(function () use ($id, $category, $behavior, $description, $area, $room, $outlet, $in, $foundAt, $finder, $me, $photoPath): string {
            $tag = $this->budgets->nextNumber('LF');
            Db::exec(
                'INSERT INTO lost_items (item_id, tag_no, category, behavior, description, found_area, room_id, outlet_id, found_place, found_at, found_by_employee_id, reported_by, photo_path, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $id, $tag, $category, $behavior, $description, $area,
                    $room['room_id'] ?? null, $outlet['outlet_id'] ?? null,
                    mb_substr(trim((string) ($in['found_place'] ?? '')), 0, 160) ?: null,
                    $foundAt, $finder, $me['user_id'], $photoPath,
                    mb_substr(trim((string) ($in['notes'] ?? '')), 0, 500) ?: null,
                ],
            );
            $this->event($id, 'Reported', $category.': '.$description, (string) $me['user_id']);

            return $tag;
        });

        $item = $this->find($id) ?? [];
        $this->notifier->permission(
            'lostfound.manage',
            null,
            'lost_items',
            $id,
            'Found item to receive: '.$tag,
            $category.' found at '.self::placeLabel($item).'. Bring it to the Lost & Found desk.',
            ['alerts' => $behavior === 'valuable' || $behavior === 'cash'],
        );

        return $item;
    }

    /**
     * @param array<string, mixed>|null $item
     * @param array<string, string|null> $me
     * @param array<mixed> $in
     */
    public function receive(?array $item, array $me, array $in): void
    {
        $this->expect($item, ['Reported']);
        $location = mb_substr(trim((string) ($in['storage_location'] ?? '')), 0, 64);
        $seal = mb_substr(trim((string) ($in['seal_no'] ?? '')), 0, 40);
        $second = mb_substr(trim((string) ($in['second_custodian'] ?? '')), 0, 128);
        $cash = isset($in['cash_amount']) && is_numeric($in['cash_amount']) ? round((float) $in['cash_amount'], 2) : null;
        $receipt = mb_substr(trim((string) ($in['fin_receipt_no'] ?? '')), 0, 40);

        if ($item['behavior'] === 'cash') {
            if ($cash === null || $cash <= 0) {
                throw new RuleViolation(__('Count the cash and enter the amount.'));
            }
            if ($receipt === '') {
                throw new RuleViolation(__('Turn the cash over to the FIN cashier and enter their receipt number.'));
            }
            $location = $location !== '' ? $location : 'FIN cashier';
        } elseif ($location === '') {
            throw new RuleViolation(__('Enter where the item is kept (shelf, bin, safe, fridge).'));
        }
        if ($item['behavior'] === 'valuable' && ($seal === '' || $second === '')) {
            throw new RuleViolation(__('Valuables go in the safe in a sealed bag: enter the seal number and the second person who checked it.'));
        }

        $hold = self::holdUntil(
            (string) $item['behavior'],
            (string) $item['found_at'],
            (int) $this->settings->get('lostfound_hold_days', '180'),
            (int) $this->settings->get('lostfound_perishable_days', '1'),
        );

        Db::tx(function () use ($item, $me, $location, $seal, $second, $cash, $receipt, $hold): void {
            Db::exec(
                "UPDATE lost_items SET status = 'In storage', storage_location = ?, seal_no = ?, second_custodian = ?, cash_amount = ?, fin_receipt_no = ?,
                        received_by = ?, received_at = ?, hold_until = ? WHERE item_id = ? AND status = 'Reported'",
                [
                    $location, $seal ?: null, $second ?: null,
                    $item['behavior'] === 'cash' ? $cash : null,
                    $receipt ?: null, $me['user_id'], date('Y-m-d H:i:s'), $hold, $item['item_id'],
                ],
            );
            $note = 'Kept at '.$location
                .($seal ? ', seal '.$seal.' (with '.$second.')' : '')
                .($receipt ? ', '.Format::money($cash).' to FIN, receipt '.$receipt : '')
                .'. Kept until '.Format::date($hold).'.';
            $this->event((string) $item['item_id'], 'Received', $note, (string) $me['user_id']);
        });

        if ($item['behavior'] === 'cash') {
            $this->notifier->permission(
                'ledger.post',
                null,
                'lost_items',
                (string) $item['item_id'],
                'Found cash turned over: '.$item['tag_no'],
                Format::money($cash).' (receipt '.$receipt.') is held for its owner until '.Format::date($hold).'.',
                ['action' => false, 'alerts' => false],
            );
        }
    }

    /**
     * @param array<string, mixed>|null $item
     * @param array<string, string|null> $me
     */
    public function move(?array $item, array $me, string $location): void
    {
        $this->expect($item, ['In storage', 'Matched']);
        $location = mb_substr(trim($location), 0, 64);
        if ($location === '' || $location === $item['storage_location']) {
            throw new RuleViolation(__('Enter the new storage place.'));
        }
        Db::exec('UPDATE lost_items SET storage_location = ? WHERE item_id = ?', [$location, $item['item_id']]);
        $this->event((string) $item['item_id'], 'Moved', 'From '.$item['storage_location'].' to '.$location.'.', (string) $me['user_id']);
    }

    /**
     * A guest checks their report on the guest website: reference number and the email it was filed with.
     *
     * @return array<string, mixed>|null
     */
    public function guestStatus(string $refNo, string $email): ?array
    {
        $refNo = strtoupper(trim($refNo));
        $email = mb_strtolower(trim($email));
        if ($refNo === '' || $email === '') {
            return null;
        }

        return Db::one('SELECT ref_no, guest_name, description, lost_on, status, created_at, closed_at FROM lost_inquiries WHERE ref_no = ? AND LOWER(email) = ?', [$refNo, $email]);
    }

    /**
     * @param array<string, string|null>|null $me
     * @param array<mixed> $in
     * @return array<string, mixed>
     */
    public function createInquiry(array $in, string $source, ?array $me): array
    {
        $name = mb_substr(trim((string) ($in['guest_name'] ?? '')), 0, 128);
        $email = mb_strtolower(mb_substr(trim((string) ($in['email'] ?? '')), 0, 128));
        $phone = mb_substr(trim((string) ($in['phone'] ?? '')), 0, 40);
        $description = mb_substr(trim((string) ($in['description'] ?? '')), 0, 500);
        $category = (string) ($in['category'] ?? '');
        $lostOnRaw = (string) ($in['lost_on'] ?? '');
        $lostOnObj = \DateTime::createFromFormat('Y-m-d', $lostOnRaw);
        $lostOn = $lostOnObj && $lostOnObj->format('Y-m-d') === $lostOnRaw ? $lostOnRaw : null;
        $resNo = strtoupper(trim((string) ($in['res_no'] ?? '')));
        $reservation = $resNo !== '' ? Db::one('SELECT reservation_id, guest_id FROM hotel_reservations WHERE res_no = ?', [$resNo]) : null;

        if ($name === '' || $description === '') {
            throw new RuleViolation(__("Enter the guest's name and describe the item."));
        }
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuleViolation(__('Enter a valid email address.'));
        }
        if ($source === 'Guest website' && $email === '') {
            throw new RuleViolation(__('Enter your email address so we can reach you.'));
        }
        if ($email === '' && $phone === '') {
            throw new RuleViolation(__('Enter an email address or a phone number to reach the guest.'));
        }
        if ($category !== '' && ! Lookups::typeIsActive('lost_item_category', $category)) {
            throw new RuleViolation(__('Choose what kind of item it is.'));
        }
        if ($lostOn && ($lostOn > date('Y-m-d') || $lostOn < date('Y-m-d', strtotime('-1 year')))) {
            throw new RuleViolation(__('Enter the day the item was lost (within the last year).'));
        }
        if ($source === 'Guest website' && $resNo !== '' && ! $reservation) {
            throw new RuleViolation(__('We could not find that booking number. Check it, or leave it empty.'));
        }

        $id = (string) Str::uuid();
        $ref = Db::tx(function () use ($id, $source, $name, $email, $phone, $reservation, $category, $description, $in, $lostOn, $me): string {
            $ref = $this->budgets->nextNumber('LQ');
            Db::exec(
                'INSERT INTO lost_inquiries (inquiry_id, ref_no, source, guest_name, email, phone, guest_id, reservation_id, category, description, lost_place, lost_on, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $id, $ref, $source, $name, $email ?: null, $phone ?: null,
                    $reservation['guest_id'] ?? null, $reservation['reservation_id'] ?? null,
                    $category ?: null, $description,
                    mb_substr(trim((string) ($in['lost_place'] ?? '')), 0, 160) ?: null,
                    $lostOn, $me['user_id'] ?? null,
                ],
            );

            return $ref;
        });

        $this->audit->log('lostfound.inquiry', [], ['description' => "Lost item inquiry $ref ($source): $description"]);
        if ($source !== 'Hotel record') {
            $this->notifier->permission('lostfound.manage', null, 'lost_inquiries', $id, 'Guest lost an item: '.$ref, $name.': '.mb_substr($description, 0, 160));
        }
        if ($email !== '') {
            $this->mailGuest(['inquiry_id' => $id, 'ref_no' => $ref, 'guest_name' => $name, 'email' => $email], "We received your report ($ref)", [
                "Hi $name, we received your report about a lost item: \"$description\".",
                "Your reference number is $ref. Our Lost & Found desk checks the items we find and will contact you if we find it.",
                'You can check the status any time on our website under "Lost something?" with this reference number and your email address.',
            ], 'that we received the lost item report', 'Please check the email address with the guest.');
        }

        return $this->findInquiry($id) ?? [];
    }

    /**
     * @param array<string, mixed>|null $item
     * @param array<string, string|null> $me
     * @return array<string, mixed>
     */
    public function inquiryFromStay(?array $item, array $me, string $reservationId): array
    {
        $this->expect($item, ['Reported', 'In storage']);
        $stay = null;
        foreach ($this->roomGuests($item['room_id'] ?? null, (string) $item['found_at']) as $guest) {
            if ($guest['reservation_id'] === $reservationId) {
                $stay = $guest;
            }
        }
        if (! $stay) {
            throw new RuleViolation(__('Choose one of the guests who stayed in the room.'));
        }

        $open = ! empty($item['category'])
            ? Db::one("SELECT inquiry_id FROM lost_inquiries WHERE reservation_id = ? AND status = 'Open' AND category = ? LIMIT 1", [$reservationId, $item['category']])
            : Db::one("SELECT inquiry_id FROM lost_inquiries WHERE reservation_id = ? AND status = 'Open' AND category IS NULL LIMIT 1", [$reservationId]);
        if ($open) {
            return $this->findInquiry((string) $open['inquiry_id']) ?? [];
        }

        return $this->createInquiry([
            'guest_name' => $stay['guest_name'],
            'email' => (string) ($stay['email'] ?? ''),
            'phone' => (string) ($stay['phone'] ?? ''),
            'res_no' => $stay['res_no'],
            'category' => $item['category'],
            'description' => $item['description'],
            'lost_place' => self::placeLabel($item),
            'lost_on' => substr((string) $item['found_at'], 0, 10),
        ], 'Hotel record', $me);
    }

    /**
     * @param array<string, mixed>|null $inquiry
     * @param array<string, mixed>|null $item
     * @param array<string, string|null> $me
     */
    public function match(?array $item, ?array $inquiry, array $me): ?string
    {
        $this->expect($item, ['In storage']);
        if (! $inquiry || $inquiry['status'] !== 'Open') {
            throw new RuleViolation(__('That inquiry is no longer open.'));
        }
        $code = self::newClaimCode();
        Db::tx(function () use ($item, $inquiry, $me, $code): void {
            Db::exec(
                "UPDATE lost_items SET status = 'Matched', inquiry_id = ?, claim_code_hash = ? WHERE item_id = ? AND status = 'In storage'",
                [$inquiry['inquiry_id'], self::claimCodeHash((string) $item['item_id'], $code), $item['item_id']],
            );
            Db::exec("UPDATE lost_inquiries SET status = 'Matched', item_id = ? WHERE inquiry_id = ?", [$item['item_id'], $inquiry['inquiry_id']]);
            $this->event((string) $item['item_id'], 'Matched', 'Owner: '.$inquiry['guest_name'].' ('.$inquiry['ref_no'].').', (string) $me['user_id']);
        });
        $this->tellInquirer($inquiry, 'Lost item claim matched: '.$inquiry['ref_no'],
            $inquiry['guest_name']."'s report ".$inquiry['ref_no'].' was matched to found item '.$item['tag_no'].' ('.$item['category'].'). The guest gets a claim code to pick it up.');

        if (! empty($inquiry['email'])) {
            $this->mailGuest($inquiry, 'We found your item ('.$inquiry['ref_no'].')', [
                'Hi '.$inquiry['guest_name'].', good news: we think we found your item ("'.$item['description'].'").',
                'Your claim code is '.$code.'. Bring it with a valid ID to the front desk, or reply to this email if you want us to send the item by courier (cash on delivery: you pay the courier).',
                'If someone else will pick it up for you, give them the claim code, a signed authorization letter and a copy of your ID.',
            ], 'that we found the item, with the claim code,', 'Please open the item and send a new claim code, or call the guest.', self::codeTopic($item));

            return null;
        }

        return $code;
    }

    /**
     * @param array<string, mixed>|null $item
     * @param array<string, string|null> $me
     */
    public function unmatch(?array $item, array $me, string $reason): void
    {
        $this->expect($item, ['Matched']);
        if (trim($reason) === '') {
            throw new RuleViolation(__('Say why the match is wrong.'));
        }
        Db::tx(function () use ($item, $me, $reason): void {
            Db::exec("UPDATE lost_inquiries SET status = 'Open', item_id = NULL WHERE inquiry_id = ?", [$item['inquiry_id']]);
            Db::exec("UPDATE lost_items SET status = 'In storage', inquiry_id = NULL, claim_code_hash = NULL WHERE item_id = ?", [$item['item_id']]);
            $this->event((string) $item['item_id'], 'Unmatched', mb_substr(trim($reason), 0, 400), (string) $me['user_id']);
        });
        SendGuestEmail::cancel(self::codeTopic((array) $item));
        $inquiry = $this->findInquiry((string) $item['inquiry_id']);
        if ($inquiry) {
            $this->tellInquirer($inquiry, 'Lost item claim not matched: '.$inquiry['ref_no'],
                'Found item '.$item['tag_no'].' is not '.$inquiry['guest_name']."'s after all. Reason: ".mb_substr(trim($reason), 0, 200).' The report is open again.');
        }
    }

    /**
     * @param array<string, mixed>|null $item
     * @param array<string, string|null> $me
     */
    public function resendCode(?array $item, array $me): ?string
    {
        $this->expect($item, ['Matched']);
        $inquiry = $this->findInquiry((string) $item['inquiry_id']);
        $code = self::newClaimCode();
        Db::exec('UPDATE lost_items SET claim_code_hash = ? WHERE item_id = ?', [self::claimCodeHash((string) $item['item_id'], $code), $item['item_id']]);
        $this->event((string) $item['item_id'], 'New claim code', null, (string) $me['user_id']);

        if ($inquiry && ! empty($inquiry['email'])) {
            $this->mailGuest($inquiry, 'Your new claim code ('.$inquiry['ref_no'].')', [
                'Hi '.$inquiry['guest_name'].', your new claim code for "'.$item['description'].'" is '.$code.'. The old code no longer works.',
            ], 'the new claim code', 'Please open the item and send a new claim code, or call the guest.', self::codeTopic($item));

            return null;
        }

        return $code;
    }

    /** @param array<string, mixed>|null $inquiry */
    public function closeInquiry(?array $inquiry, string $note): void
    {
        if (! $inquiry || $inquiry['status'] !== 'Open') {
            throw new RuleViolation(__('Only open inquiries can be closed.'));
        }
        Db::exec(
            "UPDATE lost_inquiries SET status = 'Not found', close_note = ?, closed_at = ? WHERE inquiry_id = ?",
            [mb_substr(trim($note), 0, 255) ?: null, date('Y-m-d H:i:s'), $inquiry['inquiry_id']],
        );
        $this->audit->log('lostfound.inquiry.close', [], ['description' => 'Lost item inquiry '.$inquiry['ref_no'].' closed: not found.']);
        $this->tellInquirer($inquiry, 'Lost item claim closed: '.$inquiry['ref_no'],
            $inquiry['guest_name']."'s report ".$inquiry['ref_no'].' was closed: the item was not found.'.(trim($note) !== '' ? ' Note: '.mb_substr(trim($note), 0, 200) : ''));
        if (! empty($inquiry['email'])) {
            $this->mailGuest($inquiry, 'About your lost item ('.$inquiry['ref_no'].')', [
                'Hi '.$inquiry['guest_name'].', we are sorry: we could not find "'.$inquiry['description'].'" among the items found at ATIERA.',
                'If you remember more details, reply to this email or call the front desk and we will look again.',
            ], 'that the item was not found', 'Please call or message the guest.');
        }
    }

    /**
     * @param array<string, mixed>|null $item
     * @param array<string, string|null> $me
     * @param array<mixed> $in
     */
    public function release(?array $item, array $me, array $in, ?UploadedFile $letter): string
    {
        $this->expect($item, ['Matched']);
        $method = ($in['method'] ?? '') === 'Courier' ? 'Courier' : 'Pickup';
        $inquiry = $this->findInquiry((string) $item['inquiry_id']);
        $letterPath = null;

        if ($method === 'Pickup') {
            $claimant = mb_substr(trim((string) ($in['claimant_name'] ?? '')), 0, 128);
            if (empty($item['claim_code_hash']) || ! hash_equals((string) $item['claim_code_hash'], self::claimCodeHash((string) $item['item_id'], (string) ($in['claim_code'] ?? '')))) {
                throw new RuleViolation(__('The claim code does not match. Ask the guest for the code from their email, or send a new code.'), field: 'claim_code');
            }
            if ($claimant === '') {
                throw new RuleViolation(__('Enter the name of the person picking up the item.'), field: 'claimant_name');
            }
            if (! Lookups::typeIsActive('visitor_id_type', (string) ($in['claimant_id_type'] ?? ''))) {
                throw new RuleViolation(__('Choose the type of ID they showed.'), field: 'claimant_id_type');
            }
            $isOwner = $inquiry && mb_strtolower((string) preg_replace('/\s+/', ' ', $claimant)) === mb_strtolower((string) preg_replace('/\s+/', ' ', (string) $inquiry['guest_name']));
            if (! $isOwner) {
                if (! $letter) {
                    throw new RuleViolation(__(':value1 is not the owner (:value2): upload the signed authorization letter.', ['value1' => $claimant, 'value2' => $inquiry['guest_name'] ?? '']), field: 'authorization');
                }
                $letterPath = $this->uploads->store($letter, 'lostfound', ['pdf', 'jpg', 'jpeg', 'png'], 8 * 1048576);
            }
            $note = 'Picked up by '.$claimant.($isOwner ? '' : ' for '.($inquiry['guest_name'] ?? '').' (authorization letter)').', '.$in['claimant_id_type'].' shown.';
        } else {
            $address = mb_substr(trim((string) ($in['ship_address'] ?? '')), 0, 255);
            $courier = in_array($in['courier'] ?? '', self::COURIERS, true) ? (string) $in['courier'] : '';
            $tracking = mb_substr(trim((string) ($in['tracking_no'] ?? '')), 0, 60);
            if ($item['behavior'] === 'cash' || $item['behavior'] === 'perishable') {
                throw new RuleViolation(__('Cash and perishables are not sent by courier: the guest picks them up.'), field: 'method');
            }
            if ($address === '' || $courier === '' || $tracking === '') {
                throw new RuleViolation(__('Enter the address, the courier and the tracking number.'));
            }
            $claimant = (string) ($inquiry['guest_name'] ?? '');
            $note = 'Sent by '.$courier.' (COD), tracking '.$tracking.', to '.$address.'.';
        }

        $status = $method === 'Courier' ? 'Shipped' : 'Claimed';
        Db::tx(function () use ($item, $me, $in, $method, $claimant, $letterPath, $status, $note): void {
            Db::exec(
                "UPDATE lost_items SET status = ?, release_method = ?, claimant_name = ?, claimant_id_type = ?, authorization_path = ?, ship_address = ?, courier = ?, tracking_no = ?,
                        released_by = ?, released_at = ?, claim_code_hash = NULL WHERE item_id = ? AND status = 'Matched'",
                [
                    $status, $method, $claimant,
                    $method === 'Pickup' ? $in['claimant_id_type'] : null,
                    $letterPath,
                    $method === 'Courier' ? mb_substr(trim((string) ($in['ship_address'] ?? '')), 0, 255) : null,
                    $method === 'Courier' ? $in['courier'] : null,
                    $method === 'Courier' ? mb_substr(trim((string) ($in['tracking_no'] ?? '')), 0, 60) : null,
                    $me['user_id'], date('Y-m-d H:i:s'), $item['item_id'],
                ],
            );
            Db::exec("UPDATE lost_inquiries SET status = 'Resolved', closed_at = ? WHERE inquiry_id = ?", [date('Y-m-d H:i:s'), $item['inquiry_id']]);
            $this->event((string) $item['item_id'], $status, $note, (string) $me['user_id']);
        });

        if ($method === 'Courier' && $inquiry && ! empty($inquiry['email'])) {
            $this->mailGuest($inquiry, 'Your item is on its way ('.$inquiry['ref_no'].')', [
                'Hi '.$inquiry['guest_name'].', we sent "'.$item['description'].'" by '.$in['courier'].', tracking number '.trim((string) $in['tracking_no']).'.',
                'The courier fee is cash on delivery: please pay the courier when it arrives.',
            ], 'that the item was sent by courier, with the tracking number,', 'Please call or message the guest.');
        }
        $this->tellFinder($item, $me, 'The item you found was returned', $item['tag_no'].' ('.$item['category'].') is back with its owner. Thank you for your honesty!');

        return $note;
    }

    /**
     * Items whose hold date has passed (for the daily job, php artisan lostfound:expire).
     *
     * @return list<array<string, mixed>>
     */
    public function expired(): array
    {
        return Db::all("SELECT item_id, tag_no, category, description FROM lost_items WHERE status = 'In storage' AND hold_until < ? ORDER BY hold_until", [date('Y-m-d')]);
    }

    /**
     * Items whose hold ends within $days (for the daily job): the Lost & Found team hears once per item, so they can
     * still reach the owner before it goes for disposal.
     */
    public function warnExpiring(int $days = 3): int
    {
        $rows = Db::all(
            "SELECT item_id, tag_no, category, description, hold_until FROM lost_items WHERE status = 'In storage' AND hold_until >= ? AND hold_until <= ? ORDER BY hold_until",
            [date('Y-m-d'), date('Y-m-d', (int) strtotime('+'.max(0, $days).' days'))],
        );
        $warned = 0;
        foreach ($rows as $row) {
            $title = 'Hold ends soon: '.$row['tag_no'];
            if (Db::val('SELECT 1 FROM notifications WHERE source_table = ? AND source_id = ? AND title = ? LIMIT 1', ['lost_items', $row['item_id'], $title])) {
                continue;
            }
            $this->notifier->permission(
                'lostfound.manage',
                null,
                'lost_items',
                (string) $row['item_id'],
                $title,
                $row['category'].': '.mb_substr((string) $row['description'], 0, 120).'. It is kept until '.Format::date((string) $row['hold_until']).', then it goes for disposal unless its owner claims it.',
                ['action' => false],
            );
            $warned++;
        }

        return $warned;
    }

    /**
     * @param array<string, mixed>|null $item
     * @param array<string, string|null>|null $me
     */
    public function proposeDisposal(?array $item, ?array $me, string $reason): void
    {
        $this->expect($item, ['In storage']);
        $byJob = $me === null;
        if (! $byJob && trim($reason) === '') {
            throw new RuleViolation(__('Say why the item should be disposed of before its hold date.'));
        }
        $reason = $byJob ? 'Not claimed by '.Format::date((string) $item['hold_until']).'.' : mb_substr(trim($reason), 0, 255);
        Db::exec(
            "UPDATE lost_items SET status = 'For disposal', disposal_reason = ?, disposal_proposed_by = ?, disposal_proposed_at = ? WHERE item_id = ? AND status = 'In storage'",
            [$reason, $me['user_id'] ?? null, date('Y-m-d H:i:s'), $item['item_id']],
        );
        $this->event((string) $item['item_id'], 'For disposal', $reason, $me['user_id'] ?? null);
        $this->notifier->permission(
            'lostfound.dispose',
            null,
            'lost_items',
            (string) $item['item_id'],
            'Disposal to approve: '.$item['tag_no'],
            $item['category'].': '.mb_substr((string) $item['description'], 0, 120).'. '.$reason,
            ['once' => $byJob],
        );
    }

    /**
     * @param array<string, mixed>|null $item
     * @param array<string, string|null> $me
     */
    public function decideDisposal(?array $item, array $me, bool $keep, string $method, string $witness, string $note): string
    {
        $this->expect($item, ['For disposal']);
        if (! empty($item['disposal_proposed_by']) && $item['disposal_proposed_by'] === $me['user_id']) {
            throw new RuleViolation(__('You proposed this disposal: another approver decides it.'));
        }
        if ($keep) {
            $hold = date('Y-m-d', strtotime('+'.self::KEEP_MORE_DAYS.' days'));
            Db::exec(
                "UPDATE lost_items SET status = 'In storage', hold_until = ?, disposal_reason = NULL, disposal_proposed_by = NULL, disposal_proposed_at = NULL WHERE item_id = ?",
                [$hold, $item['item_id']],
            );
            $this->event((string) $item['item_id'], 'Kept longer', 'Kept until '.Format::date($hold).($note !== '' ? ': '.mb_substr(trim($note), 0, 300) : '.'), (string) $me['user_id']);

            return 'kept until '.Format::date($hold);
        }

        $witness = mb_substr(trim($witness), 0, 128);
        if (! in_array($method, self::disposalMethods($item), true)) {
            throw new RuleViolation(__('Choose how the item is disposed of.'));
        }
        if ($witness === '' || mb_strtolower($witness) === mb_strtolower((string) ($me['name'] ?? ''))) {
            throw new RuleViolation(__('Enter the witness: another person who sees the item disposed of.'));
        }

        Db::tx(function () use ($item, $me, $method, $witness, $note): void {
            Db::exec(
                "UPDATE lost_items SET status = 'Disposed', disposal_method = ?, disposal_witness = ?, disposed_by = ?, disposed_at = ? WHERE item_id = ? AND status = 'For disposal'",
                [$method, $witness, $me['user_id'], date('Y-m-d H:i:s'), $item['item_id']],
            );
            $this->event((string) $item['item_id'], 'Disposed', $method.', witness '.$witness.($note !== '' ? '. '.mb_substr(trim($note), 0, 300) : '.'), (string) $me['user_id']);
        });
        if ($method === 'Give to finder') {
            $this->tellFinder($item, $me, 'The item you found is yours', $item['tag_no'].' ('.$item['category'].') was not claimed. Pick it up at the Lost & Found desk.');
        }

        return strtolower($method);
    }

    /**
     * @param list<string> $statuses
     * @param array<string, mixed>|null $item
     */
    private function expect(?array $item, array $statuses): void
    {
        if (! $item) {
            throw new RuleViolation(__('Item not found.'));
        }
        if (! in_array($item['status'], $statuses, true)) {
            throw new RuleViolation(__('This item is :value1: that step is not possible any more. Reload the page.', ['value1' => strtolower((string) $item['status'])]));
        }
    }

    private function event(string $itemId, string $action, ?string $note, ?string $userId): void
    {
        Db::exec('INSERT INTO lost_item_events (event_id, item_id, action, note, user_id) VALUES (?, ?, ?, ?, ?)', [(string) Str::uuid(), $itemId, $action, $note, $userId]);
        $tag = Db::val('SELECT tag_no FROM lost_items WHERE item_id = ?', [$itemId]);
        $this->audit->log('lostfound.'.strtolower(str_replace(' ', '_', $action)), [], ['description' => "Lost & Found $tag: $action".($note ? " · $note" : '')]);
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, string|null> $me
     */
    private function tellFinder(array $item, array $me, string $title, string $message): void
    {
        $reporter = $item['finder_user_id'] ?: $item['reported_by'];
        if ($reporter && $reporter !== $me['user_id']) {
            $this->notifier->user('employee', (string) $reporter, null, 'lost_items', (string) $item['item_id'], $title, $message, true, false);
        }
    }

    /**
     * The staff member who logged a lost-item report hears what became of it (not when they did it themselves).
     *
     * @param array<string, mixed> $inquiry
     */
    private function tellInquirer(array $inquiry, string $title, string $message): void
    {
        $creator = (string) ($inquiry['created_by'] ?? '');
        if ($creator !== '' && $creator !== (string) (auth()->id() ?? '')) {
            $this->notifier->user('employee', $creator, null, 'lost_inquiries', (string) $inquiry['inquiry_id'], $title, $message);
        }
    }

    /** @param array<string, mixed> $item */
    private static function codeTopic(array $item): string
    {
        return 'claim-code:'.$item['item_id'];
    }

    /**
     * Email the guest in the background. If it never goes out, the Lost & Found team is told: "The email telling (guest)
     * $news could not be sent", and $then, what to do. A claim code is never in that message.
     *
     * @param array<string, mixed> $inquiry
     * @param list<string> $paragraphs
     */
    private function mailGuest(array $inquiry, string $subject, array $paragraphs, string $news, string $then, ?string $topic = null): void
    {
        if (app()->isLocal()) {
            return;
        }
        $html = implode('', array_map(static fn (string $p): string => '<p>'.e($p).'</p>', $paragraphs))
            .'<p style="color:#68758b;font-size:13px">ATIÉRA Hotel &amp; Restaurant · Lost &amp; Found</p>';
        SendGuestEmail::later((string) $inquiry['email'], $subject, $html, new StaffNote(
            'lostfound.manage', null, 'lost_inquiries', (string) $inquiry['inquiry_id'], 'Guest email not sent: '.$inquiry['ref_no'],
            'The email telling '.$inquiry['guest_name'].' '.$news.' could not be sent to '.$inquiry['email'].'. '.$then,
        ), topic: $topic);
    }
}
