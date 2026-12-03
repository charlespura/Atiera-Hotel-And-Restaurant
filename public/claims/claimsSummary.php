<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// /api/budget/summaryClaims.php
header('Content-Type: application/json');
session_start();
require_once __DIR__ . '/../../app/Support/page_access.php'; // RBAC page gate (endpoint without the bootstrap)
hr_enforce_page_access();
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Please sign in.']);
    exit;
}
// Reading budgets: claims.approve (department or all, as claimsView.php). Changing them: claims.approve for all departments.
if ($_SERVER['REQUEST_METHOD'] !== 'GET' && hr_scope('claims.approve') !== 'all') {
    http_response_code(403);
    echo json_encode(['error' => 'You do not have permission to change budgets.']);
    exit;
}

require_once __DIR__ . '/../../app/Support/db.php';

// Same lock as the Budget summary page (claimsView.php, app/Support/hr3/claims_lock.php): budgets are amounts, so
// they are read or changed only after the person checked their password or NFC tag in the last five minutes and chose
// "Show amounts". The check itself happens on the claims pages, never here (no password or NFC token is taken).
require_once __DIR__ . '/../../app/Support/hr3/claims_lock.php';
unset($_POST['verify_password'], $_GET['token']);
if (!hr3c_lock()['open'] || !hr3c_amounts_revealed()) {
    http_response_code(423);
    echo json_encode(['error' => 'Claims are locked. Open Claims → Budget summary, check your password or NFC tag and choose Show amounts, then try again within five minutes.']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

try {

    /*
    |--------------------------------------------------------------------------
    | GET → VIEW SUMMARY
    |--------------------------------------------------------------------------
    | /summaryClaims.php?department_code=HR3
    */
    if ($method === 'GET') {

        $departmentCode = $_GET['department_code'] ?? '';
        if ($departmentCode === '') {
            http_response_code(400);
            echo json_encode(['error' => 'department_code is required']);
            exit;
        }

        $sql = "
            SELECT period, currency, total_budget, allocated, spent, updated_at
            FROM department_budget_summary
            WHERE department_code = ?
            ORDER BY FIELD(period,'monthly','quarterly','semi-annually','annually','yearly')
        ";

        $rows = hr_all($sql, [(string) $departmentCode]);

        if (!$rows) {
            echo json_encode([
                'department_code' => $departmentCode,
                'currency' => 'PHP',
                'periods' => [],
                'updated_at' => date('c')
            ]);
            exit;
        }

        $currency = $rows[0]['currency'] ?? 'PHP';
        $periods = [];

        foreach ($rows as $row) {
            $total = (float)$row['total_budget'];
            $spent = (float)$row['spent'];
            $allocated = (float)$row['allocated'];

            $periods[] = [
                'period' => $row['period'],
                'total_budget' => $total,
                'allocated' => $allocated,
                'spent' => $spent,
                'remaining' => $total - $spent
            ];
        }

        echo json_encode([
            'department_code' => $departmentCode,
            'currency' => $currency,
            'periods' => $periods,
            'updated_at' => date('c')
        ]);
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | POST → CREATE or UPSERT BUDGET
    |--------------------------------------------------------------------------
    | JSON BODY
    */
    if ($method === 'POST') {

        $data = json_decode(file_get_contents('php://input'), true);

        $departmentCode = $data['department_code'] ?? '';
        $period = $data['period'] ?? '';
        $currency = $data['currency'] ?? 'PHP';
        $total = $data['total_budget'] ?? 0;
        $allocated = $data['allocated'] ?? 0;
        $spent = $data['spent'] ?? 0;

        if (!$departmentCode || !$period) {
            http_response_code(400);
            echo json_encode(['error' => 'department_code and period are required']);
            exit;
        }

        $sql = "
            INSERT INTO department_budget_summary
            (department_code, period, currency, total_budget, allocated, spent)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                currency = VALUES(currency),
                total_budget = VALUES(total_budget),
                allocated = VALUES(allocated),
                spent = VALUES(spent)
        ";

        hr_exec($sql, [(string) $departmentCode, (string) $period, (string) $currency, (float) $total, (float) $allocated, (float) $spent]);

        echo json_encode(['success' => true, 'action' => 'created_or_updated']);
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | PUT → EDIT (PARTIAL UPDATE)
    |--------------------------------------------------------------------------
    | JSON BODY
    */
    if ($method === 'PUT') {

        $data = json_decode(file_get_contents('php://input'), true);

        $departmentCode = $data['department_code'] ?? '';
        $period = $data['period'] ?? '';

        if (!$departmentCode || !$period) {
            http_response_code(400);
            echo json_encode(['error' => 'department_code and period are required']);
            exit;
        }

        $fields = [];
        $params = [];

        foreach (['total_budget','allocated','spent'] as $field) {
            if (isset($data[$field])) {
                $fields[] = "$field = ?";
                $params[] = (float) $data[$field];
            }
        }

        if (!$fields) {
            http_response_code(400);
            echo json_encode(['error' => 'No fields to update']);
            exit;
        }

        $sql = "
            UPDATE department_budget_summary
            SET " . implode(', ', $fields) . "
            WHERE department_code = ? AND period = ?
        ";

        $params[] = (string) $departmentCode;
        $params[] = (string) $period;

        hr_exec($sql, $params);

        echo json_encode(['success' => true, 'action' => 'updated']);
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | DELETE → REMOVE BUDGET
    |--------------------------------------------------------------------------
    | /summaryClaims.php?department_code=HR3&period=monthly
    */
    if ($method === 'DELETE') {

        parse_str($_SERVER['QUERY_STRING'], $query);

        $departmentCode = $query['department_code'] ?? '';
        $period = $query['period'] ?? '';

        if (!$departmentCode || !$period) {
            http_response_code(400);
            echo json_encode(['error' => 'department_code and period are required']);
            exit;
        }

        $sql = "
            DELETE FROM department_budget_summary
            WHERE department_code = ? AND period = ?
        ";

        hr_exec($sql, [(string) $departmentCode, (string) $period]);

        echo json_encode(['success' => true, 'action' => 'deleted']);
        exit;
    }

    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Server error']);
}
