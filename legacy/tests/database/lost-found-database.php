<?php

/**
 * Database checks for CORE1 Lost & Found (app/Core1/Hotel/LostFoundService.php): report → receive → match →
 * release, valuables and cash, the claim code, disposal by the daily job and by the desk (not approved by the
 * proposer), the Approvals inbox and the guest status lookup. Uses the demo accounts (demo.attendant,
 * demo.housekeeping, demo.admin) and a room with a past stay. Locally use a copy of the database, never the live one:
 *
 *   HR3_LOSTFOUND_DB_TEST=1 php tests/database/lost-found-database.php
 *
 * Everything it creates is deleted again at the end (item, inquiry and notification rows).
 */
if (PHP_SAPI !== 'cli' || getenv('HR3_LOSTFOUND_DB_TEST') !== '1') {
    fwrite(STDERR, "Set HR3_LOSTFOUND_DB_TEST=1 (and point .env or LOCAL_DB_NAME at a test copy of the database).\n");
    exit(1);
}
putenv('HR3_AUDIT_DISABLED=1');
require_once dirname(__DIR__, 2) . '/app/System/hr.php';
require_once APP_ROOT . '/app/Core1/core1.php';
require_once APP_ROOT . '/app/Shared/Approvals/approvals.php';

use Atiera\Core1\Hotel\LostFoundService;
use Atiera\Exceptions\ValidationException;

$checks = 0;
$failed = 0;
$check = static function (bool $pass, string $message) use (&$checks, &$failed): void {
    $checks++;
    if (!$pass) {
        $failed++;
        fwrite(STDERR, "FAIL $message\n");
    }
};
$refuses = static function (callable $fn): bool {
    try {
        $fn();
    } catch (ValidationException $error) {
        return true;
    }
    return false;
};
$as = static function (string $username): array {
    $user = hr_one('SELECT u.user_id, e.employee_id, e.department_id FROM users u LEFT JOIN employees e ON e.user_id = u.user_id WHERE u.username = ?', [$username]);
    if (!$user) {
        fwrite(STDERR, "Missing demo account $username.\n");
        exit(1);
    }
    $_SESSION = ['user_id' => $user['user_id'], 'employee_id' => $user['employee_id'], 'department_id' => $user['department_id'], 'user_name' => $username];
    $access = hr_load_access(hr_db(), $user['user_id']);
    $_SESSION += ['rbac_loaded' => true, 'role_list' => $access['roles'], 'permissions' => $access['permissions']];
    return hr_me() + ['name' => $username];
};

$lf = new LostFoundService();
$items = [];
$inquiries = [];

// Rules without the database.
$check(LostFoundService::holdUntil('standard', '2026-01-01 10:00:00') === '2026-06-30', 'standard items are kept 180 days');
$check(LostFoundService::holdUntil('perishable', '2026-01-01 10:00:00') === '2026-01-02', 'perishables are kept 1 day');
$check(LostFoundService::disposalMethods(['behavior' => 'cash', 'found_by_employee_id' => 'x']) === ['Turn over to FIN'], 'cash can only go to FIN');
$check(!in_array('Give to finder', LostFoundService::disposalMethods(['behavior' => 'standard', 'found_by_employee_id' => null]), true), 'no finder, no "give to finder"');
$code = LostFoundService::newClaimCode();
$check(preg_match('/^[A-HJ-NP-Z2-9]{6}$/', $code) === 1, 'claim codes have 6 unambiguous characters');
$check(LostFoundService::claimCodeHash('a', strtolower($code)) === LostFoundService::claimCodeHash('a', " $code "), 'claim codes ignore case and spaces');

