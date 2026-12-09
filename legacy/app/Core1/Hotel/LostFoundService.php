<?php

namespace Atiera\Core1\Hotel;

use Atiera\Exceptions\ValidationException;

/**
 * CORE1 Lost & Found (docs/lost-and-found.md).
 *
 * Item:     Reported (any employee logged it) → In storage (the desk received it: location, seal for valuables,
 *           FIN receipt for cash) → Matched (to a guest inquiry; the guest gets a claim code) → Claimed (pickup:
 *           claim code, type of ID shown, authorization letter when someone else claims) or Shipped (courier COD).
 *           Unclaimed after its hold date: For disposal (the daily job or the desk proposes it) → Disposed (an approver
 *           other than the proposer picks the method, with a witness) or back to In storage for 30 more days.
 * Inquiry:  Open → Matched → Resolved, or Not found when the desk closes it.
 * Every step is written to lost_item_events (chain of custody) and the audit trail.
 */
final class LostFoundService
{
    public const AREAS = ['Room', 'Restaurant', 'Other'];
    public const INQUIRY_SOURCES = ['Front desk', 'Phone', 'Email'];
    public const OPEN_STATUSES = ['Reported', 'In storage', 'Matched', 'For disposal'];
    public const COURIERS = ['LBC', 'J&T Express', 'JRS Express', '2GO Express', 'Lalamove', 'Grab Express', 'Other'];
    private const KEEP_MORE_DAYS = 30;
    private const CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /* ------------------------------------------------------------------
     * Rules without the database
     * ------------------------------------------------------------------ */

    /** Last day an item is kept: found date + 180 days (perishables: + 1 day). Settings: lostfound_hold_days, lostfound_perishable_days. */
    public static function holdUntil(string $behavior, string $foundAt, int $holdDays = 180, int $perishableDays = 1): string
    {
        $days = $behavior === 'perishable' ? max(0, $perishableDays) : max(1, $holdDays);
        return date('Y-m-d', strtotime(substr($foundAt, 0, 10) . " +$days days"));
    }

    /** Disposal methods allowed for an item: cash goes to FIN; "Give to finder" only when an employee found it. */
    public static function disposalMethods(array $item): array
    {
        if ($item['behavior'] === 'cash') {
            return ['Turn over to FIN'];
        }
        return array_merge(['Donate', 'Destroy'], $item['found_by_employee_id'] ? ['Give to finder'] : []);
    }

