<?php
/**
 * Presentation-only review router for the real timesheet-period templates.
 * Run with PHP -S and this file as router. No production controller, database,
 * credentials, write operation, or outbound service is evaluated.
 */
$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/bootstrap/paths.php';
$_SERVER['DOCUMENT_ROOT'] = dirname($projectRoot);
$requestPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$vendorDirectory = getenv('HR3_REVIEW_VENDOR_DIR') ?: sys_get_temp_dir() . '/hr3-navigation-review/vendor';
error_reporting(E_ALL);
ini_set('display_errors', '1');

if (preg_match('~^/AtieraHotelAndRestaurant/(assets/|picture/)~', $requestPath)) {
    $file = realpath($projectRoot . '/public' . substr($requestPath, strlen('/AtieraHotelAndRestaurant')));
    if (!$file || strpos($file, $projectRoot . '/') !== 0 || !is_file($file)) { http_response_code(404); exit; }
    $types = ['css'=>'text/css', 'js'=>'text/javascript', 'png'=>'image/png', 'jpg'=>'image/jpeg', 'svg'=>'image/svg+xml'];
    header('Content-Type: ' . ($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($file); exit;
}
if (strpos($requestPath, '/review-vendor/') === 0) {
    $file = $vendorDirectory . '/' . basename($requestPath);
    if (!is_file($file)) { http_response_code(404); exit; }
    header('Content-Type: ' . (pathinfo($file, PATHINFO_EXTENSION) === 'css' ? 'text/css' : 'text/javascript'));
    readfile($file); exit;
}
if ($requestPath === '/favicon.ico') { http_response_code(204); exit; }
if ($requestPath === '/AtieraHotelAndRestaurant/get_chat_history.php') {
    header('Content-Type: application/json'); echo '[]'; exit;
}
if (strpos($requestPath, '/AtieraHotelAndRestaurant/include/') === 0 || strpos($requestPath, '/AtieraHotelAndRestaurant/api/') === 0 || $requestPath === '/AtieraHotelAndRestaurant/save_chat_history.php') {
    header('Content-Type: application/json'); echo '[]'; exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    echo json_encode(['method'=>'POST', 'path'=>$requestPath, 'post'=>$_POST]);
    exit;
}

require_once HR3_ROOT . '/app/Support/navigation.php';
require_once HR3_ROOT . '/app/Support/page_response.php';
require_once __DIR__ . '/partial-navigation-pages.php';
hr3_start_page_response();
session_save_path(sys_get_temp_dir());
session_start();
$reviewRole = ($_GET['role'] ?? 'Admin') === 'Employee' ? 'Employee' : 'Admin';
$_SESSION = ['user_id'=>'review-user', 'employee_id'=>'review-employee', 'user_name'=>'Alexandra Rivera', 'roles'=>$reviewRole, 'department_id'=>'hr3', 'last_activity'=>time()];

function hr3_partial_review_sanitize($source) {
    $source = preg_replace('~<script\s+src="https?://[^"]+"[^>]*></script>~i', '', $source);
    return preg_replace('~<link[^>]+href="https?://[^"]+"[^>]*>~i', '', $source);
}
function hr3_partial_review_sidebar() {
    $source = file_get_contents(HR3_ROOT . '/resources/views/layouts/navigation.php');
    $source = str_replace("require_once HR3_ROOT . '/bootstrap/app.php';", '', $source);
    $source = str_replace('__DIR__', var_export(HR3_ROOT . '/resources/views/layouts', true), $source);
    (static function ($source) { eval('?>' . hr3_partial_review_sanitize($source)); })($source);
}
function hr3_partial_review_header() {
    global $KEYBOARD_SHORTCUTS;
    require_once HR3_ROOT . '/resources/views/partials/keyboard-shortcuts.php';
    $source = file_get_contents(HR3_ROOT . '/resources/views/layouts/header.php');
    $source = substr($source, strpos($source, '<!-- Header Container -->'));
    $source = str_replace("<?php include HR3_ROOT . '/resources/views/partials/google-translate.php'; ?>", '', $source);
    $fullName = 'Alexandra Rivera'; $roleName = $_SESSION['roles']; $departmentName = 'HR3'; $profileImage = 'picture/logo2.png';
    eval('?>' . hr3_partial_review_sanitize($source));
}

if (basename($requestPath) === 'fetch_timesheet_details.php') {
    usleep(180000);
    if (($_COOKIE['hr3_review_details'] ?? '') === 'error') { http_response_code(503); echo 'Isolated unavailable response.'; exit; }
    $viewStart = $_GET['view_period_start'] ?? '';
    $viewEnd = $_GET['view_period_end'] ?? '';
    $detailsRows = [
        ['employee_name'=>'Alexandra Rivera','department_name'=>'People operations','position_title'=>'HR Administrator','days_worked'=>10,'total_hours'=>80,'overtime'=>2.5,'undertime'=>0,'status'=>'Approved'],
        ['employee_name'=>'Michael Santos','department_name'=>'Guest services','position_title'=>'Guest Services Associate','days_worked'=>9,'total_hours'=>72,'overtime'=>0,'undertime'=>1.25,'status'=>'Pending'],
    ];
    $details = new Hr3PartialReviewResult($detailsRows);
    // Evaluate only the response's real presentation section below its controller.
    $source = file_get_contents(HR3_PUBLIC_ROOT . '/timesheet/fetch_timesheet_details.php');
    $templateStart = strpos($source, '<div class=');
    if ($templateStart === false) { http_response_code(500); echo 'Details presentation not found.'; exit; }
    $template = substr($source, $templateStart);
    $template = preg_replace('/<div\b/', '<div data-review-period="' . htmlspecialchars($viewStart, ENT_QUOTES, 'UTF-8') . '"', $template, 1);
    eval('?>' . $template);
    exit;
}

$role = $roles = $reviewRole;
$canEdit = in_array($role, ['Admin', 'Manager'], true);
$rows = [
    ['period_start_15'=>'2026-02-16','period_end_15'=>'2026-02-28','statuses'=>'Approved'],
    ['period_start_15'=>'2026-02-01','period_end_15'=>'2026-02-15','statuses'=>'Approved,Pending'],
    ['period_start_15'=>'2026-01-16','period_end_15'=>'2026-01-31','statuses'=>'Rejected'],
    ['period_start_15'=>'2026-01-01','period_end_15'=>'2026-01-15','statuses'=>'Pending'],
];
if (isset($_GET['empty'])) $rows = [];
$periodsQuery = new Hr3PartialReviewResult($rows);
// Legacy dormant filter markup still contains PHP; these values keep rendering inert.
$deptRes = $posRes = new Hr3PartialReviewResult([]);
$selectedDept = $selectedPos = $selectedStatus = $startDate = $endDate = '';
$source = file_get_contents(HR3_PUBLIC_ROOT . '/timesheet/timesheet15day.php');
$template = substr($source, stripos($source, '<!doctype html>'));
$template = str_replace([
    "<?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>",
    "<?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>",
    "<?php include 'timesheetnavbar.php'; ?>",
], [
    '<?php hr3_partial_review_sidebar(); ?>', '<?php hr3_partial_review_header(); ?>',
    '<?php include HR3_PUBLIC_ROOT . "/timesheet/timesheetnavbar.php"; ?>',
], $template);
$template = str_replace('__DIR__', var_export(HR3_PUBLIC_ROOT . '/timesheet', true), $template);
$template = hr3_partial_review_sanitize($template);
$template = str_replace('<head>', '<head><script src="/review-vendor/lucide.min.js"></script>', $template);
eval('?>' . $template);
