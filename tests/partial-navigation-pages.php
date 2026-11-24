<?php
/** Actual presentation-template fixtures; database operations are inert stubs. */
class Hr3PartialReviewResult {
    public $num_rows; private $rows; private $index = 0;
    public function __construct($rows) { $this->rows = $rows; $this->num_rows = count($rows); }
    public function fetch_assoc() { return $this->rows[$this->index++] ?? null; }
    public function data_seek($index) { $this->index = $index; }
}
class Hr3PartialReviewStatement {
    private $connection; private $sql;
    public function __construct($connection, $sql) { $this->connection = $connection; $this->sql = $sql; }
    public function bind_param(...$values) {}
    public function execute() { return true; }
    public function close() {}
    public function get_result() { return $this->connection->query($this->sql); }
}
class Hr3PartialReviewConnection {
    public function prepare($sql) { return new Hr3PartialReviewStatement($this, $sql); }
    public function close() {}
    public function real_escape_string($value) { return addslashes($value); }
    public function query($sql) {
        if (stripos($sql, 'COUNT(') !== false) return new Hr3PartialReviewResult([['total'=>stripos($sql,'FROM users') !== false ? 5 : 60]]);
        if (stripos($sql, 'FROM departments') !== false) return new Hr3PartialReviewResult([['department_id'=>'hr3','name'=>'HR3']]);
        if (stripos($sql, 'FROM positions') !== false) return new Hr3PartialReviewResult([['position_id'=>'admin','title'=>'HR3 Administrator']]);
        if (stripos($sql, 'FROM contract_types') !== false) return new Hr3PartialReviewResult([['contract_type_id'=>'regular','name'=>'Regular']]);
        if (stripos($sql, 'FROM employee_statuses') !== false) return new Hr3PartialReviewResult([['status_id'=>1,'name'=>'Active']]);
        if (stripos($sql, 'FROM roles') !== false) return new Hr3PartialReviewResult([['role_id'=>'admin','name'=>'Admin']]);
        $rows = [];
        foreach (array_merge(...array_fill(0, 3, ['Alexandra Rivera','Michael Santos','Beatriz Cruz','Sofia Navarro','Daniel Reyes'])) as $index=>$name) {
            [$first,$last] = explode(' ', $name, 2);
            $rows[] = ['employee_id'=>'sample-'.($index+1),'employee_code'=>'HR3-'.str_pad($index+1,4,'0',STR_PAD_LEFT),'first_name'=>$first,'last_name'=>$last,'name'=>$name,'department'=>'HR3','position'=>'HR3 Administrator','personal_email'=>strtolower($first).'@example.com','email'=>strtolower($first).'@example.com'];
        }
        return new Hr3PartialReviewResult($rows);
    }
}
function hr3_partial_review_actual_nav($relative) {
    $roles = 'Admin';
    $source = file_get_contents(HR3_PUBLIC_ROOT . '/' . $relative);
    $source = str_replace('__DIR__', var_export(dirname(HR3_PUBLIC_ROOT . '/' . $relative), true), $source);
    eval('?>' . hr3_partial_review_sanitize($source));
}
function hr3_partial_review_actual_template($relative, array $values = []) {
    $roles = 'Admin';
    extract($values);
    $source = file_get_contents(HR3_PUBLIC_ROOT . '/' . $relative);
    // Nothing before the real document is evaluated: auth, heartbeat, mutations,
    // uploads, and controller database queries never run in these fixtures.
    $template = substr($source, strpos($source, '<!DOCTYPE html>'));
    $template = str_replace([
        "<?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>",
        "<?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>",
        "include __DIR__ . '/../../config/database/employee.php';",
        "include __DIR__ . '/../../config/database/main.php';",
    ], [
        '<?php hr3_partial_review_sidebar(); ?>', '<?php hr3_partial_review_header(); ?>',
        '$conn = new Hr3PartialReviewConnection();', '$conn = new Hr3PartialReviewConnection();',
    ], $template);
    foreach (['employee/employeeNavbar.php','user/userNavbar.php','user/settingNavbar.php','timesheet/timesheetnavbar.php'] as $nav) {
        $template = str_replace("<?php include __DIR__ . '/" . basename($nav) . "'; ?>", '<?php hr3_partial_review_actual_nav(' . var_export($nav, true) . '); ?>', $template);
    }
    $template = str_replace('__DIR__', var_export(dirname(HR3_PUBLIC_ROOT . '/' . $relative), true), $template);
    $template = hr3_partial_review_sanitize($template);
    $vendorHead = '<link rel="stylesheet" href="/review-vendor/datatables.css"><script src="/review-vendor/jquery.min.js"></script><script src="/review-vendor/datatables.min.js"></script><script src="/review-vendor/lucide.min.js"></script>';
    // Chart drawing is inert here; the application's real chart creation and
    // cleanup paths still run. jQuery, DataTables and Lucide are actual libraries.
    $vendorHead .= '<script src="/review-vendor/chart.umd.js"></script>';
    $template = str_replace('<head>', '<head>' . $vendorHead, $template);
    eval('?>' . $template);
}
function hr3_partial_review_actual_start($title, $nav = null, $extras = '') {
    ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= htmlspecialchars($title) ?></title><link rel="stylesheet" href="/review-vendor/datatables.css"><script src="/review-vendor/jquery.min.js"></script><script src="/review-vendor/datatables.min.js"></script><script src="/review-vendor/lucide.min.js"></script><?php
    require HR3_ROOT . '/resources/views/partials/assets.php';
    echo $extras;
    ?></head><body class="h-screen overflow-hidden"><div class="flex h-full"><?php hr3_partial_review_sidebar(); ?><div class="flex-1 flex flex-col overflow-y-auto"><main class="p-6 space-y-4"><div class="flex items-center justify-between border-b"><h2 id="main-content-title"><?= htmlspecialchars($title) ?></h2><?php hr3_partial_review_header(); ?></div><?php
    if ($nav) hr3_partial_review_actual_nav($nav);
}
function hr3_partial_review_actual_page($requestPath): bool {
    $connection = new Hr3PartialReviewConnection();
    if ($requestPath === '/AtieraHotelAndRestaurant/shift/assignShift.php') {
        hr3_partial_review_actual_start('Shift and Schedule | Assign Shift', 'shift/shiftnavbar.php');
        require_once __DIR__ . '/partial-navigation-schedule.php';
        hr3_partial_review_actual_schedule();
        echo '</main></div></div></body></html>'; return true;
    }
    if ($requestPath === '/AtieraHotelAndRestaurant/timeAndattendance/time.php') {
        ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Time and Attendance | Attendance Log</title><script src="/review-vendor/jquery.min.js"></script><script src="/review-vendor/lucide.min.js"></script><?php require HR3_ROOT . '/resources/views/partials/assets.php'; ?><link rel="stylesheet" href="/review-vendor/select2.min.css"><script src="/review-vendor/select2.min.js"></script></head><body class="h-screen overflow-hidden"><div class="flex h-full"><?php
        hr3_partial_review_sidebar();
        require_once __DIR__ . '/partial-navigation-attendance.php';
        hr3_partial_review_actual_attendance('time', 'hr3_partial_review_header');
        echo '</div></body></html>'; return true;
    }
    if ($requestPath === '/AtieraHotelAndRestaurant/employee/employee.php') {
        hr3_partial_review_actual_template('employee/employee.php', ['conn'=>$connection]); return true;
    }
    if ($requestPath === '/AtieraHotelAndRestaurant/employee/addemployee.php') {
        hr3_partial_review_actual_template('employee/addemployee.php', ['conn'=>$connection,'message'=>'','messageType'=>'','formData'=>[],'errors'=>[],
            'departments'=>$connection->query('SELECT * FROM departments'),'positions'=>$connection->query('SELECT * FROM positions'),
            'contracts'=>$connection->query('SELECT * FROM contract_types'),'statuses'=>$connection->query('SELECT * FROM employee_statuses')]); return true;
    }
    if ($requestPath === '/AtieraHotelAndRestaurant/user/userProfile.php') {
        $rows = [];
        foreach (['Alexandra Rivera','Michael Santos','Beatriz Cruz'] as $index=>$name) {
            [$first,$last] = explode(' ', $name, 2);
            $rows[] = ['user_id'=>'USER-'.($index+1),'username'=>strtolower($first).'.sample','email'=>strtolower($first).'@example.com','is_verified'=>1,'first_name'=>$first,'last_name'=>$last,'reference_image'=>'','phone'=>'09171234567','address'=>'Quezon City','timezone'=>'Asia/Manila','locale'=>'en_PH'];
        }
        hr3_partial_review_actual_template('user/userProfile.php', ['empConn'=>$connection,'shiftConn'=>$connection,'res'=>new Hr3PartialReviewResult($rows),'imageUploadError'=>'']); return true;
    }
    if ($requestPath === '/AtieraHotelAndRestaurant/user/changePassword.php') {
        hr3_partial_review_actual_template('user/changePassword.php', ['message'=>'','messageType'=>'']); return true;
    }
    if ($requestPath === '/AtieraHotelAndRestaurant/user/createUser.php') {
        hr3_partial_review_actual_template('user/createUser.php', ['conn'=>$connection,'empConn'=>$connection,'mainConn'=>$connection,'message'=>'','messageType'=>'']); return true;
    }
    if ($requestPath === '/AtieraHotelAndRestaurant/timesheet/employee_dashboard.php' || $requestPath === '/AtieraHotelAndRestaurant/timesheet/dashboard.php') {
        $employee = ['first_name'=>'Alexandra','employee_code'=>'HR3-0001','department_name'=>'HR3','position_name'=>'HR3 Administrator','contract_name'=>'Regular','hire_date'=>'2025-08-30','status'=>1];
        hr3_partial_review_actual_template('timesheet/employee_dashboard.php', ['employee'=>$employee,'totalAttendance'=>20,'presentThisMonth'=>18,'totalLeave'=>5,'totalClaims'=>3,'pendingLeave'=>1,'approvedLeave'=>3,'rejectedLeave'=>1,'chartLabels'=>['Oct 21','Oct 22','Oct 23'],'chartCounts'=>[1,1,1]]); return true;
    }
    return false;
}
