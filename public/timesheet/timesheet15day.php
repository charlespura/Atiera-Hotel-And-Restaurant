<?php
require_once dirname(__DIR__) . '/../bootstrap/paths.php';
require_once __DIR__ . '/../../bootstrap/app.php';



error_reporting(E_ALL);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

use Mpdf\Mpdf;
require_once __DIR__ . '/../../vendor/autoload.php';

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

// Get session info
$roles = $_SESSION['roles'] ?? 'Employee';
$roleArray = explode(',', $roles);
$role = trim($roleArray[0]);

$userName = $_SESSION['user_name'] ?? 'Guest';
$userId = $_SESSION['user_id'] ?? null;
$employeeId = $_SESSION['employee_id'] ?? null;

date_default_timezone_set('Asia/Manila');

// DB connections
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)
$mainConn = $conn;

// Auto-sync daily timesheet
$syncSql = "
INSERT INTO hr3_maindbhr3.timesheet (
    timesheet_id, user_id, schedule_id, period_start, period_end, total_hours, break_hours, status
)
SELECT 
    UUID(),
    a.user_id,
    a.schedule_id,
    DATE(a.clock_in) AS period_start,
    DATE(a.clock_in) AS period_end,
    SUM(a.hours_worked) AS total_hours,
    IFNULL(SUM(TIMESTAMPDIFF(MINUTE, a.break_in, a.break_out)) / 60, 0) AS break_hours,
    'Pending' AS status
FROM hr3_maindbhr3.attendance a
WHERE a.clock_in IS NOT NULL
GROUP BY a.user_id, a.schedule_id, DATE(a.clock_in)
ON DUPLICATE KEY UPDATE
    schedule_id = VALUES(schedule_id),
    total_hours = VALUES(total_hours),
    break_hours = VALUES(break_hours),
    updated_at = NOW()
";
$timesheetsSince = $mainConn->query('SELECT NOW()')->fetch_row()[0]; // database time, to find the timesheets made below
$mainConn->query($syncSql);
hr3_timesheets_waiting($timesheetsSince); // approvers hear about new timesheets, at most once a day per department

// --- FILTERS ---
$filters = [];
$where = "";

// Employee filter
$employeeSearch = $_GET['employee_name'] ?? '';
if ($role === 'Employee') {
    $filters[] = "t.user_id = '".$mainConn->real_escape_string($userId)."'";
} elseif ($employeeSearch) {
    $filters[] = "CONCAT(e.first_name,' ',e.last_name) LIKE '%".$mainConn->real_escape_string($employeeSearch)."%'";
}

// Department filter
$selectedDept = $_GET['department'] ?? '';
if ($selectedDept) $filters[] = "e.department_id = '".$mainConn->real_escape_string($selectedDept)."'";

// Position filter
$selectedPos = $_GET['position'] ?? '';
if ($selectedPos) $filters[] = "e.position_id = '".$mainConn->real_escape_string($selectedPos)."'";

// Status filter
$selectedStatus = $_GET['status'] ?? '';
if ($selectedStatus) $filters[] = "t.status = '".$mainConn->real_escape_string($selectedStatus)."'";

// Date range filter
$startDate = $_GET['start_date'] ?? '';
$endDate = $_GET['end_date'] ?? '';
if ($startDate && $endDate) {
    $filters[] = "t.period_start BETWEEN '".$mainConn->real_escape_string($startDate)."' AND '".$mainConn->real_escape_string($endDate)."'";
} elseif ($startDate) {
    $filters[] = "t.period_start >= '".$mainConn->real_escape_string($startDate)."'";
} elseif ($endDate) {
    $filters[] = "t.period_start <= '".$mainConn->real_escape_string($endDate)."'";
}

if (!empty($filters)) {
    $where = "WHERE " . implode(" AND ", $filters);
}

