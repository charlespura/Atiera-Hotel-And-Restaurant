<?php

/**
 * Live Office: a 3D floor of all ten departments where every employee is a small person acting out
 * their work. Real actions come from the audit trail (LIVE), people stand in the room of the page they
 * have open (VIEWING, app/Support/presence.php), sample workflows fill the floor when it is quiet
 * (DEMO, can be switched off). Story mode follows one process across departments with captions. Scene: public/assets/js/live-office.js, data:
 * app/Support/live_office.php through executive/liveOfficeFeed.php.
 * For the General Manager, Admin and Super Admin (executive.dashboard.view). View only.
 *
 * Layout: the floor card (toolbar, 3D stage, department legend) and the activity panel beside it.
 * Colors come from the theme tokens in assets/css/theme.css, so light and dark mode follow the app.
 * (public/executive/liveOffice.php, which signs the user in first.) The page is resources/views/executive/live-office.php.
 */
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/live_office.php';
hr_require('executive.dashboard.view');

$loConfig = [
    'feed' => app_url('/executive/liveOfficeFeed.php'),
    'zones' => lo_zones(),
];
$loScript = APP_PUBLIC_ROOT . '/assets/js/live-office.js';
/** Small stroke icon (Lucide shapes) drawn inline, so the page does not wait for the icon script. */
$loIcon = static fn (string $paths): string => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths . '</svg>';

require APP_ROOT . '/resources/views/executive/live-office.php';
