<?php
/**
 * Isolated browser fixture. Run with PHP's development server and this file as
 * its router. Only presentation templates and inert local responses are used.
 * No production controllers, credentials, databases, or outbound services run.
 */
$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/bootstrap/paths.php';
$_SERVER['DOCUMENT_ROOT'] = dirname($projectRoot);
$requestPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$fixturePrefix = '/AtieraHotelAndRestaurant';
$vendorDirectory = getenv('HR3_REVIEW_VENDOR_DIR') ?: sys_get_temp_dir() . '/hr3-navigation-review/vendor';
error_reporting(E_ALL);
ini_set('display_errors', '1');

if (preg_match('~^/AtieraHotelAndRestaurant/(assets/|picture/)~', $requestPath)) {
    $file = realpath(HR3_PUBLIC_ROOT . substr($requestPath, strlen($fixturePrefix)));
    if (!$file || strpos($file, $projectRoot . '/') !== 0 || !is_file($file)) { http_response_code(404); exit; }
    $types = ['css'=>'text/css', 'js'=>'text/javascript', 'png'=>'image/png', 'jpg'=>'image/jpeg', 'svg'=>'image/svg+xml'];
    header('Content-Type: ' . ($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($file); exit;
}
if (strpos($requestPath, '/review-vendor/') === 0) {
    if (basename($requestPath) === 'chart.umd.js') {
        header('Content-Type: text/javascript');
        echo 'window.Chart = class { static instances = {}; static defaults = {font:{}}; constructor(canvas,config) { this.canvas=canvas.canvas||canvas; this.options=config.options||{}; this.data=config.data||{}; this.id=Math.random(); Chart.instances[this.id]=this; } update() {} resize() {} destroy() { delete Chart.instances[this.id]; } };window.Swal ||= {fire:async()=>({isConfirmed:false})};'; exit;
    }
    $file = $vendorDirectory . '/' . basename($requestPath);
    if (!is_file($file) && strpos(basename($requestPath), 'select2.') === 0) $file = (getenv('HR3_REVIEW_SELECT2_DIR') ?: $vendorDirectory) . '/' . basename($requestPath);
    if (!is_file($file)) { http_response_code(404); exit; }
    header('Content-Type: ' . (pathinfo($file, PATHINFO_EXTENSION) === 'css' ? 'text/css' : 'text/javascript'));
    readfile($file); exit;
}
if ($requestPath === '/favicon.ico') { http_response_code(204); exit; }
if (basename($requestPath) === 'review-relative.js') {
    header('Content-Type: text/javascript');
    echo 'window.review.assets.push(document.currentScript.src);'; exit;
}
if (basename($requestPath) === 'review-relative.css') {
    header('Content-Type: text/css'); echo '#review-relative-style { color: rgb(13, 97, 135); }'; exit;
}
if (basename($requestPath) === 'review-data.json') {
    header('Content-Type: application/json'); echo json_encode(['path'=>$requestPath]); exit;
}
if ($requestPath === '/AtieraHotelAndRestaurant/get_chat_history.php') {
    header('Content-Type: application/json'); echo '[{"sender":"bot","message":"Your isolated review assistant is ready."}]'; exit;
}
if ($requestPath === '/AtieraHotelAndRestaurant/save_chat_history.php' || strpos($requestPath, '/AtieraHotelAndRestaurant/include/') === 0 || strpos($requestPath, '/AtieraHotelAndRestaurant/api/') === 0 || basename($requestPath) === 'syncEmployee.php') {
    header('Content-Type: application/json'); echo '[]'; exit;
}
if ($requestPath === '/AtieraHotelAndRestaurant/shift/get_request_types.php' || $requestPath === '/AtieraHotelAndRestaurant/shift/get_shifts.php') {
    header('Content-Type: application/json'); echo '[]'; exit;
}
if (isset($_GET['redirectLogin'])) { header('Location: /AtieraHotelAndRestaurant/index.php?expired=1'); exit; }
if (isset($_GET['response404'])) { http_response_code(404); echo '<!doctype html><title>Review missing page</title><h1 id="review-404">Review missing page</h1>'; exit; }
if (isset($_GET['standalone']) || in_array($requestPath, ['/AtieraHotelAndRestaurant/index.php', '/AtieraHotelAndRestaurant/logout.php', '/AtieraHotelAndRestaurant/employee/deleteEmployee.php'], true)) {
    ?><!doctype html><title>Review standalone</title><h1 id="review-standalone">Standalone native document</h1><output id="review-method"><?= htmlspecialchars($_SERVER['REQUEST_METHOD']) ?></output><pre id="review-payload"><?= htmlspecialchars(json_encode(['get'=>$_GET, 'post'=>$_POST])) ?></pre><?php exit;
}
if (isset($_GET['download'])) {
    header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="review.pdf"'); echo '%PDF-1.4'; exit;
}
if (isset($_GET['slow'])) usleep(700000);

// These values replace database results for the real sidebar and header views.
require_once HR3_ROOT . '/app/Support/navigation.php';
require_once HR3_ROOT . '/app/Support/page_response.php';
hr3_start_page_response();
session_save_path(getenv('HR3_REVIEW_SESSION_DIR') ?: sys_get_temp_dir());
session_start();
$_SESSION = ['user_id'=>'review-user', 'employee_id'=>'review-employee', 'user_name'=>'Alexandra Rivera', 'roles'=>'Admin', 'department_id'=>'hr3', 'last_activity'=>time()];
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
    $fullName = 'Alexandra Rivera'; $roleName = 'Admin'; $departmentName = 'HR3'; $profileImage = 'picture/logo2.png';
    eval('?>' . hr3_partial_review_sanitize($source));
}
if (isset($_GET['actual'])) {
    require __DIR__ . '/partial-navigation-pages.php';
    if (hr3_partial_review_actual_page($requestPath)) exit;
}
$page = basename($requestPath, '.php');
$title = 'Review ' . ucfirst($page);
$roles = 'Admin';
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= htmlspecialchars($title) ?></title>
<script>window.review ||= {assets:[], ticks:{}, documents:{}, windows:{}, ready:{}, jquery:{}};</script>
<link rel="stylesheet" href="/review-vendor/datatables.css"><script src="/review-vendor/jquery.min.js"></script><script src="/review-vendor/datatables.min.js"></script><script src="/review-vendor/lucide.min.js"></script>
<?php require HR3_ROOT . '/resources/views/partials/assets.php'; ?>
<link rel="stylesheet" href="review-relative.css?page=<?= rawurlencode($page) ?>"><script src="review-relative.js?page=<?= rawurlencode($page) ?>"></script>
</head><body class="h-screen overflow-hidden"><div class="flex h-full"><?php hr3_partial_review_sidebar(); ?><div class="flex-1 flex flex-col overflow-y-auto"><main class="p-6 space-y-4">
<div class="flex items-center justify-between border-b"><h2 id="main-content-title"><?= htmlspecialchars($title) ?></h2><?php hr3_partial_review_header(); ?></div>
<?php
$nav = strpos($requestPath, '/employee/') !== false ? 'employee/employeeNavbar.php' : (strpos($requestPath, '/shift/') !== false ? 'shift/shiftnavbar.php' : 'timesheet/timesheetnavbar.php');
$source = file_get_contents(HR3_PUBLIC_ROOT . '/' . $nav);
$source = str_replace('__DIR__', var_export(dirname(HR3_PUBLIC_ROOT . '/' . $nav), true), $source);
eval('?>' . hr3_partial_review_sanitize($source));
?>
<section class="page-panel" id="review-page" data-page="<?= htmlspecialchars($page) ?>" data-query="<?= htmlspecialchars($_SERVER['QUERY_STRING'] ?? '') ?>" data-method="<?= htmlspecialchars($_SERVER['REQUEST_METHOD']) ?>" data-post="<?= htmlspecialchars(json_encode($_POST)) ?>">
<h2 id="review-relative-style">Sample <?= htmlspecialchars($page) ?> records</h2>
<p>This content uses the live shared shell and inert records.</p>
<nav aria-label="Review links">
<a id="review-relative-link" href="<?= $page === 'employee' ? 'addemployee' : 'timesheet' ?>.php?filter=active">Relative page</a>
<a id="review-query-link" href="?filter=approved&amp;department=HR3&amp;tag=one&amp;tag=two">Filter records</a>
<a id="review-hash-link" href="#review-bottom">Jump to record</a>
<a id="review-standalone-link" href="?standalone=1">Standalone page</a>
<a id="review-login-link" href="?redirectLogin=1">Expired login</a>
<a id="review-404-link" href="?response404=1">Missing page</a>
<a id="review-download-link" href="?download=1" download>Download report</a>
<a id="review-mutation-link" href="/AtieraHotelAndRestaurant/employee/deleteEmployee.php?employee_id=review-only">Mutation endpoint</a>
<a id="review-slow-link" href="/AtieraHotelAndRestaurant/shift/noShift.php?slow=1">Slow page</a>
</nav>
<form id="review-filter" method="get"><label for="review-filter-input">Filter</label><input id="review-filter-input" name="search" value="Alexandra &amp; Rivera"><input type="hidden" name="tag" value="one"><input type="hidden" name="tag" value="two"><button type="submit" name="apply" value="yes">Apply filter</button></form>
<form id="review-post" method="post"><label>Record note<input name="note" value="Keep these exact fields"></label><button type="submit" name="save" value="record">Save record</button></form>
<button type="button" id="review-inline-action" onclick="reviewEditRecord()" data-ui-action="edit">Edit</button><output id="review-action-count">0</output>
<button type="button" id="review-open-modal" onclick="reviewOpenModal()">Open sample dialog</button>
<div id="review-dialog" class="hidden" data-ui-modal><div class="ui-modal-panel"><h2>Sample dialog</h2><label for="review-dialog-input">Name</label><input id="review-dialog-input" value="Alexandra"><button data-ui-modal-close onclick="document.getElementById('review-dialog').classList.add('hidden')">Cancel</button></div></div>
<table id="review-table"><thead><tr><th>Name</th><th>Code</th><th>Action</th></tr></thead><tbody><?php for ($index=0; $index<15; $index++): ?><tr><td>Sample employee <?= $index+1 ?></td><td>HR<?= $index+1 ?></td><td><button type="button" onclick="reviewEditRecord()" data-ui-action="edit">Edit</button></td></tr><?php endfor; ?></tbody></table>
<p id="review-fetch-result"></p><div style="height:1600px"></div><p id="review-bottom" tabindex="-1">End of sample records</p>
</section></main></div></div>
<script>
const repeatedPageLexical = <?= json_encode($page) ?>;
let repeatedEditCount = 0;
function reviewEditRecord() { document.getElementById('review-action-count').textContent = String(++repeatedEditCount); }
function reviewOpenModal() { document.getElementById('review-dialog').classList.remove('hidden'); }
window.review.ticks[repeatedPageLexical] ||= 0;
setInterval(function () { window.review.ticks[repeatedPageLexical]++; }, 50);
document.addEventListener('reviewProbe', function () { window.review.documents[repeatedPageLexical] = (window.review.documents[repeatedPageLexical] || 0) + 1; });
window.addEventListener('reviewProbe', function () { window.review.windows[repeatedPageLexical] = (window.review.windows[repeatedPageLexical] || 0) + 1; });
jQuery(window).on('reviewJqueryProbe', function () { window.review.jquery[repeatedPageLexical] = (window.review.jquery[repeatedPageLexical] || 0) + 1; });
document.addEventListener('DOMContentLoaded', function () {
    window.review.ready[repeatedPageLexical] = (window.review.ready[repeatedPageLexical] || 0) + 1;
    document.getElementById('review-page').dataset.ready = 'true';
    fetch('review-data.json?source=' + repeatedPageLexical).then(response => response.json()).then(data => { document.getElementById('review-fetch-result').textContent = data.path; });
    jQuery('#review-table').DataTable({pageLength:5, columnDefs:[{targets:-1, orderable:false}]});
});
</script></body></html>