// Fetch timesheets
$sql = "
SELECT 
    t.user_id,
    CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
    d.name AS department_name,
    p.title AS position_title,
    
    -- Calculate 15-day period range
    DATE_ADD(
        DATE(t.period_start) - INTERVAL (DAY(t.period_start)-1) DAY,
        INTERVAL (FLOOR((DAY(t.period_start)-1)/15)*15) DAY
    ) AS period_start_15,
    DATE_ADD(
        DATE(t.period_start) - INTERVAL (DAY(t.period_start)-1) DAY,
        INTERVAL (FLOOR((DAY(t.period_start)-1)/15)*15 + 14) DAY
    ) AS period_end_15,
    
    -- Sum the work data
    SUM(t.total_hours) AS total_hours,
    SUM(t.overtime_hours) AS overtime_hours,
    SUM(t.undertime_hours) AS undertime_hours,
    SUM(t.break_hours) AS break_hours,
    
    -- Derive a status (if all approved, approved; if any pending, pending)
    CASE 
        WHEN SUM(CASE WHEN t.status='Rejected' THEN 1 ELSE 0 END) > 0 THEN 'Rejected'
        WHEN SUM(CASE WHEN t.status='Pending' THEN 1 ELSE 0 END) > 0 THEN 'Pending'
        ELSE 'Approved'
    END AS status

FROM hr3_maindbhr3.timesheet t
INNER JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
$where
GROUP BY 
    t.user_id,
    period_start_15,
    period_end_15
ORDER BY 
    period_start_15 DESC
";

$res = $mainConn->query($sql);

// Fetch all departments and positions
$deptRes = $mainConn->query("SELECT department_id, name FROM hr3_employeedbhr3.departments");
$posRes = $mainConn->query("SELECT position_id, title FROM hr3_employeedbhr3.positions");
// Function to generate PDF HTML
function generateTimesheetHTML($res) {
    $totalWorkedHours = 0; // Initialize cumulative total
    $html = '
    <div style="text-align:center; margin-bottom:20px;">
        <img src="../picture/logo2.png" style="width:100px; height:auto; margin-bottom:10px;">
        <div style="font-size:18px; font-weight:bold;">ATIÉRA Hotel and Restaurant</div>
    </div>
    <h2 style="text-align:center; margin-bottom:15px;">Timesheet Report</h2>
    <table border="1" cellpadding="5" cellspacing="0" width="100%">
        <thead>
            <tr style="background-color:#f2f2f2;">
                <th>Employee</th><th>Department</th><th>Position</th><th>Period</th>
                <th>Total Hours</th><th>Overtime</th><th>Undertime</th><th>Break</th><th>Status</th>
            </tr>
        </thead>
        <tbody>';

    if ($res && $res->num_rows > 0) {
        while($row = $res->fetch_assoc()) {
            $totalHours = floatval($row['total_hours']);
            $totalWorkedHours += $totalHours; // accumulate total

            $hours = floor($totalHours);
            $minutes = round(($totalHours - $hours) * 60);

            $html .= '<tr>
                <td>'.htmlspecialchars($row['employee_name']).'</td>
                <td>'.htmlspecialchars($row['department_name'] ?? 'N/A').'</td>
                <td>'.htmlspecialchars($row['position_title'] ?? 'N/A').'</td>
                <td>'.htmlspecialchars($row['period_start_15'] ?? $row['period_start'] ?? '').' → '.htmlspecialchars($row['period_end_15'] ?? $row['period_end'] ?? '').'</td>
                <td>'.$hours.' hrs '.$minutes.' mins</td>
                <td>'.($row['overtime_hours'] ?? 0).' hrs</td>
                <td>'.($row['undertime_hours'] ?? 0).' hrs</td>
                <td>'.($row['break_hours'] ?? 0).' hrs</td>
                <td>'.htmlspecialchars($row['status']).'</td>
            </tr>';
        }
    } else {
        $html .= '<tr><td colspan="9" style="text-align:center;">No records found</td></tr>';
    }

    $html .= '</tbody></table>';

    // Add cumulative total hours at the bottom
    $totalHrs = floor($totalWorkedHours);
    $totalMins = round(($totalWorkedHours - $totalHrs) * 60);

    $html .= '<p style="text-align:right; font-weight:bold; margin-top:10px;">
                Total Hours Worked: '.$totalHrs.' hrs '.$totalMins.' mins
              </p>';

    return $html;
}

