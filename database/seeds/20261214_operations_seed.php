<?php

/**
 * =====================================================================
 * OPTIONAL sample data for the GM dashboard, service charge, loans, employer shares, remittance reports and
 * My approvals: two months of hotel stays, restaurant bills, banquets, attendance, loans and released payrolls.
 *
 * It is PHP, not SQL, because those amounts are worked out by the system itself: every stay, bill, payroll and
 * loan goes through the same functions the pages use (folio posting, POS closing, payroll compute, FIN release),
 * so the service charge pool, the payslips, the VAT split and every journal entry are exactly what the system
 * would produce. Dates are then set back to the day each thing happened.
 *
 *   php database/seeds/20261214_operations_seed.php            add (after the other seed files and every migration)
 *   php database/seeds/20261214_operations_seed.php --remove   remove everything it added
 *
 * Period: from the 1st of last month to yesterday. The current half-month payroll is left Computed, so it
 * waits in My approvals. Adds demo.gm (General Manager, password Demo@12345).
 * The seeded rows carry no special wording on screen. Each row it adds is listed in the hidden seed_marks table, and
 * removal deletes only those rows (plus the Garden Café outlet and demo.gm, found by their IDs).
 * =====================================================================
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
putenv('HR3_AUDIT_DISABLED=1'); // seeded rows are not audit events
// Uses the legacy helpers until it becomes an artisan command (Laravel13.md, Phase 9).
require_once dirname(__DIR__, 2) . '/legacy/app/Hr4/hr4.php';
require_once dirname(__DIR__, 2) . '/legacy/app/Core2/core2.php';
@set_time_limit(0);
mt_srand(20261214);

const OPS_SEED_MARKER = 'demo_ops_seeded';
const OPS_SEED_OUTLET = 'ops-outlet';
const OPS_SEED_OLD_OUTLET = 'demo-ops-outlet'; // outlet ID used by the older version of this script, still removed by --remove
// Sample employer numbers, filled in only where empty and cleared again on --remove.
const OPS_SEED_EMPLOYER = ['employer_address' => '123 Sample Avenue, Quezon City (sample)', 'employer_tin' => '000-123-456-00000', 'employer_rdo' => '039',
    'employer_sss_no' => '03-0000000-1', 'employer_philhealth_no' => '01-000000000-1', 'employer_pagibig_no' => '2000-0000-0001'];
const OPS_SEED_PASSWORD = '$2y$10$UARLBg9r5.lUfXSY0zUJku8BIMlEOalV6/.bH7M8eXfZJ6JECU21i'; // Demo@12345, as in the other seed files

function seed_as(string $username): void
{
    $user = hr_one("SELECT u.user_id, u.username, e.employee_id, e.department_id, CONCAT(e.first_name, ' ', e.last_name) AS name
                      FROM users u LEFT JOIN employees e ON e.user_id = u.user_id WHERE u.username = ?", [$username]);
    if (!$user) {
        throw new RuntimeException("Demo account $username is missing: import the other demo seeds first.");
    }
    $_SESSION = ['user_id' => $user['user_id'], 'username' => $username, 'employee_id' => $user['employee_id'], 'user_name' => $user['name'], 'department_id' => $user['department_id']];
    $access = hr_load_access(hr_db(), $user['user_id']);
    $_SESSION += ['rbac_loaded' => true, 'role_list' => $access['roles'], 'permissions' => $access['permissions']];
}

/** Set the date of the journal entry that $source/$sourceId posted (the functions post with today's date). */
function seed_backdate(string $source, string $sourceId, string $date): void
{
    hr_exec('UPDATE fin_journal SET entry_date = ?, posted_at = ? WHERE source = ? AND source_id = ?', [$date, "$date 18:00:00", $source, $sourceId]);
}

