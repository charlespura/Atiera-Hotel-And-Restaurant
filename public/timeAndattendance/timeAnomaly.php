<?php

/**
 * The old Attendance Anomaly page was replaced by Attendance → Exceptions (public/timeAndattendance/exceptions.php),
 * which compares attendance with the schedule and sends each item to the person who acts on it.
 * Old links and bookmarks land there.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
header('Location: ' . app_url('/timeAndattendance/exceptions.php'), true, 301);
exit;