// --- HANDLE PDF VIEW ---
if(isset($_GET['view_pdf'])){
    $html = generateTimesheetHTML($res);
    // Add buttons inside the PDF view (optional)
    $html .= '
    <div style="margin-top:20px; text-align:center;">
        <a href="timesheet15day.php" style="padding:8px 15px; background:#3490dc; color:#fff; text-decoration:none; border-radius:4px;">Back</a>
        <a href="timesheet15day.php?download_pdf=1" style="padding:8px 15px; background:#38c172; color:#fff; text-decoration:none; border-radius:4px;">Download PDF</a>
    </div>';

    $mpdf = new Mpdf(['format'=>'A4','margin_left'=>10,'margin_right'=>10,'margin_top'=>15,'margin_bottom'=>15,'tempDir'=>hr3_mpdf_temp_dir()]);
    require_once HR3_ROOT . '/app/Support/export.php'; // one-time password, watermark, export register
    $hrExport = hr_export_begin('timesheet_report', 'pdf', '15-day timesheet report');
    hr_export_protect_mpdf($mpdf, $hrExport);
    $mpdf->WriteHTML($html);
    hr_export_finish_mpdf($mpdf, $hrExport, 'timesheet_report.pdf');
}

// --- HANDLE PDF DOWNLOAD ---
if(isset($_GET['download_pdf'])){
    $html = generateTimesheetHTML($res); // <-- generate HTML again for download

    $mpdf = new Mpdf(['format'=>'A4','margin_left'=>10,'margin_right'=>10,'margin_top'=>15,'margin_bottom'=>15,'tempDir'=>hr3_mpdf_temp_dir()]);
    require_once HR3_ROOT . '/app/Support/export.php'; // one-time password, watermark, export register
    $hrExport = hr_export_begin('timesheet_report', 'pdf', '15-day timesheet report');
    hr_export_protect_mpdf($mpdf, $hrExport);
    $mpdf->WriteHTML($html);
    hr_export_finish_mpdf($mpdf, $hrExport, 'timesheet_report.pdf');
}

?>

<?php
error_reporting(E_ALL);


// Session info
$roles = $_SESSION['roles'] ?? 'Employee';
$roleArray = explode(',', $roles);
$role = trim($roleArray[0]);
$userName = $_SESSION['user_name'] ?? 'Guest';
$userId = $_SESSION['user_id'] ?? null;
$employeeId = $_SESSION['employee_id'] ?? null;
$canEdit = ($role === 'Admin' || $role === 'HR'); // Adjust roles that can approve/reject

date_default_timezone_set('Asia/Manila');

// DB connections
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn;