/** Hidden list of the rows this script added, so --remove finds them without any visible marker. */
function seed_marks_table(): void
{
    hr_exec("CREATE TABLE IF NOT EXISTS seed_marks (
                 table_name VARCHAR(64) NOT NULL,
                 row_id VARCHAR(64) NOT NULL,
                 PRIMARY KEY (table_name, row_id)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Rows added by database/seeds/20261214_operations_seed.php'");
}

function seed_mark(string $table, string $id): void
{
    hr_exec('INSERT IGNORE INTO seed_marks (table_name, row_id) VALUES (?, ?)', [$table, $id]);
}

/** IDs this script added to $table. */
function seed_marked(string $table): array
{
    return array_column(hr_all('SELECT row_id FROM seed_marks WHERE table_name = ?', [$table]), 'row_id');
}

function seed_say(string $line): void
{
    echo $line . "\n";
}

/* ======================================================================
 * Remove
 * ==================================================================== */
function seed_remove(): void
{
    seed_marks_table();
    hr_tx(static function () {
        $deleteJournal = static function (string $source, array $ids): int {
            if (!$ids) {
                return 0;
            }
            $marks = implode(', ', array_fill(0, count($ids), '?'));
            return hr_exec("DELETE FROM fin_journal WHERE source = ? AND source_id IN ($marks)", [$source, ...$ids]); // lines cascade
        };
        $ids = static fn (string $sql, array $params = []): array => array_column(hr_all($sql, $params), 'id');

        // Payroll (payslips, loan deductions and service charge pools cascade with the period).
        // Rows added by the older version of this script (before seed_marks) are found by its old markers too.
        $periods = array_values(array_unique(array_merge(seed_marked('payroll_periods'), $ids("SELECT period_id AS id FROM payroll_periods WHERE name LIKE '% (demo)'"))));
        $vouchers = $periods ? $ids('SELECT voucher_id AS id FROM fin_vouchers WHERE source_type = ? AND source_id IN (' . implode(', ', array_fill(0, count($periods), '?')) . ')', ['payroll_periods', ...$periods]) : [];
        $deleteJournal('Payroll', $periods);
        // Loans
        $loans = array_values(array_unique(array_merge(seed_marked('employee_loans'), $ids("SELECT loan_id AS id FROM employee_loans WHERE loan_no LIKE 'LN-DEMO-%'"))));
        $vouchers = array_merge($vouchers, $loans ? $ids('SELECT voucher_id AS id FROM fin_vouchers WHERE source_type = ? AND source_id IN (' . implode(', ', array_fill(0, count($loans), '?')) . ')', ['employee_loans', ...$loans]) : []);
        $deleteJournal('Employee loan', $loans);
        if ($vouchers) {
            $marks = implode(', ', array_fill(0, count($vouchers), '?'));
            hr_exec("DELETE FROM fin_budget_usage WHERE source = 'fin_vouchers' AND source_id IN ($marks)", $vouchers);
            hr_exec("DELETE FROM fin_vouchers WHERE voucher_id IN ($marks)", $vouchers);
        }
        $slips = $periods ? $ids('SELECT payslip_id AS id FROM payslips WHERE period_id IN (' . implode(', ', array_fill(0, count($periods), '?')) . ')', $periods) : [];
        foreach (array_chunk($slips, 500) as $chunk) {
            hr_exec("DELETE FROM notifications WHERE source_table = 'payslips' AND source_id IN (" . implode(', ', array_fill(0, count($chunk), '?')) . ')', $chunk);
        }
        foreach ($periods as $id) {
            hr_exec('DELETE FROM payroll_periods WHERE period_id = ?', [$id]);
        }
        foreach ($loans as $id) {
            hr_exec("DELETE FROM notifications WHERE source_table = 'employee_loans' AND source_id = ?", [$id]);
            hr_exec('DELETE FROM employee_loans WHERE loan_id = ?', [$id]);
        }

        // Restaurant bills
        $orders = $ids('SELECT order_id AS id FROM rest_orders WHERE outlet_id IN (?, ?)', [OPS_SEED_OUTLET, OPS_SEED_OLD_OUTLET]);
        foreach (array_chunk($orders, 500) as $chunk) {
            $deleteJournal('POS sale', $chunk);
            hr_exec('DELETE FROM rest_orders WHERE order_id IN (' . implode(', ', array_fill(0, count($chunk), '?')) . ')', $chunk); // lines cascade
        }
        hr_exec('DELETE FROM rest_outlets WHERE outlet_id IN (?, ?)', [OPS_SEED_OUTLET, OPS_SEED_OLD_OUTLET]);

        // Banquets
        $oldEvents = $ids("SELECT event_id AS id FROM rest_events WHERE event_no LIKE 'DEMO-OPS-%'");
        foreach (array_unique(array_merge(seed_marked('rest_events'), $oldEvents)) as $eventId) {
            $event = hr_one('SELECT event_id, invoice_id FROM rest_events WHERE event_id = ?', [$eventId]);
            if (!$event) {
                continue;
            }
            if ($event['invoice_id']) {
                $deleteJournal('Sales invoice', [$event['invoice_id']]);
                hr_exec('DELETE FROM fin_invoices WHERE invoice_id = ?', [$event['invoice_id']]);
            }
            hr_exec('DELETE FROM rest_events WHERE event_id = ?', [$event['event_id']]);
        }

        // Hotel stays
        $reservations = array_values(array_unique(array_merge(seed_marked('hotel_reservations'), $ids("SELECT reservation_id AS id FROM hotel_reservations WHERE res_no LIKE 'DEMO-OPS-%'"))));
        foreach (array_chunk($reservations, 200) as $chunk) {
            $marks = implode(', ', array_fill(0, count($chunk), '?'));
            $deleteJournal('Folio', $ids("SELECT item_id AS id FROM hotel_folio_items WHERE reservation_id IN ($marks)", $chunk));
            hr_exec("DELETE FROM hotel_folio_items WHERE reservation_id IN ($marks)", $chunk);
            hr_exec("DELETE FROM hotel_reservations WHERE reservation_id IN ($marks)", $chunk);
        }
        hr_exec("DELETE FROM hotel_guests WHERE email LIKE '%@guest.demo.atiera.test'");

        // Attendance, leave and overtime added for the seeded account.
        $keys = ['attendance' => 'attendance_id', 'employee_schedules' => 'schedule_id', 'leave_requests' => 'leave_request_id', 'overtime_requests' => 'request_id'];
        foreach ($keys as $table => $key) {
            foreach (array_chunk(seed_marked($table), 500) as $chunk) {
                hr_exec("DELETE FROM $table WHERE $key IN (" . implode(', ', array_fill(0, count($chunk), '?')) . ')', $chunk);
            }
        }

        // Older version: attendance, schedules, leave and overtime carried a demo-ops note.
        hr_exec("DELETE FROM attendance WHERE remarks = 'demo-ops'");
        hr_exec("DELETE a FROM attendance a JOIN employee_schedules s ON s.schedule_id = a.schedule_id WHERE s.notes = 'demo-ops'");
        hr_exec("DELETE FROM employee_schedules WHERE notes = 'demo-ops'");
        hr_exec("DELETE FROM leave_requests WHERE reason = 'Family event (demo-ops)'");
        hr_exec("DELETE FROM overtime_requests WHERE reason = 'Banquet ran late (demo-ops)'");

        // Government IDs and employer details the seed filled in (recognised by its sample values)
        foreach (hr_all("SELECT * FROM employee_government_ids WHERE employee_id LIKE 'emp-%' OR employee_id LIKE 'demo-%'") as $row) {
            try {
                if (preg_match('/^34-56\d{4}-1$/', (string) hr_decrypt($row['sss_no']))) {
                    hr_exec('DELETE FROM employee_government_ids WHERE employee_id = ?', [$row['employee_id']]);
                }
            } catch (Throwable $error) {
                // no key: leave them
            }
        }
        foreach (OPS_SEED_EMPLOYER as $key => $value) {
            hr_exec("UPDATE erp_settings SET value = '' WHERE setting_key = ? AND value = ?", [$key, $value]);
        }

        // demo.gm
        // The GM account: current IDs and the older demo-… IDs.
        foreach ([['user-gm', 'emp-gm', 'pos-gm', 'dept-exec'], ['demo-user-gm', 'demo-emp-gm', 'demo-pos-gm', 'demo-dept-exec']] as [$gmUser, $gmEmployee, $gmPosition, $gmDepartment]) {
            hr_exec('DELETE FROM approval_delegations WHERE approver_user_id = ? OR backup_user_id = ?', [$gmUser, $gmUser]);
            hr_exec('DELETE FROM employees WHERE employee_id = ?', [$gmEmployee]);
            if (!hr_val('SELECT 1 FROM user_audit_logs WHERE actor_user_id = ? OR target_user_id = ? LIMIT 1', [$gmUser, $gmUser])) {
                hr_exec('DELETE FROM user_roles WHERE user_id = ?', [$gmUser]);
                hr_exec('DELETE FROM user_profiles WHERE user_id = ?', [$gmUser]);
                hr_exec('DELETE FROM users WHERE user_id = ?', [$gmUser]);
            }
            hr_exec('DELETE FROM positions WHERE position_id = ?', [$gmPosition]);
            hr_exec('DELETE FROM departments WHERE department_id = ?', [$gmDepartment]);
        }
        hr_exec('DELETE FROM erp_settings WHERE setting_key = ?', [OPS_SEED_MARKER]);
        hr_exec('DROP TABLE IF EXISTS seed_marks');
        seed_say('Removed ' . count($periods) . ' payroll periods, ' . count($loans) . ' loans, ' . count($orders) . ' restaurant bills, '
            . count($reservations) . ' hotel stays, the banquets, attendance and demo.gm.');
    });
}

if (in_array('--remove', array_slice($argv, 1), true)) {
    seed_remove();
    exit(0);
}

/* ======================================================================
 * Add
 * ==================================================================== */
if (hr_val('SELECT 1 FROM erp_settings WHERE setting_key = ?', [OPS_SEED_MARKER])) {
    fwrite(STDERR, "The operations demo is already added. Remove it first: php database/seeds/20261214_operations_seed.php --remove\n");
    exit(1);
}
seed_marks_table();
foreach (['employee_loans', 'service_charge_pools', 'annual_tax_brackets', 'approval_delegations'] as $table) {
    if (!hr_val('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table])) {
        fwrite(STDERR, "Import every migration first ($table is missing).\n");
        exit(1);
    }
}
if (!hr_val("SELECT 1 FROM users WHERE username = 'demo.payroll'") || !hr_val("SELECT 1 FROM hotel_rooms WHERE room_id LIKE 'room-%'")) {
    fwrite(STDERR, "Import the other demo seeds first (database/seeds/20261120_full_hr_seed.sql … 20261128_core_log2_seed.sql).\n");
    exit(1);
}

$today = date('Y-m-d');
$start = date('Y-m-01', strtotime('first day of last month'));
$end = date('Y-m-d', strtotime('-1 day'));
$marker = ['started_at' => date('Y-m-d H:i:s'), 'from' => $start, 'to' => $end];
$days = [];
for ($d = $start; $d <= $end; $d = date('Y-m-d', strtotime("$d +1 day"))) {
    $days[] = $d;
}
seed_say("Operations demo from $start to $end (" . count($days) . ' days).');

/* ---- demo.gm and employer details ---- */
hr_exec("INSERT IGNORE INTO departments (department_id, code, name, description) VALUES ('dept-exec', 'EXE', 'Executive Office', 'General management')");
hr_exec("INSERT IGNORE INTO positions (position_id, code, title, grade, default_hours_per_week, department_id, is_managerial) VALUES ('pos-gm', 'GM', 'General Manager', 'SG-9', 48, 'dept-exec', 1)");
hr_exec("INSERT IGNORE INTO users (user_id, username, email, password_hash, is_active, is_verified, consent_accepted_at, created_at) VALUES ('user-gm', 'demo.gm', 'gm@demo.atiera.test', ?, 1, 1, NOW(), NOW())", [OPS_SEED_PASSWORD]);
hr_exec("INSERT IGNORE INTO user_profiles (user_id, first_name, last_name) VALUES ('user-gm', 'Gina', 'General Manager')");
hr_exec("INSERT IGNORE INTO employees (employee_id, employee_code, first_name, last_name, gender, personal_email, phone, hire_date, department_id, position_id, contract_type_id, status, salary_currency, salary_amount, user_id)
         VALUES ('emp-gm', 'EMP-GM1', 'Gina', 'General Manager', 'Female', 'gm@demo.atiera.test', '09170000000', '2023-01-09', 'dept-exec', 'pos-gm',
                 (SELECT contract_type_id FROM contract_types WHERE name = 'Regular' LIMIT 1), 1, 'PHP', 120000, 'user-gm')");
hr_exec("INSERT IGNORE INTO user_roles (user_id, role_id) SELECT 'user-gm', role_id FROM roles WHERE name IN ('General Manager', 'Employee')");
foreach (OPS_SEED_EMPLOYER as $key => $value) {
    if (trim((string) erp_setting($key, '')) === '') {
        hr_exec('INSERT INTO erp_settings (setting_key, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$key, $value]);
    }
}
// Sample government numbers for seeded employees who have none (encrypted like real ones; skipped without HR_DATA_KEY).
try {
    hr_crypto_key();
    foreach (hr_all("SELECT e.employee_id FROM employees e LEFT JOIN employee_government_ids g ON g.employee_id = e.employee_id
                      WHERE e.employee_id LIKE 'emp-%' AND g.employee_id IS NULL") as $i => $row) {
        $n = str_pad((string) (1000 + $i), 4, '0', STR_PAD_LEFT);
        hr_exec(
            'INSERT INTO employee_government_ids (employee_id, sss_no, philhealth_no, pagibig_no, tin) VALUES (?, ?, ?, ?, ?)',
            [$row['employee_id'], hr_encrypt("34-56$n-1"), hr_encrypt("12-0505$n-7"), hr_encrypt("1212-3434-$n"), hr_encrypt("456-789-$n-000")]
        );
    }
} catch (Throwable $error) {
    seed_say('Government numbers skipped (no HR_DATA_KEY).');
}
hr_exec('INSERT INTO erp_settings (setting_key, value, description) VALUES (?, ?, ?)', [OPS_SEED_MARKER, json_encode($marker), 'Operations demo data is loaded (remove with the seed script --remove)']);

/* ---- Attendance: every Monday–Saturday, 8 AM to 5 PM, so payroll and the service charge have days worked ---- */
$staff = hr_all("SELECT e.employee_id, e.user_id, e.department_id FROM employees e JOIN users u ON u.user_id = e.user_id
                  WHERE e.status IN (1, 2) AND e.salary_amount > 0 AND u.is_active = 1");
$shifts = 0;
foreach ($staff as $person) {
    foreach ($days as $day) {
        if (date('w', strtotime($day)) === '0' || mt_rand(1, 100) <= 4) { // Sundays off, a few absences
            continue;
        }
        // Reuse a schedule the other seed files already made for that day; skip days that already have attendance.
        $scheduleId = (string) (hr_val('SELECT schedule_id FROM employee_schedules WHERE employee_id = ? AND work_date = ?', [$person['employee_id'], $day]) ?? '');
        if ($scheduleId !== '' && hr_val('SELECT 1 FROM attendance WHERE schedule_id = ?', [$scheduleId])) {
            continue;
        }
        $in = sprintf('%s %02d:%02d:00', $day, 7 + (int) (mt_rand(0, 9) > 7), mt_rand(40, 59));
        $out = sprintf('%s 17:%02d:00', $day, mt_rand(0, 25));
        if ($scheduleId === '') {
            $scheduleId = hr_uuid();
            hr_exec("INSERT INTO employee_schedules (schedule_id, employee_id, work_date, status) VALUES (?, ?, ?, 'completed')", [$scheduleId, $person['employee_id'], $day]);
            seed_mark('employee_schedules', $scheduleId);
        }
        seed_mark('attendance', $attendanceId = hr_uuid());
        hr_exec(
            'INSERT INTO attendance (attendance_id, schedule_id, user_id, clock_in, clock_out, hours_worked) VALUES (?, ?, ?, ?, ?, ?)',
            [$attendanceId, $scheduleId, $person['user_id'], $in, $out, round((strtotime($out) - strtotime($in)) / 3600 - 1, 2)]
        );
        $shifts++;
    }
}
seed_say("Attendance: $shifts shifts for " . count($staff) . ' employees.');

/* ---- Hotel: stays in the seeded rooms (about 60–85% full, busier on weekends), paid at check-out ---- */
seed_as('demo.frontdesk');
$guests = [];
foreach (['Maria Santos', 'Jose Reyes', 'Ana Cruz', 'Paolo Bautista', 'Liza Garcia', 'Mark Mendoza', 'Grace Torres', 'Ramon Flores', 'Carla Ramos', 'Miguel Aquino',
          'Nina Villanueva', 'Joel Castillo', 'Bea Navarro', 'Carlo Dela Cruz', 'Ivy Gonzales', 'Rey Fernandez', 'Toni Lopez', 'Dan Rivera', 'Kim Tan', 'Sarah Lim',
          'Hiro Tanaka', 'Emma Clarke', 'Liam Walsh', 'Chen Wei', 'Anika Shah', 'Lucas Martin'] as $i => $name) {
    [$first, $last] = explode(' ', $name, 2);
    $guests[] = $guestId = hr_uuid();
    hr_exec(
        'INSERT INTO hotel_guests (guest_id, first_name, last_name, email, phone, nationality) VALUES (?, ?, ?, ?, ?, ?)',
        [$guestId, $first, $last, 'guest' . ($i + 1) . '@guest.demo.atiera.test', '0917' . str_pad((string) (1000000 + $i), 7, '0', STR_PAD_LEFT), $i >= 20 ? 'Foreign' : 'Filipino']
    );
}
$rooms = hr_all("SELECT r.room_id, r.room_no, r.type_id, t.base_rate FROM hotel_rooms r JOIN hotel_room_types t ON t.type_id = r.type_id
                  WHERE r.is_active = 1 AND r.room_id LIKE 'room-%' AND r.housekeeping_status <> 'Out of order' ORDER BY r.room_no");
$sources = ['Walk-in', 'Phone', 'Email', 'Online', 'Online', 'Travel agency', 'Corporate'];
$stays = 0;
$nights = 0;
$resNo = 1;
foreach ($rooms as $room) {
    $day = $start;
    while ($day < $today) {
        $weekend = in_array(date('w', strtotime($day)), ['5', '6'], true);
        if (mt_rand(1, 100) > ($weekend ? 88 : 66)) { // empty tonight
            $day = date('Y-m-d', strtotime("$day +1 day"));
            continue;
        }
        $length = [1, 1, 2, 2, 2, 3, 3, 4][mt_rand(0, 7)];
        $arrival = $day;
        $departure = date('Y-m-d', strtotime("$arrival +$length days"));
        if (!hotel_room_free($room['room_id'], $arrival, $departure)) {
            $day = date('Y-m-d', strtotime("$day +1 day"));
            continue;
        }
        $inHouse = $departure > $today; // still in the hotel today
        if ($departure === $today) {
            $inHouse = false;
        }
        $rate = (float) $room['base_rate'] * (mt_rand(0, 4) === 0 ? 0.9 : 1.0);
        $guestId = $guests[mt_rand(0, count($guests) - 1)];
        $id = hr_uuid();
        $number = sprintf('RES-%s-%04d', date('y', strtotime($start)), $resNo++); // short year: never clashes with RES-2026-0001
        hr_exec(
            'INSERT INTO hotel_reservations (reservation_id, res_no, guest_id, type_id, room_id, arrival, departure, adults, rate, stay_total, source, status, checked_in_at, checked_out_at, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $number, $guestId, $room['type_id'], $room['room_id'], $arrival, $departure, mt_rand(1, 2), $rate, round($rate * $length, 2), $sources[mt_rand(0, count($sources) - 1)],
             $inHouse ? 'Checked in' : 'Checked out', "$arrival 14:20:00", $inHouse ? null : "$departure 11:30:00", $_SESSION['user_id'], date('Y-m-d H:i:s', strtotime("$arrival -6 days"))]
        );
        seed_mark('hotel_reservations', $id);
        $res = hotel_reservation($id);
        $posted = hotel_post_room_nights($res, min($departure, $today));
        $nights += $posted;
        if (!$inHouse) {
            $balance = hotel_folio_balance($id);
            if ($balance > 0) {
                $card = mt_rand(0, 2) > 0;
                hotel_folio_post(
                    $res,
                    'Payment',
                    'Payment at check-out',
                    -$balance,
                    ['method' => $card ? 'Card' : 'Cash', 'cash_account' => $card ? '1010' : '1000', 'reference' => '', 'date' => $departure, 'source' => 'checkout', 'source_id' => $id]
                );
            }
        }
        $stays++;
        $day = $departure;
    }
}
seed_say("Hotel: $stays stays, $nights room nights.");

/* ---- Restaurant: a seeded outlet with bills every day (dine-in and room service carry the service charge) ---- */
$fnb = (string) hr_val("SELECT department_id FROM departments WHERE code = 'FNB' LIMIT 1"); // dept-fnb, or the install's own F&B id
hr_exec(
    "INSERT IGNORE INTO rest_outlets (outlet_id, name, storeroom_id, department_id, is_active, description) VALUES (?, 'Garden Café', NULL, ?, 1, 'Café and terrace dining (no stock is used)')",
    [OPS_SEED_OUTLET, $fnb]
);
seed_as('demo.restaurant');
$menu = hr_all('SELECT menu_item_id, name, kind, price FROM rest_menu_items WHERE is_available = 1');
$servers = array_column(hr_all('SELECT employee_id FROM employees WHERE department_id = ? AND status IN (1, 2)', [$fnb]), 'employee_id');
$bills = 0;
foreach ($days as $day) {
    $weekend = in_array(date('w', strtotime($day)), ['5', '6', '0'], true);
    for ($n = 0, $count = mt_rand($weekend ? 22 : 12, $weekend ? 34 : 22); $n < $count; $n++) {
        $roll = mt_rand(1, 100);
        $type = $roll <= 66 ? 'Dine-in' : ($roll <= 85 ? 'Take-out' : 'Room service');
        $id = hr_uuid();
        $covers = $type === 'Take-out' ? 1 : mt_rand(1, 5);
        hr_exec(
            'INSERT INTO rest_orders (order_id, order_no, outlet_id, order_type, covers, server_id, opened_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, erp_next_no('ORD'), OPS_SEED_OUTLET, $type, $covers, $servers ? $servers[mt_rand(0, count($servers) - 1)] : null, $_SESSION['user_id']]
        );
        for ($l = 0, $lines = mt_rand(1, 3) + intdiv($covers, 2); $l < $lines; $l++) {
            $item = $menu[mt_rand(0, count($menu) - 1)];
            hr_exec(
                'INSERT INTO rest_order_lines (line_id, order_id, menu_item_id, name, kind, qty, unit_price, kitchen_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [hr_uuid(), $id, $item['menu_item_id'], $item['name'], $item['kind'], mt_rand(1, 2), $item['price'], 'Served']
            );
        }
        $method = ['Cash', 'Card', 'Card', 'E-wallet'][mt_rand(0, 3)];
        $total = rest_recalc($id)['total'];
        rest_close_sale(rest_order($id), 'pay', ['method' => $method, 'tendered' => $total, 'reference' => $method === 'Cash' ? '' : 'TXN-' . mt_rand(100000, 999999),
            'cash_account' => $method === 'Cash' ? '1000' : '1010']);
        $time = sprintf('%s %02d:%02d:00', $day, mt_rand(7, 21), mt_rand(0, 59));
        hr_exec('UPDATE rest_orders SET opened_at = ?, closed_at = ? WHERE order_id = ?', [date('Y-m-d H:i:s', strtotime("$time -50 minutes")), $time, $id]);
        seed_backdate('POS sale', $id, $day);
        $bills++;
    }
}
seed_say("Restaurant: $bills bills.");

/* ---- Banquets: three events billed to companies (with the service charge) ---- */
seed_as('demo.banquet');
$hall = hr_val("SELECT facility_id FROM facilities WHERE type = 'Hall' AND is_active = 1 ORDER BY name LIMIT 1");
$customers = array_column(hr_all("SELECT customer_id FROM fin_customers WHERE customer_id LIKE 'cust-%' ORDER BY customer_id"), 'customer_id');
foreach ([[8, 'Acme sales kick-off', 'Seminar', 80, 950.0], [24, 'Reyes–Santos wedding reception', 'Wedding', 150, 1350.0], [40, 'Island Hopper partner dinner', 'Corporate', 60, 1100.0]] as $i => [$offset, $name, $type, $pax, $price]) {
    $date = date('Y-m-d', strtotime("$start +$offset days"));
    if ($date >= $today || !$hall || !$customers) {
        continue;
    }
    $customer = $customers[$i % count($customers)];
    $base = fin_round($pax * $price + 5000);
    $serviceCharge = sc_applies_to_banquets() ? sc_amount($base) : 0.0;
    $total = fin_round($base + $serviceCharge);
    [$scNet, $scVat] = fin_vat_split($serviceCharge);
    [$net, $vat] = fin_vat_split($base);
    $eventId = hr_uuid();
    $invoiceId = hr_uuid();
    $invoiceNo = erp_next_no('SI');
    seed_mark('rest_events', $eventId);
    hr_exec(
        "INSERT INTO rest_events (event_id, event_no, customer_id, event_name, event_type, event_date, start_time, end_time, facility_id, pax, package, price_per_head, other_charges,
                                      service_charge, service_charge_net, total, deposit_required, status, invoice_id, created_by)
             VALUES (?, ?, ?, ?, ?, ?, '17:00:00', '22:00:00', ?, ?, 'Plated dinner', ?, 5000, ?, ?, ?, ?, 'Completed', ?, ?)",
        [$eventId, sprintf('EVT-%s-%02d', date('y', strtotime($start)), $i + 1), $customer, $name, $type, $date, $hall, $pax, $price, $serviceCharge, $scNet, $total, fin_round($total * 0.5), $invoiceId, $_SESSION['user_id']]
    );
    hr_exec(
        "INSERT INTO fin_invoices (invoice_id, invoice_no, customer_id, invoice_date, due_date, description, source, source_id, net_amount, vat_amount, total, created_by)
             VALUES (?, ?, ?, ?, ?, ?, 'Banquet', ?, ?, ?, ?, ?)",
        [$invoiceId, $invoiceNo, $customer, $date, date('Y-m-d', strtotime("$date +30 days")), "$name ($date)", $eventId, fin_round($net + $scNet), fin_round($vat + $scVat), $total, $_SESSION['user_id']]
    );
    hr_exec(
        'INSERT INTO fin_invoice_lines (line_id, invoice_id, description, account_code, department_id, amount) VALUES (?, ?, ?, ?, ?, ?), (?, ?, ?, ?, ?, ?)',
        [hr_uuid(), $invoiceId, "Banquet: $pax guests × " . hr_money($price) . ' and hall setup', '4200', rest_banquet_department(), $net,
         hr_uuid(), $invoiceId, 'Service charge (for staff, RA 11360)', '2170', null, $scNet]
    );
    fin_post('Sales invoice', $invoiceId, $date, "$invoiceNo banquet $name", [fin_dr('1110', $total), fin_cr('4200', $net, rest_banquet_department(), $name),
        fin_cr('2170', $scNet, null, 'Service charge for staff (RA 11360)'), fin_cr('2200', $vat + $scVat, null, 'Output VAT')], 'Posted', $_SESSION['user_id']);
}
seed_say('Banquets: billed.');

/* ---- Loans: a cash advance (paid out by FIN), an SSS salary loan, and one request waiting for HR ---- */
$employeeId = static fn (string $username) => (string) hr_val('SELECT e.employee_id FROM employees e JOIN users u ON u.user_id = e.user_id WHERE u.username = ?', [$username]);
$advanceDate = date('Y-m-d', strtotime("$start +4 days"));
hr_exec(
    "INSERT INTO employee_loans (loan_id, loan_no, employee_id, loan_type, principal, installment, installments, reason, status, requested_by, reviewed_by, reviewed_at, created_at)
         VALUES (?, 'LN-001', ?, 'Cash advance', 6000, 1500, 4, 'Hospital bill of a family member', 'Approved', 'user-employee', 'user-admin', ?, ?)",
    [$advance = hr_uuid(), $employeeId('demo.employee'), "$advanceDate 10:00:00", "$advanceDate 09:00:00"]
);
seed_mark('employee_loans', $advance);
fin_sync_hr_vouchers();
seed_as('demo.finance');
fin_release_voucher(hr_one("SELECT * FROM fin_vouchers WHERE source_type = 'employee_loans' AND source_id = ?", [$advance]), 'Cash', '', '1000');
hr_exec('UPDATE employee_loans SET released_at = ?, start_date = ? WHERE loan_id = ?', ["$advanceDate 15:00:00", $advanceDate, $advance]);
hr_exec('UPDATE fin_vouchers SET released_at = ? WHERE source_type = ? AND source_id = ?', ["$advanceDate 15:00:00", 'employee_loans', $advance]);
seed_backdate('Employee loan', $advance, $advanceDate);
hr_exec(
    "INSERT INTO employee_loans (loan_id, loan_no, employee_id, loan_type, principal, installment, installments, reference_no, start_date, status, requested_by, reviewed_by, reviewed_at)
         VALUES (?, 'LN-002', ?, 'SSS salary loan', 28800, 600, 48, '0347-1188-21', ?, 'Active', 'user-payroll', 'user-payroll', NOW())",
    [$loanId = hr_uuid(), $employeeId('demo.server'), $start]
);
hr_exec(
    "INSERT INTO employee_loans (loan_id, loan_no, employee_id, loan_type, principal, installment, installments, reason, status, requested_by, created_at)
         VALUES (?, 'LN-003', ?, 'Salary loan', 12000, 1000, 12, 'Tuition fee for my daughter', 'Pending', 'user-cook', NOW() - INTERVAL 1 DAY)",
    [$loanId2 = hr_uuid(), $employeeId('demo.cook')]
);
seed_mark('employee_loans', $loanId);
seed_mark('employee_loans', $loanId2);
seed_say('Loans: cash advance, SSS loan, one request waiting.');

/* ---- Payroll: every half-month computed, approved and released on its pay date; the current one waits for approval ---- */
$released = 0;
for ($periodStart = $start; $periodStart <= $today;) {
    $first = (int) date('j', strtotime($periodStart)) === 1;
    $periodEnd = $first ? date('Y-m-15', strtotime($periodStart)) : date('Y-m-t', strtotime($periodStart));
    $payDate = $first ? date('Y-m-20', strtotime($periodStart)) : date('Y-m-05', strtotime("$periodEnd +1 day"));
    $name = date('M j', strtotime($periodStart)) . '–' . date('j, Y', strtotime($periodEnd));
    $periodId = hr_uuid();
    seed_mark('payroll_periods', $periodId);
    hr_exec(
        "INSERT INTO payroll_periods (period_id, name, start_date, end_date, pay_date, status, run_type) VALUES (?, ?, ?, ?, ?, 'Open', 'Regular')",
        [$periodId, $name, $periodStart, $periodEnd, $payDate]
    );
    seed_as('demo.payroll');
    hr4_compute_period($periodId);
    hr_exec('UPDATE payroll_periods SET computed_at = ? WHERE period_id = ?', [min($periodEnd, $today) . ' 16:00:00', $periodId]);
    if ($periodEnd < $today && $payDate <= $today) {
        seed_as('demo.admin');
        hr_exec("UPDATE payroll_periods SET status = 'Approved', approved_by = ?, approved_at = ? WHERE period_id = ?", [$_SESSION['user_id'], "$payDate 09:00:00", $periodId]);
        fin_sync_hr_vouchers();
        // Payroll is above fin_dual_approval_amount, so a second Finance approver signs off before the cashier
        // releases it; the releaser is neither the person who computed nor anyone who approved it.
        seed_as('demo.finmanager');
        hr_exec(
            "UPDATE fin_vouchers SET status = 'Approved', approved2_by = ?, approved2_at = ? WHERE source_type = 'payroll_periods' AND source_id = ? AND status = 'Pending 2nd approval'",
            [$_SESSION['user_id'], "$payDate 11:00:00", $periodId]
        );
        seed_as('demo.finance');
        fin_release_voucher(hr_one("SELECT * FROM fin_vouchers WHERE source_type = 'payroll_periods' AND source_id = ?", [$periodId]), 'Bank transfer', 'BANK-PAYROLL', '1010');
        hr_exec('UPDATE payroll_periods SET released_at = ? WHERE period_id = ?', ["$payDate 14:00:00", $periodId]);
        hr_exec('UPDATE fin_vouchers SET released_at = ?, approved_at = ? WHERE source_type = ? AND source_id = ?', ["$payDate 14:00:00", "$payDate 09:00:00", 'payroll_periods', $periodId]);
        seed_backdate('Payroll', $periodId, $payDate);
        $released++;
    }
    $periodStart = date('Y-m-d', strtotime("$periodEnd +1 day"));
}
seed_say("Payroll: $released released; the latest one waits for approval.");

/* ---- A few requests waiting in My approvals ---- */
$leaveType = hr_val("SELECT leave_type_id FROM leave_types WHERE leave_name LIKE '%Vacation%' LIMIT 1") ?: hr_val('SELECT leave_type_id FROM leave_types LIMIT 1');
hr_exec(
    "INSERT INTO leave_requests (employee_id, leave_type_id, start_date, end_date, total_days, status, reason, created_at) VALUES (?, ?, ?, ?, 2, 'Pending', 'Family event', NOW() - INTERVAL 4 DAY)",
    [$employeeId('demo.server'), $leaveType, date('Y-m-d', strtotime('+9 days')), date('Y-m-d', strtotime('+10 days'))]
);
seed_mark('leave_requests', (string) hr_db()->insert_id);
hr_exec(
    "INSERT INTO overtime_requests (request_id, employee_id, work_date, start_at, end_at, hours, reason, requested_by) VALUES (?, ?, ?, ?, ?, 3, 'Banquet ran late', 'user-cook')",
    [$overtimeId = hr_uuid(), $employeeId('demo.cook'), date('Y-m-d', strtotime('+2 days')), date('Y-m-d 22:00:00', strtotime('+2 days')), date('Y-m-d 01:00:00', strtotime('+3 days'))]
);
seed_mark('overtime_requests', $overtimeId);

// The functions above told employees about payslips and loans; notifications for seeded data are removed.
hr_exec(
    "DELETE FROM notifications WHERE created_at >= ? AND source_table IN ('payslips', 'fin_vouchers', 'employee_loans', 'rest_orders', 'payroll_periods', 'hotel_reservations')",
    [$marker['started_at']]
);
seed_say('Done. Sign in as demo.gm (Demo@12345) for the GM dashboard, demo.payroll for Payroll → Service charge and Remittances, demo.admin for My approvals.');
