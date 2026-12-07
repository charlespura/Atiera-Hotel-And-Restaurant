<?php

/**
 * An older HR3 dashboard variant, kept as an address so bookmarks still work: the Dashboard
 * (timesheet/dashboard.php) shows every role its own view, so this page sends people there.
 */
require_once __DIR__ . '/../../bootstrap/app.php'; // sign-in and page access first: guests still go to the sign-in page
require_once APP_ROOT . '/app/Support/hr.php';
hr_redirect(app_url('/timesheet/dashboard.php'));