// === GROUP APPROVE/REJECT HANDLER ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['timesheet_action'])) {
    $action = $_POST['timesheet_action']; // Approved or Rejected
    $periodStart = $_POST['period_start_15'] ?? null;
    $periodEnd = $_POST['period_end_15'] ?? null;

    if (!in_array($role, ['Manager', 'Admin'], true)) {
        http_response_code(403);
        exit('You are not authorized to review timesheets.');
    }

    if (in_array($action, ['Approved', 'Rejected'], true) && !empty($periodStart) && !empty($periodEnd)) {
        // The timesheets this changes, so each employee hears once about their own (not about ones already decided)
        $changing = array_column(hr3n_rows(hr3n_db('main'), 'SELECT timesheet_id FROM timesheet WHERE period_start >= ? AND period_end <= ? AND status <> ?',
            [$periodStart, $periodEnd, $action]), 'timesheet_id');
        $stmt = $mainConn->prepare("
            UPDATE hr3_maindbhr3.timesheet
            SET status = ?, updated_at = NOW()
            WHERE period_start >= ? AND period_end <= ?
        ");
        $stmt->bind_param('sss', $action, $periodStart, $periodEnd);
        $stmt->execute();
        hr3_timesheets_decided($changing); // one message per employee for the period
        hr3_audit('timesheet.period.' . ['Approved' => 'approve', 'Rejected' => 'reject'][$action], ['description' => $action . " all timesheets from $periodStart to $periodEnd (" . $stmt->affected_rows . ' changed)', 'details' => ['period_start' => $periodStart, 'period_end' => $periodEnd, 'status' => $action, 'rows_changed' => $stmt->affected_rows]]);

        if ($stmt->affected_rows > 0) {
            $_SESSION['message'] = "All timesheets from $periodStart to $periodEnd set to $action.";
        } else {
            $_SESSION['message'] = "No matching timesheets found for that period.";
        }

        $stmt->close();
    } else {
        $_SESSION['message'] = "Invalid action or missing period range.";
    }

    header("Location: timesheet15day.php");
    exit;
}



// === FETCH GROUPED 15-DAY PERIODS ===
$periodScope = $role === 'Employee' ? 'WHERE user_id = ?' : '';
$periodSql = "
    SELECT
        CASE 
            WHEN DAY(period_start) <= 15 
                THEN DATE_FORMAT(period_start, '%Y-%m-01')
            ELSE DATE_FORMAT(DATE_ADD(period_start, INTERVAL 15-DAY(period_start)+1 DAY), '%Y-%m-16')
        END AS period_start_15,
        CASE 
            WHEN DAY(period_start) <= 15 
                THEN DATE_FORMAT(period_start, '%Y-%m-15')
            ELSE LAST_DAY(period_start)
        END AS period_end_15,
        GROUP_CONCAT(DISTINCT status) AS statuses
    FROM hr3_maindbhr3.timesheet
    $periodScope
    GROUP BY period_start_15, period_end_15
    ORDER BY period_start_15 DESC
