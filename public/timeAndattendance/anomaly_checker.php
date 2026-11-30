<?php
/**
 * The old anomaly check was replaced by the attendance exception check (app/Support/hr3_exceptions.php), which
 * runs at clock-out, every night (tools/cron/attendance_exceptions.php) and from Attendance → Exceptions
 * ("Check again"). This address only sends people to that page.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
header('Location: ' . hr3_url('/timeAndattendance/exceptions.php'), true, 303);
exit;