    /** A claim code the guest reads out at the desk: 6 characters, no look-alikes (0/O, 1/I). */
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
        return hash('sha256', $itemId . '|' . strtoupper(preg_replace('/\s+/', '', $code)));
    }

    /** Where the item was found, in words. */
    public static function placeLabel(array $item): string
    {
        $parts = [];
        if (!empty($item['room_no'])) {
            $parts[] = 'Room ' . $item['room_no'];
        }
        if (!empty($item['outlet_name'])) {
            $parts[] = $item['outlet_name'];
        }
        if (!empty($item['found_place'])) {
            $parts[] = $item['found_place'];
        }
        return $parts ? implode(' · ', $parts) : $item['found_area'];
    }

    /* ------------------------------------------------------------------
     * Reading
     * ------------------------------------------------------------------ */

    private const ITEM_SELECT = "SELECT i.*, rm.room_no, o.name AS outlet_name,
                CONCAT(fe.first_name, ' ', fe.last_name) AS finder_name, fe.user_id AS finder_user_id,
                q.ref_no AS inquiry_ref, q.guest_name AS owner_name, q.email AS owner_email, q.phone AS owner_phone
           FROM lost_items i
           LEFT JOIN hotel_rooms rm ON rm.room_id = i.room_id
           LEFT JOIN rest_outlets o ON o.outlet_id = i.outlet_id
           LEFT JOIN employees fe ON fe.employee_id = i.found_by_employee_id
           LEFT JOIN lost_inquiries q ON q.inquiry_id = i.inquiry_id";

    public function find(string $id): ?array
    {
        return $id === '' ? null : hr_one(self::ITEM_SELECT . ' WHERE i.item_id = ?', [$id]);
    }

    public function findInquiry(string $id): ?array
    {
        return $id === '' ? null : hr_one('SELECT q.*, i.tag_no FROM lost_inquiries q LEFT JOIN lost_items i ON i.item_id = q.item_id WHERE q.inquiry_id = ?', [$id]);
    }

    /** Items still with the hotel, oldest hold date first. */
    public function openItems(): array
    {
        return hr_all(self::ITEM_SELECT . " WHERE i.status IN ('Reported', 'In storage', 'Matched', 'For disposal')
                                             ORDER BY FIELD(i.status, 'Reported', 'For disposal', 'Matched', 'In storage'), i.hold_until IS NULL, i.hold_until, i.found_at");
    }

    /** Items that left: claimed, shipped or disposed (last 2 years). */
    public function history(): array
    {
        return hr_all(self::ITEM_SELECT . " WHERE i.status IN ('Claimed', 'Shipped', 'Disposed') AND i.updated_at >= DATE_SUB(NOW(), INTERVAL 2 YEAR)
                                             ORDER BY COALESCE(i.released_at, i.disposed_at, i.updated_at) DESC LIMIT 2000");
    }

    /** What the person reported (they follow their own items). */
    public function reportedBy(string $userId): array
    {
        return hr_all(self::ITEM_SELECT . ' WHERE i.reported_by = ? ORDER BY i.found_at DESC LIMIT 300', [$userId]);
    }

    public function inquiries(bool $openOnly): array
    {
        return hr_all(
            'SELECT q.*, i.tag_no, i.status AS item_status FROM lost_inquiries q LEFT JOIN lost_items i ON i.item_id = q.item_id'
            . ($openOnly ? " WHERE q.status IN ('Open', 'Matched')" : " WHERE q.created_at >= DATE_SUB(NOW(), INTERVAL 2 YEAR)")
            . ' ORDER BY q.status = \'Open\' DESC, q.created_at DESC LIMIT 2000'
        );
    }

    public function events(string $itemId): array
    {
        return hr_all("SELECT ev.*, CONCAT(e.first_name, ' ', e.last_name) AS who
                         FROM lost_item_events ev LEFT JOIN employees e ON e.user_id = ev.user_id
                        WHERE ev.item_id = ? ORDER BY ev.created_at, ev.event_id", [$itemId]);
    }

    /** Counts for the tabs and the dashboard. */
    public function counts(): array
    {
        $row = hr_one("SELECT COALESCE(SUM(status = 'Reported'), 0) AS to_receive, COALESCE(SUM(status IN ('In storage', 'Matched')), 0) AS stored,
                              COALESCE(SUM(status = 'Matched'), 0) AS matched, COALESCE(SUM(status = 'For disposal'), 0) AS disposal,
                              COALESCE(SUM(status = 'In storage' AND hold_until <= DATE_ADD(CURDATE(), INTERVAL 14 DAY)), 0) AS expiring
                         FROM lost_items WHERE status IN ('Reported', 'In storage', 'Matched', 'For disposal')");
        $row['inquiries'] = (int) hr_val("SELECT COUNT(*) FROM lost_inquiries WHERE status = 'Open'");
        return array_map('intval', $row);
    }

    /** Guests who stayed in the room around the day the item was found (the likely owners). */
    public function roomGuests(?string $roomId, string $foundAt): array
    {
        if (!$roomId) {
            return [];
        }
        $day = substr($foundAt, 0, 10);
        return hr_all(
            "SELECT r.reservation_id, r.res_no, r.arrival, r.departure, r.status, g.guest_id, CONCAT(g.first_name, ' ', g.last_name) AS guest_name, g.email, g.phone
               FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id
              WHERE r.room_id = ? AND r.status IN ('Checked in', 'Checked out') AND r.arrival <= ? AND r.departure >= DATE_SUB(?, INTERVAL 1 DAY)
              ORDER BY r.departure DESC LIMIT 3",
            [$roomId, $day, $day]
        );
    }

    /** Open inquiries that may be about this item: same category, lost near the day it was found, or the room's guest. */
    public function inquiriesFor(array $item): array
    {
        $day = substr($item['found_at'], 0, 10);
        $reservations = array_column($this->roomGuests($item['room_id'], $item['found_at']), 'reservation_id');
        $rows = hr_all(
            "SELECT q.* FROM lost_inquiries q WHERE q.status = 'Open'
                AND (q.category = ? OR q.category IS NULL OR q.lost_on IS NULL OR q.lost_on BETWEEN DATE_SUB(?, INTERVAL 14 DAY) AND DATE_ADD(?, INTERVAL 1 DAY))
              ORDER BY q.created_at DESC LIMIT 50",
            [$item['category'], $day, $day]
        );
        foreach ($rows as &$q) {
            $q['score'] = ($q['category'] === $item['category'] ? 2 : 0)
                + ($q['lost_on'] && abs(strtotime($q['lost_on']) - strtotime($day)) <= 2 * 86400 ? 1 : 0)
                + ($q['reservation_id'] && in_array($q['reservation_id'], $reservations, true) ? 3 : 0);
        }
        unset($q);
        usort($rows, static fn ($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($rows, 0, 10);
    }

    /** Items in storage that may be the guest's: same category or the guest's room, found from the day it was lost. */
    public function itemsFor(array $inquiry): array
    {
        $since = $inquiry['lost_on'] ? date('Y-m-d', strtotime($inquiry['lost_on'] . ' -1 day')) : date('Y-m-d', strtotime($inquiry['created_at'] . ' -60 days'));
        $room = $inquiry['reservation_id'] ? hr_val('SELECT room_id FROM hotel_reservations WHERE reservation_id = ?', [$inquiry['reservation_id']]) : null;
        $rows = hr_all(
            self::ITEM_SELECT . " WHERE i.status IN ('Reported', 'In storage') AND i.found_at >= ? AND (i.category = ? OR ? IS NULL OR i.room_id = ?)
                                 ORDER BY i.found_at LIMIT 50",
            [$since, (string) $inquiry['category'], $inquiry['category'], $room]
        );
        foreach ($rows as &$i) {
            $i['score'] = ($i['category'] === $inquiry['category'] ? 2 : 0) + ($room && $i['room_id'] === $room ? 3 : 0);
        }
        unset($i);
        usort($rows, static fn ($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($rows, 0, 15);
    }

    /** Items whose hold date has passed (for the daily job). */
    public function expired(): array
    {
        return hr_all("SELECT item_id, tag_no, category, description FROM lost_items WHERE status = 'In storage' AND hold_until < CURDATE() ORDER BY hold_until");
    }

    /** Public status for the guest website: only when the reference and the email both match. */
    public function guestStatus(string $refNo, string $email): ?array
    {
        $refNo = strtoupper(trim($refNo));
        $email = mb_strtolower(trim($email));
        if ($refNo === '' || $email === '') {
            return null;
        }
        return hr_one('SELECT ref_no, guest_name, description, lost_on, status, created_at, closed_at FROM lost_inquiries WHERE ref_no = ? AND LOWER(email) = ?', [$refNo, $email]);
    }

    /* ------------------------------------------------------------------
     * Found items
     * ------------------------------------------------------------------ */

    /**
     * Logs a found item. $in: category, description, found_area, room_id, outlet_id, found_place, found_at (Y-m-d\TH:i),
     * found_by_employee_id (desk only; default: me), notes. $photo: the $_FILES entry or null. Returns the item.
     */
    public function report(array $me, bool $canManage, array $in, ?array $photo): array
    {
        $category = $in['category'];
        $behavior = hr_configurable_type_behavior('lost_item_category', $category) ?? 'standard';
        $area = in_array($in['found_area'], self::AREAS, true) ? $in['found_area'] : 'Other';
        $foundAt = ($d = \DateTime::createFromFormat('Y-m-d\TH:i', $in['found_at'])) ? $d->format('Y-m-d H:i:00') : null;
        $description = mb_substr($in['description'], 0, 500);
        $room = $area === 'Room' && $in['room_id'] !== '' ? hr_one('SELECT room_id, room_no FROM hotel_rooms WHERE room_id = ?', [$in['room_id']]) : null;
        $outlet = $area === 'Restaurant' && $in['outlet_id'] !== '' ? hr_one('SELECT outlet_id, name FROM rest_outlets WHERE outlet_id = ?', [$in['outlet_id']]) : null;
        $finder = $canManage && $in['found_by_employee_id'] !== '' ? $in['found_by_employee_id'] : ($me['employee_id'] ?? null);

        if (!hr_configurable_type_is_active('lost_item_category', $category)) {
            throw new ValidationException('Choose what kind of item it is.');
        } elseif ($description === '') {
            throw new ValidationException('Describe the item: colour, brand, what is inside.');
        } elseif (!$foundAt || strtotime($foundAt) > time() + 300) {
            throw new ValidationException('Enter when the item was found (not in the future).');
        } elseif (strtotime($foundAt) < strtotime('-60 days')) {
            throw new ValidationException('Items found more than 60 days ago: ask the Lost & Found desk to log them.');
        } elseif ($area === 'Room' && !$room) {
            throw new ValidationException('Choose the room where the item was found.');
        } elseif ($area === 'Restaurant' && !$outlet) {
            throw new ValidationException('Choose the restaurant or bar where the item was found.');
        } elseif ($area === 'Other' && trim($in['found_place']) === '') {
            throw new ValidationException('Say where the item was found (lobby, pool, parking…).');
        } elseif ($finder && $finder !== ($me['employee_id'] ?? null) && !hr_val('SELECT 1 FROM employees WHERE employee_id = ?', [$finder])) {
            throw new ValidationException('Choose the employee who found the item.');
        }

        $photoPath = null;
        if ($photo && ($photo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $photoPath = hr_store_upload($photo, 'lostfound', ['jpg', 'jpeg', 'png'], 8 * 1048576);
        }
        $id = hr_uuid();
        $tag = erp_tx(function () use ($id, $category, $behavior, $description, $area, $room, $outlet, $in, $foundAt, $finder, $me, $photoPath) {
            $tag = erp_next_no('LF');
            hr_exec(
                'INSERT INTO lost_items (item_id, tag_no, category, behavior, description, found_area, room_id, outlet_id, found_place, found_at, found_by_employee_id, reported_by, photo_path, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $tag, $category, $behavior, $description, $area, $room['room_id'] ?? null, $outlet['outlet_id'] ?? null,
                 mb_substr($in['found_place'], 0, 160) ?: null, $foundAt, $finder, $me['user_id'], $photoPath, mb_substr($in['notes'] ?? '', 0, 500) ?: null]
            );
            $this->event($id, 'Reported', $category . ': ' . $description, $me['user_id']);
            return $tag;
        });
        $item = $this->find($id);
        hr_notify_permission(
            'lostfound.manage',
            null,
            'lost_items',
            $id,
            'Found item to receive: ' . $tag,
            $category . ' found at ' . self::placeLabel($item) . '. Bring it to the Lost & Found desk.',
            ['alerts' => $behavior === 'valuable' || $behavior === 'cash']
        );
        return $item;
    }

    /**
     * The desk takes the item into storage. $in: storage_location, seal_no and second_custodian (valuables),
     * cash_amount and fin_receipt_no (cash). The hold date starts from the day it was found.
     */
    public function receive(?array $item, array $me, array $in): void
    {
        $this->expect($item, ['Reported']);
        $location = mb_substr($in['storage_location'], 0, 64);
        $seal = mb_substr($in['seal_no'], 0, 40);
        $second = mb_substr($in['second_custodian'], 0, 128);
        $cash = is_numeric($in['cash_amount']) ? round((float) $in['cash_amount'], 2) : null;
        $receipt = mb_substr($in['fin_receipt_no'], 0, 40);
        if ($item['behavior'] === 'cash') {
            if ($cash === null || $cash <= 0) {
                throw new ValidationException('Count the cash and enter the amount.');
            } elseif ($receipt === '') {
                throw new ValidationException('Turn the cash over to the FIN cashier and enter their receipt number.');
            }
            $location = $location !== '' ? $location : 'FIN cashier';
        } elseif ($location === '') {
            throw new ValidationException('Enter where the item is kept (shelf, bin, safe, fridge).');
        }
        if ($item['behavior'] === 'valuable' && ($seal === '' || $second === '')) {
            throw new ValidationException('Valuables go in the safe in a sealed bag: enter the seal number and the second person who checked it.');
        }
        $hold = self::holdUntil($item['behavior'], $item['found_at'], (int) erp_setting('lostfound_hold_days', '180'), (int) erp_setting('lostfound_perishable_days', '1'));
        erp_tx(function () use ($item, $me, $location, $seal, $second, $cash, $receipt, $hold) {
            hr_exec(
                "UPDATE lost_items SET status = 'In storage', storage_location = ?, seal_no = ?, second_custodian = ?, cash_amount = ?, fin_receipt_no = ?,
                        received_by = ?, received_at = NOW(), hold_until = ? WHERE item_id = ? AND status = 'Reported'",
                [$location, $seal ?: null, $second ?: null, $item['behavior'] === 'cash' ? $cash : null, $receipt ?: null, $me['user_id'], $hold, $item['item_id']]
            );
            $this->event($item['item_id'], 'Received', 'Kept at ' . $location . ($seal ? ', seal ' . $seal . ' (with ' . $second . ')' : '')
                . ($receipt ? ', ' . hr_money($cash) . ' to FIN, receipt ' . $receipt : '') . '. Kept until ' . hr_date($hold) . '.', $me['user_id']);
        });
        if ($item['behavior'] === 'cash') {
            hr_notify_permission(
                'ledger.post',
                null,
                'lost_items',
                $item['item_id'],
                'Found cash turned over: ' . $item['tag_no'],
                hr_money($cash) . ' (receipt ' . $receipt . ') is held for its owner until ' . hr_date($hold) . '.',
                ['action' => false, 'alerts' => false]
            );
        }
    }

    /** Moves an item to another place in storage. */
    public function move(?array $item, array $me, string $location): void
    {
        $this->expect($item, ['In storage', 'Matched']);
        $location = mb_substr(trim($location), 0, 64);
        if ($location === '' || $location === $item['storage_location']) {
            throw new ValidationException('Enter the new storage place.');
        }
        hr_exec('UPDATE lost_items SET storage_location = ? WHERE item_id = ?', [$location, $item['item_id']]);
        $this->event($item['item_id'], 'Moved', 'From ' . $item['storage_location'] . ' to ' . $location . '.', $me['user_id']);
    }

    /* ------------------------------------------------------------------
     * Inquiries and matching
     * ------------------------------------------------------------------ */

    /**
     * A guest lost something. $in: guest_name, email, phone, res_no, category, description, lost_place, lost_on (Y-m-d).
     * $source: Guest website (email required, rate limited by the page), Front desk, Phone or Email. Returns the inquiry.
     */
    public function createInquiry(array $in, string $source, ?array $me): array
    {
        $name = mb_substr(trim($in['guest_name']), 0, 128);
        $email = mb_strtolower(mb_substr(trim($in['email']), 0, 128));
        $phone = mb_substr(trim($in['phone']), 0, 40);
        $description = mb_substr(trim($in['description']), 0, 500);
        $category = $in['category'];
        $lostOn = ($d = \DateTime::createFromFormat('Y-m-d', $in['lost_on'])) && $d->format('Y-m-d') === $in['lost_on'] ? $in['lost_on'] : null;
        $reservation = trim($in['res_no']) !== '' ? hr_one('SELECT reservation_id, guest_id FROM hotel_reservations WHERE res_no = ?', [strtoupper(trim($in['res_no']))]) : null;

        if ($name === '' || $description === '') {
            throw new ValidationException('Enter the guest\'s name and describe the item.');
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationException('Enter a valid email address.');
        } elseif ($source === 'Guest website' && $email === '') {
            throw new ValidationException('Enter your email address so we can reach you.');
        } elseif ($email === '' && $phone === '') {
            throw new ValidationException('Enter an email address or a phone number to reach the guest.');
        } elseif ($category !== '' && !hr_configurable_type_is_active('lost_item_category', $category)) {
            throw new ValidationException('Choose what kind of item it is.');
        } elseif ($lostOn && ($lostOn > date('Y-m-d') || $lostOn < date('Y-m-d', strtotime('-1 year')))) {
            throw new ValidationException('Enter the day the item was lost (within the last year).');
        } elseif ($source === 'Guest website' && trim($in['res_no']) !== '' && !$reservation) {
            throw new ValidationException('We could not find that booking number. Check it, or leave it empty.');
        }

        $id = hr_uuid();
        $ref = erp_tx(function () use ($id, $source, $name, $email, $phone, $reservation, $category, $description, $in, $lostOn, $me) {
            $ref = erp_next_no('LQ');
            hr_exec(
                'INSERT INTO lost_inquiries (inquiry_id, ref_no, source, guest_name, email, phone, guest_id, reservation_id, category, description, lost_place, lost_on, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $ref, $source, $name, $email ?: null, $phone ?: null, $reservation['guest_id'] ?? null, $reservation['reservation_id'] ?? null,
                 $category ?: null, $description, mb_substr(trim($in['lost_place']), 0, 160) ?: null, $lostOn, $me['user_id'] ?? null]
            );
            return $ref;
        });
        hr_audit('lostfound.inquiry', ['description' => "Lost item inquiry $ref ($source): $description"]);
        if ($source === 'Guest website') {
            hr_notify_permission('lostfound.manage', null, 'lost_inquiries', $id, 'Guest lost an item: ' . $ref, $name . ': ' . mb_substr($description, 0, 160));
        }
        if ($email !== '') {
            $this->mailGuest($email, "We received your report ($ref)", [
                "Hi $name, we received your report about a lost item: \"$description\".",
                "Your reference number is $ref. Our Lost & Found desk checks the items we find and will contact you if we find it.",
                'You can check the status any time on our website under "Lost something?" with this reference number and your email address.',
            ]);
        }
        return $this->findInquiry($id);
    }

    /** Starts an inquiry for the guest who stayed in the room where the item was found. */
    public function inquiryFromStay(?array $item, array $me, string $reservationId): array
    {
        $this->expect($item, ['Reported', 'In storage']);
        $stay = null;
        foreach ($this->roomGuests($item['room_id'], $item['found_at']) as $guest) {
            if ($guest['reservation_id'] === $reservationId) {
                $stay = $guest;
            }
        }
        if (!$stay) {
            throw new ValidationException('Choose one of the guests who stayed in the room.');
        }
        $open = hr_one("SELECT inquiry_id FROM lost_inquiries WHERE reservation_id = ? AND status = 'Open' AND category <=> ? LIMIT 1", [$reservationId, $item['category']]);
        if ($open) {
            return $this->findInquiry($open['inquiry_id']);
        }
        return $this->createInquiry([
            'guest_name' => $stay['guest_name'], 'email' => (string) $stay['email'], 'phone' => (string) $stay['phone'], 'res_no' => $stay['res_no'],
            'category' => $item['category'], 'description' => $item['description'], 'lost_place' => self::placeLabel($item), 'lost_on' => substr($item['found_at'], 0, 10),
        ], 'Hotel record', $me);
    }

    /**
     * Item and inquiry belong together. The guest gets a claim code by email; returns the code when the guest has no
     * email (the desk tells them by phone), otherwise null.
     */
    public function match(?array $item, ?array $inquiry, array $me): ?string
    {
        $this->expect($item, ['In storage']);
        if (!$inquiry || $inquiry['status'] !== 'Open') {
            throw new ValidationException('That inquiry is no longer open.');
        }
        $code = self::newClaimCode();
        erp_tx(function () use ($item, $inquiry, $me, $code) {
            hr_exec(
                "UPDATE lost_items SET status = 'Matched', inquiry_id = ?, claim_code_hash = ? WHERE item_id = ? AND status = 'In storage'",
                [$inquiry['inquiry_id'], self::claimCodeHash($item['item_id'], $code), $item['item_id']]
            );
            hr_exec("UPDATE lost_inquiries SET status = 'Matched', item_id = ? WHERE inquiry_id = ?", [$item['item_id'], $inquiry['inquiry_id']]);
            $this->event($item['item_id'], 'Matched', 'Owner: ' . $inquiry['guest_name'] . ' (' . $inquiry['ref_no'] . ').', $me['user_id']);
        });
        if ($inquiry['email']) {
            $this->mailGuest($inquiry['email'], 'We found your item (' . $inquiry['ref_no'] . ')', [
                'Hi ' . $inquiry['guest_name'] . ', good news: we think we found your item ("' . $item['description'] . '").',
                'Your claim code is ' . $code . '. Bring it with a valid ID to the front desk, or reply to this email if you want us to send the item by courier (cash on delivery: you pay the courier).',
                'If someone else will pick it up for you, give them the claim code, a signed authorization letter and a copy of your ID.',
            ]);
            return null;
        }
        return $code;
    }

    /** The match was wrong: the item goes back to storage and the inquiry is open again. */
    public function unmatch(?array $item, array $me, string $reason): void
    {
        $this->expect($item, ['Matched']);
        if (trim($reason) === '') {
            throw new ValidationException('Say why the match is wrong.');
        }
        erp_tx(function () use ($item, $me, $reason) {
            hr_exec("UPDATE lost_inquiries SET status = 'Open', item_id = NULL WHERE inquiry_id = ?", [$item['inquiry_id']]);
            hr_exec("UPDATE lost_items SET status = 'In storage', inquiry_id = NULL, claim_code_hash = NULL WHERE item_id = ?", [$item['item_id']]);
            $this->event($item['item_id'], 'Unmatched', mb_substr($reason, 0, 400), $me['user_id']);
        });
    }

    /** Sends a new claim code (lost email, wrong address). Returns the code when the guest has no email. */
    public function resendCode(?array $item, array $me): ?string
    {
        $this->expect($item, ['Matched']);
        $inquiry = $this->findInquiry($item['inquiry_id']);
        $code = self::newClaimCode();
        hr_exec('UPDATE lost_items SET claim_code_hash = ? WHERE item_id = ?', [self::claimCodeHash($item['item_id'], $code), $item['item_id']]);
        $this->event($item['item_id'], 'New claim code', null, $me['user_id']);
        if ($inquiry['email']) {
            $this->mailGuest($inquiry['email'], 'Your new claim code (' . $inquiry['ref_no'] . ')', [
                'Hi ' . $inquiry['guest_name'] . ', your new claim code for "' . $item['description'] . '" is ' . $code . '. The old code no longer works.',
            ]);
            return null;
        }
        return $code;
    }

    /** The desk closes an inquiry without a match: nothing found. The guest is told. */
    public function closeInquiry(?array $inquiry, array $me, string $note): void
    {
        if (!$inquiry || $inquiry['status'] !== 'Open') {
            throw new ValidationException('Only open inquiries can be closed.');
        }
        hr_exec("UPDATE lost_inquiries SET status = 'Not found', close_note = ?, closed_at = NOW() WHERE inquiry_id = ?", [mb_substr($note, 0, 255) ?: null, $inquiry['inquiry_id']]);
        hr_audit('lostfound.inquiry.close', ['description' => 'Lost item inquiry ' . $inquiry['ref_no'] . ' closed: not found.']);
        if ($inquiry['email']) {
            $this->mailGuest($inquiry['email'], 'About your lost item (' . $inquiry['ref_no'] . ')', [
                'Hi ' . $inquiry['guest_name'] . ', we are sorry: we could not find "' . $inquiry['description'] . '" among the items found at ATIERA.',
                'If you remember more details, reply to this email or call the front desk and we will look again.',
            ]);
        }
    }

    /* ------------------------------------------------------------------
     * Release and disposal
     * ------------------------------------------------------------------ */

    /**
     * Gives the item back. $in: method (Pickup|Courier), claim_code, claimant_name, claimant_id_type,
     * ship_address, courier, tracking_no. $letter: authorization letter ($_FILES entry) when someone else claims.
     */
    public function release(?array $item, array $me, array $in, ?array $letter): string
    {
        $this->expect($item, ['Matched']);
        $method = $in['method'] === 'Courier' ? 'Courier' : 'Pickup';
        $inquiry = $this->findInquiry($item['inquiry_id']);
        $letterPath = null;
        if ($method === 'Pickup') {
            $claimant = mb_substr(trim($in['claimant_name']), 0, 128);
            if (!$item['claim_code_hash'] || !hash_equals($item['claim_code_hash'], self::claimCodeHash($item['item_id'], $in['claim_code']))) {
                throw new ValidationException('The claim code does not match. Ask the guest for the code from their email, or send a new code.');
            } elseif ($claimant === '') {
                throw new ValidationException('Enter the name of the person picking up the item.');
            } elseif (!hr_configurable_type_is_active('visitor_id_type', $in['claimant_id_type'])) {
                throw new ValidationException('Choose the type of ID they showed.');
            }
            $isOwner = mb_strtolower(preg_replace('/\s+/', ' ', $claimant)) === mb_strtolower(preg_replace('/\s+/', ' ', $inquiry['guest_name']));
            if (!$isOwner) {
                if (!$letter || ($letter['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    throw new ValidationException($claimant . ' is not the owner (' . $inquiry['guest_name'] . '): upload the signed authorization letter.');
                }
                $letterPath = hr_store_upload($letter, 'lostfound', ['pdf', 'jpg', 'jpeg', 'png'], 8 * 1048576);
            }
            $note = 'Picked up by ' . $claimant . ($isOwner ? '' : ' for ' . $inquiry['guest_name'] . ' (authorization letter)') . ', ' . $in['claimant_id_type'] . ' shown.';
        } else {
            $address = mb_substr(trim($in['ship_address']), 0, 255);
            $courier = in_array($in['courier'], self::COURIERS, true) ? $in['courier'] : '';
            $tracking = mb_substr(trim($in['tracking_no']), 0, 60);
            if ($item['behavior'] === 'cash' || $item['behavior'] === 'perishable') {
                throw new ValidationException('Cash and perishables are not sent by courier: the guest picks them up.');
            } elseif ($address === '' || $courier === '' || $tracking === '') {
                throw new ValidationException('Enter the address, the courier and the tracking number.');
            }
            $claimant = $inquiry['guest_name'];
            $note = 'Sent by ' . $courier . ' (COD), tracking ' . $tracking . ', to ' . $address . '.';
        }
        $status = $method === 'Courier' ? 'Shipped' : 'Claimed';
        erp_tx(function () use ($item, $me, $in, $method, $claimant, $letterPath, $status, $note) {
            hr_exec(
                "UPDATE lost_items SET status = ?, release_method = ?, claimant_name = ?, claimant_id_type = ?, authorization_path = ?, ship_address = ?, courier = ?, tracking_no = ?,
                        released_by = ?, released_at = NOW(), claim_code_hash = NULL WHERE item_id = ? AND status = 'Matched'",
                [$status, $method, $claimant, $method === 'Pickup' ? $in['claimant_id_type'] : null, $letterPath,
                 $method === 'Courier' ? mb_substr(trim($in['ship_address']), 0, 255) : null, $method === 'Courier' ? $in['courier'] : null,
                 $method === 'Courier' ? mb_substr(trim($in['tracking_no']), 0, 60) : null, $me['user_id'], $item['item_id']]
            );
            hr_exec("UPDATE lost_inquiries SET status = 'Resolved', closed_at = NOW() WHERE inquiry_id = ?", [$item['inquiry_id']]);
            $this->event($item['item_id'], $status, $note, $me['user_id']);
        });
        if ($method === 'Courier' && $inquiry['email']) {
            $this->mailGuest($inquiry['email'], 'Your item is on its way (' . $inquiry['ref_no'] . ')', [
                'Hi ' . $inquiry['guest_name'] . ', we sent "' . $item['description'] . '" by ' . $in['courier'] . ', tracking number ' . trim($in['tracking_no']) . '.',
                'The courier fee is cash on delivery: please pay the courier when it arrives.',
            ]);
        }
        $this->tellFinder($item, $me, 'The item you found was returned', $item['tag_no'] . ' (' . $item['category'] . ') is back with its owner. Thank you for your honesty!');
        return $note;
    }

    /** Proposes an unclaimed item for disposal. $me null: the daily job (the hold date has passed). */
    public function proposeDisposal(?array $item, ?array $me, string $reason): void
    {
        $this->expect($item, ['In storage']);
        $byJob = $me === null;
        if (!$byJob && trim($reason) === '') {
            throw new ValidationException('Say why the item should be disposed of before its hold date.');
        }
        $reason = $byJob ? 'Not claimed by ' . hr_date($item['hold_until']) . '.' : mb_substr(trim($reason), 0, 255);
        hr_exec(
            "UPDATE lost_items SET status = 'For disposal', disposal_reason = ?, disposal_proposed_by = ?, disposal_proposed_at = NOW() WHERE item_id = ? AND status = 'In storage'",
            [$reason, $me['user_id'] ?? null, $item['item_id']]
        );
        $this->event($item['item_id'], 'For disposal', $reason, $me['user_id'] ?? null);
        hr_notify_permission(
            'lostfound.dispose',
            null,
            'lost_items',
            $item['item_id'],
            'Disposal to approve: ' . $item['tag_no'],
            $item['category'] . ': ' . mb_substr($item['description'], 0, 120) . '. ' . $reason,
            ['once' => $byJob]
        );
    }

    /**
     * The approver decides: $keep → back to storage for 30 more days; otherwise disposed by $method with a witness.
     * The person who proposed it cannot approve it.
     */
    public function decideDisposal(?array $item, array $me, bool $keep, string $method, string $witness, string $note): string
    {
        $this->expect($item, ['For disposal']);
        if ($item['disposal_proposed_by'] && $item['disposal_proposed_by'] === $me['user_id']) {
            throw new ValidationException('You proposed this disposal: another approver decides it.');
        }
        if ($keep) {
            $hold = date('Y-m-d', strtotime('+' . self::KEEP_MORE_DAYS . ' days'));
            hr_exec(
                "UPDATE lost_items SET status = 'In storage', hold_until = ?, disposal_reason = NULL, disposal_proposed_by = NULL, disposal_proposed_at = NULL WHERE item_id = ?",
                [$hold, $item['item_id']]
            );
            $this->event($item['item_id'], 'Kept longer', 'Kept until ' . hr_date($hold) . ($note !== '' ? ': ' . mb_substr($note, 0, 300) : '.'), $me['user_id']);
            return 'kept until ' . hr_date($hold);
        }
        $witness = mb_substr(trim($witness), 0, 128);
        if (!in_array($method, self::disposalMethods($item), true)) {
            throw new ValidationException('Choose how the item is disposed of.');
        } elseif ($witness === '' || mb_strtolower($witness) === mb_strtolower((string) ($me['name'] ?? ''))) {
            throw new ValidationException('Enter the witness: another person who sees the item disposed of.');
        }
        erp_tx(function () use ($item, $me, $method, $witness, $note) {
            hr_exec(
                "UPDATE lost_items SET status = 'Disposed', disposal_method = ?, disposal_witness = ?, disposed_by = ?, disposed_at = NOW() WHERE item_id = ? AND status = 'For disposal'",
                [$method, $witness, $me['user_id'], $item['item_id']]
            );
            $this->event($item['item_id'], 'Disposed', $method . ', witness ' . $witness . ($note !== '' ? '. ' . mb_substr($note, 0, 300) : '.'), $me['user_id']);
        });
        if ($method === 'Give to finder') {
            $this->tellFinder($item, $me, 'The item you found is yours', $item['tag_no'] . ' (' . $item['category'] . ') was not claimed. Pick it up at the Lost & Found desk.');
        }
        return strtolower($method);
    }

    /* ------------------------------------------------------------------
     * Helpers
     * ------------------------------------------------------------------ */

    private function expect(?array $item, array $statuses): void
    {
        if (!$item) {
            throw new ValidationException('Item not found.');
        }
        if (!in_array($item['status'], $statuses, true)) {
            throw new ValidationException('This item is ' . strtolower($item['status']) . ': that step is not possible any more. Reload the page.');
        }
    }

    private function event(string $itemId, string $action, ?string $note, ?string $userId): void
    {
        hr_exec('INSERT INTO lost_item_events (event_id, item_id, action, note, user_id) VALUES (?, ?, ?, ?, ?)', [hr_uuid(), $itemId, $action, $note, $userId]);
        $tag = hr_val('SELECT tag_no FROM lost_items WHERE item_id = ?', [$itemId]);
        hr_audit('lostfound.' . strtolower(str_replace(' ', '_', $action)), ['description' => "Lost & Found $tag: $action" . ($note ? " · $note" : '')]);
    }

    private function tellFinder(array $item, array $me, string $title, string $message): void
    {
        $reporter = $item['finder_user_id'] ?: $item['reported_by'];
        if ($reporter && $reporter !== $me['user_id']) {
            hr_notify('employee', $reporter, null, 'lost_items', $item['item_id'], $title, $message, true, false);
        }
    }

    /** Email to the guest. On localhost nothing is sent; the desk sees the message instead. */
    private function mailGuest(string $to, string $subject, array $paragraphs): void
    {
        $html = implode('', array_map(static fn ($p) => '<p>' . hr_e($p) . '</p>', $paragraphs))
            . '<p style="color:#68758b;font-size:13px">ATIÉRA Hotel &amp; Restaurant · Lost &amp; Found</p>';
        if (!hr_is_local() && hr_send_mail($to, $subject, $html)) {
            return;
        }
        error_log("Lost & Found email not sent to $to ($subject).");
        if (hr_is_local() && !empty($_SESSION['user_id'])) {
            hr_flash('dev', "Email to $to not sent (local). It says: " . implode(' ', $paragraphs));
        }
    }
}