";
if ($role === 'Employee') {
    $periodsStatement = $mainConn->prepare($periodSql);
    $periodsStatement->bind_param('s', $userId);
    $periodsStatement->execute();
    $periodsQuery = $periodsStatement->get_result();
} else {
    $periodsQuery = $mainConn->query($periodSql);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Timesheet | 15-Day Periods</title>
<link rel="icon" type="image/png" href="../picture/logo2.png">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
<script src="https://unpkg.com/lucide@latest"></script>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>
    <div class="flex-1 flex flex-col overflow-y-auto">
        <main class="p-6 space-y-4">
            <div class="flex items-center justify-between border-b">
                <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Timesheet | 15-Day Periods</h2>
                <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
            </div>
            <?php include __DIR__ . '/timesheetnavbar.php'; ?>

            <?php $canEdit = in_array($role, ['Manager', 'Admin']); ?>
            <section class="timesheet-periods-workspace" aria-labelledby="periodsHeading">
                <header class="timesheet-periods-heading">
                    <div>
                        <h1 id="periodsHeading">Timesheet review</h1>
                        <p>Review approval status and employee hours for each pay period.</p>
                    </div>
                    <span class="timesheet-periods-role"><?= htmlspecialchars($role) ?></span>
                </header>

                <?php if (!empty($_SESSION['message'])): ?>
                    <p class="timesheet-periods-notice" role="status"><?php echo htmlspecialchars($_SESSION['message']); unset($_SESSION['message']); ?></p>
                <?php endif; ?>

                <section class="timesheet-periods-panel" aria-labelledby="periodsTableHeading">
                    <div class="timesheet-periods-panel-heading">
                        <h2 id="periodsTableHeading">Pay periods</h2>
                        <span class="timesheet-periods-count"><?php $periodCount = $periodsQuery ? $periodsQuery->num_rows : 0; ?><?= $periodCount ?> <?= $periodCount === 1 ? 'period' : 'periods' ?></span>
                    </div>
                    <div class="ui-table-scroll timesheet-periods-scroll" role="region" aria-labelledby="periodsTableHeading" tabindex="0">
                        <table class="ui-table timesheet-periods-table" id="periodsTable" aria-labelledby="periodsTableHeading">
                            <thead>
                                <tr>
                                    <th scope="col">Period</th>
                                    <th scope="col">Status</th>
                                    <th scope="col" class="ui-table-actions-heading">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if ($periodCount > 0): ?>
                                <?php while ($period = $periodsQuery->fetch_assoc()): ?>
                                    <?php
                                    $uniqueStatuses = array_unique(array_map('trim', explode(',', $period['statuses'])));
                                    $statusLabel = count($uniqueStatuses) === 1 ? reset($uniqueStatuses) : 'Mixed';
                                    $periodStart = $period['period_start_15'];
                                    $periodEnd = $period['period_end_15'];
                                    $startDateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $periodStart);
                                    $endDateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $periodEnd);
                                    $periodLabel = $periodStart . ' – ' . $periodEnd;
                                    $periodDays = null;
                                    if ($startDateObject && $endDateObject) {
                                        $sameYear = $startDateObject->format('Y') === $endDateObject->format('Y');
                                        $sameMonth = $startDateObject->format('Y-m') === $endDateObject->format('Y-m');
                                        $periodLabel = $startDateObject->format($sameYear ? 'M j' : 'M j, Y') . ' – ' . $endDateObject->format($sameMonth ? 'j, Y' : 'M j, Y');
                                        $periodDays = (int) $startDateObject->diff($endDateObject)->format('%r%a') + 1;
                                    }
                                    ?>
                                    <tr>
                                        <td>
                                            <span class="timesheet-period-date"><?= htmlspecialchars($periodLabel) ?></span>
                                            <?php if ($periodDays > 0): ?><span class="timesheet-period-duration"><?= $periodDays ?> calendar days</span><?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="timesheet-period-status" data-status="<?= htmlspecialchars($statusLabel) ?>"<?= $statusLabel === 'Mixed' ? ' title="This period contains more than one approval status"' : '' ?>><?= htmlspecialchars($statusLabel) ?></span>
                                        </td>
                                        <td>
                                            <div class="ui-actions timesheet-period-actions">
                                                <?php if ($canEdit): ?>
                                                    <form method="POST">
                                                        <input type="hidden" name="period_start_15" value="<?= htmlspecialchars($periodStart) ?>">
                                                        <input type="hidden" name="period_end_15" value="<?= htmlspecialchars($periodEnd) ?>">
                                                        <input type="hidden" name="timesheet_action" value="Approved">
                                                        <button type="submit" class="ui-action ui-action-approve ui-action-icon" title="Approve period" aria-label="Approve all timesheets for <?= htmlspecialchars($periodLabel) ?>">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
                                                        </button>
                                                    </form>
                                                    <form method="POST">
                                                        <input type="hidden" name="period_start_15" value="<?= htmlspecialchars($periodStart) ?>">
                                                        <input type="hidden" name="period_end_15" value="<?= htmlspecialchars($periodEnd) ?>">
                                                        <input type="hidden" name="timesheet_action" value="Rejected">
                                                        <button type="submit" class="ui-action ui-action-reject ui-action-icon" title="Reject period" aria-label="Reject all timesheets for <?= htmlspecialchars($periodLabel) ?>">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                <button type="button" class="ui-action ui-action-view" data-ui-action="view" aria-label="View details for <?= htmlspecialchars($periodLabel) ?>" onclick="openViewModal('<?= htmlspecialchars($periodStart) ?>', '<?= htmlspecialchars($periodEnd) ?>', <?= htmlspecialchars(json_encode($periodLabel), ENT_QUOTES, 'UTF-8') ?>)">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                                                    View details
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="3" class="timesheet-periods-empty">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18M8 15h3"/></svg>
                                        <strong>No timesheet periods yet</strong>
                                        <p>Periods will appear here when timesheet records are available.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($canEdit && $periodCount > 0): ?><p class="timesheet-periods-footnote">Approving or rejecting a period applies to all its timesheets. View details to review employee records first.</p><?php endif; ?>
                </section>
            </section>
        </main>
    </div>
