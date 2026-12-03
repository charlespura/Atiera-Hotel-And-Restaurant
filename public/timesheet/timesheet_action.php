<?php
/**
 * Approve or reject timesheets from the Timesheet page (one or many). The rule is hr3_timesheet_decide()
 * (app/Support/hr3/time.php): timesheet.approve for the employee's department or all, never your own timesheet,
 * only Pending ones, never on a date whose payroll is approved. The reply lists what changed and what was skipped.
 */
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require_once __DIR__ . '/../../app/Support/page_access.php'; // RBAC page gate (endpoint without the bootstrap)
hr_enforce_page_access();
header('Content-Type: application/json');
error_reporting(E_ALL);

require_once __DIR__ . '/../../app/Support/hr3/time.php';
require_once __DIR__ . '/../../app/Support/hr3/notifications.php'; // HR3 notifications (no database triggers)

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['action']) || (!isset($_POST['timesheet_ids']) && !isset($_POST['timesheet_id']))) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request']);
    exit;
}

$action = (string) $_POST['action'];
if (!in_array($action, ['Approved', 'Rejected'], true)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
    exit;
}
if (!in_array(hr_scope('timesheet.approve'), ['department', 'all'], true)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'You do not approve timesheets.']);
    exit;
}

$ids = isset($_POST['timesheet_ids']) ? array_values(array_filter((array) $_POST['timesheet_ids'], 'is_string')) : [(string) $_POST['timesheet_id']];
$changing = hr3_timesheets_changing($ids, $action, true);
$result = hr3_timesheet_decide($ids, $action, (string) ($_POST['review_note'] ?? ''));
hr3_timesheets_decided(array_values(array_intersect($changing, $result['changed'])), null, trim((string) ($_POST['review_note'] ?? '')) ?: null);
if ($result['changed']) {
    app_audit('timesheet.' . (count($ids) > 1 ? 'bulk' : 'timesheet') . '.' . ['Approved' => 'approve', 'Rejected' => 'reject'][$action], [
        'description' => $action . ' ' . count($result['changed']) . ' timesheet(s)',
        'details' => ['timesheet_ids' => $result['changed'], 'skipped' => $result['skipped'], 'status' => $action],
    ]);
}

$skipped = [];
foreach ($result['skipped'] as $reason) {
    $skipped[$reason] = ($skipped[$reason] ?? 0) + 1;
}
$why = implode('; ', array_map(static fn ($reason, $n) => "$n skipped: $reason", array_keys($skipped), $skipped));
if (!$result['changed']) {
    echo json_encode(['status' => 'error', 'message' => $why !== '' ? 'Nothing changed (' . $why . ').' : 'Nothing changed.', 'skipped' => $result['skipped']]);
    exit;
}
echo json_encode(['status' => 'success', 'count' => count($result['changed']), 'changed' => $result['changed'], 'skipped' => $result['skipped'],
    'new_status' => $action, 'message' => $why]);
