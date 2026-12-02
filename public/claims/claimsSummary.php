<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// /api/budget/summaryClaims.php
header('Content-Type: application/json');

include __DIR__ . '/../../config/database/connection.php'; // must define $conn (mysqli)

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

        $stmt = $conn->prepare($sql);
        $stmt->bind_param('s', $departmentCode);
        $stmt->execute();

        $result = $stmt->get_result();
        $rows = $result->fetch_all(MYSQLI_ASSOC);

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

        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            'sssddd',
            $departmentCode,
            $period,
            $currency,
            $total,
            $allocated,
            $spent
        );
        $stmt->execute();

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
        $types = '';

        foreach (['total_budget','allocated','spent'] as $field) {
            if (isset($data[$field])) {
                $fields[] = "$field = ?";
                $params[] = $data[$field];
                $types .= 'd';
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

        $types .= 'ss';
        $params[] = $departmentCode;
        $params[] = $period;

        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();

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

        $stmt = $conn->prepare($sql);
        $stmt->bind_param('ss', $departmentCode, $period);
        $stmt->execute();

        echo json_encode(['success' => true, 'action' => 'deleted']);
        exit;
    }

    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Server error']);
}
