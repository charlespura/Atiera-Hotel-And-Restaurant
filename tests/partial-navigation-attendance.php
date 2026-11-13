<?php
/** Isolated presentation fragments: production HTML with sample values; no database/controller runs. */
function hr3_partial_review_actual_attendance(string $page, callable $renderAttendanceHeader): void
{
    $root = HR3_ROOT;
    require_once $root . '/bootstrap/paths.php';
    $source = file_get_contents(HR3_PUBLIC_ROOT . '/timeAndattendance/' . ($page === 'absence' ? 'absenceManagement.php' : 'time.php'));
    $between = static function (string $text, string $start, string $end): string {
        $offset = strpos($text, $start);
        if ($offset === false) throw new RuntimeException('Missing attendance fixture marker: ' . $start);
        $offset += strlen($start);
        $stop = strpos($text, $end, $offset);
        if ($stop === false) throw new RuntimeException('Missing attendance fixture marker: ' . $end);
        return substr($text, $offset, $stop - $offset);
    };
    $roles = 'Admin';
    $_SESSION['flash_message'] = null;
    $headerInclude = "<?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>";
    $navbarInclude = "<?php include __DIR__ . '/timenavbar.php'; ?>";
    if ($page === 'absence') {
        $fragment = $between($source, '<!-- Main -->', "</div>\n</div>\n\n<!-- Edit Modal -->");
        $employeeCount = 60; $scheduledToday = 42; $attendanceToday = 39; $hoursWorkedToday = 312.5;
        $inlineFlash = null; $absences = [];
    } else {
        $fragment = $between($source, '<!-- Main Content -->', '<!-- Attendance Dashboard -->');
        $stats = $between($source, '<!-- Dashboard Cards -->', '<!-- Manual Clock In/Out Form -->');
        $stats = preg_replace('~<\?php.*?\?>~s', '', $stats, 1);
        $manual = $between($source, '<!-- Manual Clock In/Out Form -->', '<!-- Attendance Records Table -->');
        $manual = preg_replace('~<\?php\s*\$empSql\s*=.*?\?>~s', '<?php foreach ($fixtureEmployees as $emp) { ?><option value="<?= htmlspecialchars($emp["employee_id"]) ?>"><?= htmlspecialchars($emp["name"]) ?></option><?php } ?>', $manual, 1);
        $fixtureEmployees = [
            ['employee_id'=>'employee-amanda', 'name'=>'Amanda Mitchell'],
            ['employee_id'=>'employee-angela', 'name'=>'Angela Adams'],
            ['employee_id'=>'employee-anna', 'name'=>'Anna Taylor'],
            ['employee_id'=>'employee-anthony', 'name'=>'Anthony Clark'],
            ['employee_id'=>'employee-long', 'name'=>'Alexandra Maria Santos de la Cruz Rivera'],
        ];
        $empCount = 60; $totalSched = 42; $totalAtt = 39; $totalHours = 312.5;
        $fragment .= $stats . $manual . '</div>';
    }
    $fragment = str_replace($headerInclude, '<?php $renderAttendanceHeader(); ?>', $fragment);
    $fragment = str_replace($navbarInclude, "<?php include HR3_PUBLIC_ROOT . '/timeAndattendance/timenavbar.php'; ?>", $fragment);
    eval('?>' . $fragment);
    if ($page !== 'absence') {
        preg_match('~\$\(\x27#employee-select\x27\)\.select2\(\{.*?\}\);~s', $source, $match);
        if (empty($match[0])) throw new RuntimeException('Missing production Select2 initializer.');
        echo '<script>jQuery(function(){' . $match[0] . '});</script>';
    }
}