</div>

<div id="viewModal" class="ui-modal timesheet-periods-modal hidden" data-ui-modal role="dialog" aria-modal="true" aria-labelledby="timesheetDetailsTitle" aria-describedby="timesheetDetailsPeriod" tabindex="-1">
    <div class="ui-modal-panel timesheet-period-dialog">
        <div class="ui-modal-header">
            <div>
                <h2 id="timesheetDetailsTitle">Timesheet details</h2>
                <p id="timesheetDetailsPeriod" class="timesheet-details-period"></p>
            </div>
            <button type="button" id="closeModal" class="ui-modal-close" data-ui-modal-close aria-label="Close timesheet details">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </div>
        <div id="modalScrollContainer" class="timesheet-details-scroll">
            <div id="modalContent" class="timesheet-details-content" aria-live="polite"></div>
        </div>
    </div>
</div>

<script>
let timesheetDetailsRequest = null;

function closeViewModal() {
    if (timesheetDetailsRequest) timesheetDetailsRequest.abort();
    timesheetDetailsRequest = null;
    document.getElementById('viewModal').classList.add('hidden');
    document.getElementById('modalContent').setAttribute('aria-busy', 'false');
}

async function openViewModal(start, end, label) {
    if (timesheetDetailsRequest) timesheetDetailsRequest.abort();
    const request = new AbortController();
    timesheetDetailsRequest = request;
    const modal = document.getElementById('viewModal');
    const content = document.getElementById('modalContent');
    document.getElementById('timesheetDetailsPeriod').textContent = label || start + ' – ' + end;
    modal.classList.remove('hidden');
    content.setAttribute('aria-busy', 'true');
    content.innerHTML = '<p class="timesheet-details-feedback" role="status">Loading employee timesheets…</p>';
    try {
        const query = new URLSearchParams({ view_period_start: start, view_period_end: end });
        const response = await fetch('fetch_timesheet_details.php?' + query, { signal: request.signal });
        if (!response.ok) throw new Error('Timesheet details could not be loaded.');
        const html = await response.text();
        if (request.signal.aborted || timesheetDetailsRequest !== request) return;
        content.innerHTML = html;
        if (window.HRUI) window.HRUI.refresh(content);
    } catch (error) {
        if (error.name === 'AbortError' || timesheetDetailsRequest !== request) return;
        content.innerHTML = '<div class="timesheet-details-feedback" role="alert"><p>Unable to load employee timesheets. Please try again.</p></div>';
        const retry = document.createElement('button');
        retry.type = 'button';
        retry.className = 'ui-button ui-button-secondary';
        retry.textContent = 'Try again';
        retry.addEventListener('click', () => openViewModal(start, end, label));
        content.firstElementChild.appendChild(retry);
    } finally {
        if (timesheetDetailsRequest === request) content.setAttribute('aria-busy', 'false');
    }
}

document.getElementById('closeModal').addEventListener('click', closeViewModal);
document.querySelectorAll('.timesheet-period-actions form').forEach(form => {
    form.addEventListener('submit', () => {
        form.querySelectorAll('button[type="submit"]').forEach(button => { button.disabled = true; });
    });
});
if (window.lucide) window.lucide.createIcons();
</script>
</body>
</html>