try {
    // Use an earlier checkout so the 11:00 discovery is in the past even when CI runs in the morning.
    $stay = hr_one("SELECT r.room_id, r.reservation_id, r.departure AS day FROM hotel_reservations r
                     WHERE r.status = 'Checked out' AND r.room_id IS NOT NULL
                       AND r.departure >= DATE_SUB(CURDATE(), INTERVAL 50 DAY) AND r.departure < CURDATE()
                     ORDER BY r.departure DESC LIMIT 1");
    $foundAt = $stay ? $stay['day'] . 'T11:00' : date('Y-m-d\TH:i', strtotime('-1 day'));

    // 1. A room attendant logs a phone left in a room.
    $attendant = $as('demo.attendant');
    $check(hr_can('lostfound.report') && !hr_can('lostfound.manage'), 'a room attendant reports but does not run the desk');
    $phone = $lf->report($attendant, false, ['category' => 'Electronics', 'description' => 'Test: black phone in a clear case', 'found_area' => $stay ? 'Room' : 'Other',
        'room_id' => $stay['room_id'] ?? '', 'outlet_id' => '', 'found_place' => $stay ? '' : 'Lobby', 'found_at' => $foundAt, 'found_by_employee_id' => '', 'notes' => ''], null);
    $items[] = $phone['item_id'];
    $check($phone['status'] === 'Reported' && $phone['behavior'] === 'valuable' && str_starts_with($phone['tag_no'], 'LF-'), 'the report gets a tag number and waits for the desk');
    $check($phone['found_by_employee_id'] === $attendant['employee_id'], 'the reporter is the finder');
    $check($refuses(fn () => $lf->report($attendant, false, ['category' => 'Electronics', 'description' => 'x', 'found_area' => 'Other', 'room_id' => '', 'outlet_id' => '',
        'found_place' => '', 'found_at' => date('Y-m-d\TH:i'), 'found_by_employee_id' => '', 'notes' => ''], null)), 'a report without a place is refused');
    $check($refuses(fn () => $lf->report($attendant, false, ['category' => 'Electronics', 'description' => 'x', 'found_area' => 'Other', 'room_id' => '', 'outlet_id' => '',
        'found_place' => 'Lobby', 'found_at' => date('Y-m-d\TH:i', strtotime('+1 day')), 'found_by_employee_id' => '', 'notes' => ''], null)), 'a report in the future is refused');
    $check(in_array($phone['item_id'], array_column($lf->reportedBy($attendant['user_id']), 'item_id'), true), 'the attendant sees it under My reports');

    // 2. The desk receives it: valuables need a seal and a second person.
    $desk = $as('demo.housekeeping');
    $check($refuses(fn () => $lf->receive($phone, $desk, ['storage_location' => 'Safe', 'seal_no' => '', 'second_custodian' => '', 'cash_amount' => '', 'fin_receipt_no' => ''])), 'a valuable without a seal is refused');
    $lf->receive($phone, $desk, ['storage_location' => 'Safe', 'seal_no' => 'S-100', 'second_custodian' => 'Front desk officer', 'cash_amount' => '', 'fin_receipt_no' => '']);
    $phone = $lf->find($phone['item_id']);
    $check($phone['status'] === 'In storage' && $phone['hold_until'] === LostFoundService::holdUntil('valuable', $phone['found_at']), 'received into the safe, kept 180 days from the day found');
    $check($refuses(fn () => $lf->receive($phone, $desk, ['storage_location' => 'Safe', 'seal_no' => 'S', 'second_custodian' => 'x', 'cash_amount' => '', 'fin_receipt_no' => ''])), 'an item cannot be received twice');

    // 3. The guest of that room is the likely owner; an inquiry without email gives the desk the code to tell by phone.
    if ($stay) {
        $check(in_array($stay['reservation_id'], array_column($lf->roomGuests($phone['room_id'], $phone['found_at']), 'reservation_id'), true), 'the guest who stayed in the room is suggested');
    }
    $inquiry = $lf->createInquiry(['guest_name' => 'Test Guest', 'email' => '', 'phone' => '09170000000', 'res_no' => '', 'category' => 'Electronics',
        'description' => 'Test: my phone', 'lost_place' => 'Room', 'lost_on' => substr($phone['found_at'], 0, 10)], 'Phone', $desk);
    $inquiries[] = $inquiry['inquiry_id'];
    $check(str_starts_with($inquiry['ref_no'], 'LQ-') && $inquiry['status'] === 'Open', 'the inquiry gets a reference number');
    $check(in_array($phone['item_id'], array_column($lf->itemsFor($inquiry), 'item_id'), true), 'the item is suggested for the inquiry');
    $check(in_array($inquiry['inquiry_id'], array_column($lf->inquiriesFor($phone), 'inquiry_id'), true), 'the inquiry is suggested for the item');
    $code = $lf->match($phone, $inquiry, $desk);
    $phone = $lf->find($phone['item_id']);
    $check(is_string($code) && $phone['status'] === 'Matched' && $lf->findInquiry($inquiry['inquiry_id'])['status'] === 'Matched', 'matched; no email, so the desk gets the code');
    $check($refuses(fn () => $lf->release($phone, $desk, ['method' => 'Pickup', 'claim_code' => 'WRONG1', 'claimant_name' => 'Test Guest', 'claimant_id_type' => hr_configurable_type_values('visitor_id_type')[0] ?? '',
        'ship_address' => '', 'courier' => '', 'tracking_no' => ''], null)), 'a wrong claim code is refused');
    $check($refuses(fn () => $lf->release($phone, $desk, ['method' => 'Pickup', 'claim_code' => $code, 'claimant_name' => 'Someone Else', 'claimant_id_type' => hr_configurable_type_values('visitor_id_type')[0] ?? '',
        'ship_address' => '', 'courier' => '', 'tracking_no' => ''], null)), 'someone else needs an authorization letter');
    $lf->release($phone, $desk, ['method' => 'Pickup', 'claim_code' => strtolower($code), 'claimant_name' => 'test  guest', 'claimant_id_type' => hr_configurable_type_values('visitor_id_type')[0] ?? '',
        'ship_address' => '', 'courier' => '', 'tracking_no' => ''], null);
    $phone = $lf->find($phone['item_id']);
    $check($phone['status'] === 'Claimed' && $phone['claim_code_hash'] === null && $lf->findInquiry($inquiry['inquiry_id'])['status'] === 'Resolved', 'the owner claims it; the code is cleared and the inquiry resolved');
    $steps = array_column($lf->events($phone['item_id']), 'action');
    $check($steps === ['Reported', 'Received', 'Matched', 'Claimed'], 'the chain of custody has every step: ' . implode(', ', $steps));
    $check((bool) hr_val("SELECT 1 FROM notifications WHERE source_table = 'lost_items' AND source_id = ? AND recipient_id = ?", [$phone['item_id'], $attendant['user_id']]), 'the finder is told the item was returned');

    // 4. Cash goes to FIN with a receipt and is never shipped.
    $cash = $lf->report($desk, true, ['category' => hr_configurable_type_system_name('lost_item_category', 'cash'), 'description' => 'Test: banknotes', 'found_area' => 'Other', 'room_id' => '',
        'outlet_id' => '', 'found_place' => 'Lobby sofa', 'found_at' => date('Y-m-d\TH:i', strtotime('-2 hours')), 'found_by_employee_id' => $attendant['employee_id'], 'notes' => ''], null);
    $items[] = $cash['item_id'];
    $check($cash['behavior'] === 'cash' && $cash['found_by_employee_id'] === $attendant['employee_id'], 'the desk can log an item for the employee who found it');
    $check($refuses(fn () => $lf->receive($cash, $desk, ['storage_location' => '', 'seal_no' => '', 'second_custodian' => '', 'cash_amount' => '500', 'fin_receipt_no' => ''])), 'cash without a FIN receipt is refused');
    $lf->receive($cash, $desk, ['storage_location' => '', 'seal_no' => '', 'second_custodian' => '', 'cash_amount' => '500', 'fin_receipt_no' => 'OR-1']);
    $cash = $lf->find($cash['item_id']);
    $check($cash['storage_location'] === 'FIN cashier' && (float) $cash['cash_amount'] === 500.0, 'cash is kept by the FIN cashier');

    // 5. Disposal: the desk proposes, it shows in My approvals, the proposer cannot approve, another approver can.
    $check($refuses(fn () => $lf->proposeDisposal($cash, $desk, '')), 'an early disposal needs a reason');
    $lf->proposeDisposal($cash, $desk, 'Test: early disposal');
    $cash = $lf->find($cash['item_id']);
    $check($refuses(fn () => $lf->decideDisposal($cash, $desk, false, 'Turn over to FIN', 'Witness', '')), 'the proposer cannot approve the disposal');
    $admin = $as('demo.admin');
    $inbox = approvals_for_me(500);
    $check(in_array($cash['item_id'], array_column($inbox['lost_found_disposals']['items'] ?? [], 'id'), true), 'the disposal is in the approver\'s inbox');
    $check($refuses(fn () => $lf->decideDisposal($cash, $admin, false, 'Donate', 'Witness', '')), 'cash cannot be donated');
    $check($refuses(fn () => $lf->decideDisposal($cash, $admin, false, 'Turn over to FIN', '', '')), 'a disposal needs a witness');
    $lf->decideDisposal($cash, $admin, true, '', '', 'Owner may still come');
    $cash = $lf->find($cash['item_id']);
    $check($cash['status'] === 'In storage' && $cash['hold_until'] === date('Y-m-d', strtotime('+30 days')), 'kept 30 more days');

    // 6. The daily job proposes items past their hold date; then it is disposed of.
    hr_exec('UPDATE lost_items SET hold_until = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE item_id = ?', [$cash['item_id']]);
    $check(in_array($cash['item_id'], array_column($lf->expired(), 'item_id'), true), 'an item past its hold date is found by the daily job');
    $lf->proposeDisposal($lf->find($cash['item_id']), null, '');
    $cash = $lf->find($cash['item_id']);
    $check($cash['status'] === 'For disposal' && $cash['disposal_proposed_by'] === null, 'the job proposes it (no proposer)');
    $lf->decideDisposal($cash, $admin, false, 'Turn over to FIN', 'Test witness', '');
    $check($lf->find($cash['item_id'])['status'] === 'Disposed', 'disposed of with a witness');
    $check(!in_array($phone['item_id'], array_column($lf->expired(), 'item_id'), true), 'claimed items are never proposed');

    // 7. Guest status: only with the matching email.
    $web = $lf->createInquiry(['guest_name' => 'Web Guest', 'email' => 'Web.Guest@example.com', 'phone' => '', 'res_no' => '', 'category' => '',
        'description' => 'Test: blue umbrella', 'lost_place' => '', 'lost_on' => ''], 'Guest website', null);
    $inquiries[] = $web['inquiry_id'];
    $check(($lf->guestStatus(strtolower($web['ref_no']), 'web.guest@EXAMPLE.com')['status'] ?? null) === 'Open', 'the guest sees the status with reference and email');
    $check($lf->guestStatus($web['ref_no'], 'other@example.com') === null, 'a wrong email shows nothing');
    $check(
        $refuses(fn () => $lf->createInquiry(['guest_name' => 'X', 'email' => '', 'phone' => '0917', 'res_no' => '', 'category' => '', 'description' => 'x', 'lost_place' => '', 'lost_on' => ''], 'Guest website', null)),
        'the website needs an email address'
    );
    $as('demo.housekeeping');
    $lf->closeInquiry($lf->findInquiry($web['inquiry_id']), hr_me(), 'Test');
    $check($lf->findInquiry($web['inquiry_id'])['status'] === 'Not found', 'the desk closes an inquiry as not found');
} finally {
    foreach ($items as $id) {
        hr_exec("DELETE FROM notifications WHERE source_table = 'lost_items' AND source_id = ?", [$id]);
        hr_exec('DELETE FROM lost_items WHERE item_id = ?', [$id]); // cascades the events
    }
    foreach ($inquiries as $id) {
        hr_exec("DELETE FROM notifications WHERE source_table = 'lost_inquiries' AND source_id = ?", [$id]);
        hr_exec('DELETE FROM lost_inquiries WHERE inquiry_id = ?', [$id]);
    }
}

echo "$checks checks, $failed failed\n";
exit($failed ? 1 : 0);
