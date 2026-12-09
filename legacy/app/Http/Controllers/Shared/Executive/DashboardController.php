<?php

/**
 * Owner / GM dashboard: all ten departments on one screen (figures from app/Shared/Executive/executive.php).
 * View only. For the General Manager, Admin and Super Admin (executive.dashboard.view).
 * The month filter scopes the tiles; a running month counts up to today and is compared with the same
 * days of the month before. The two charts show the 30 days up to the end of the chosen period (up to yesterday in a running month).
 * (/shared/executive/dashboard.php through public/router.php, which signs the user in first.)
 * The figures are in app/Shared/Executive/DashboardService.php; the page is resources/views/shared/executive/dashboard.php.
 */

use Atiera\Shared\Executive\DashboardService;

hr_require('executive.dashboard.view');

$dashboard = new DashboardService();
[$month, $from, $to, $prevFrom, $prevTo] = $dashboard->period(hr_get('month'));
[
    'rooms' => $rooms, 'roomsBefore' => $roomsBefore, 'revenue' => $revenue, 'revenueBefore' => $revenueBefore,
    'restaurant' => $restaurant, 'restaurantBefore' => $restaurantBefore, 'labor' => $labor, 'laborPct' => $laborPct,
    'today' => $today, 'money' => $money, 'logistics' => $logistics, 'waiting' => $waiting, 'waitingTotal' => $waitingTotal,
    'highSecurityAlerts' => $highSecurityAlerts, 'trend' => $trend,
] = $dashboard->figures($from, $to, $prevFrom, $prevTo, hr_can('security.alerts.receive'));
$periodLabel = date('F Y', strtotime($from)) . ($to < date('Y-m-t', strtotime($from)) ? ' (to ' . hr_date($to, 'M j') . ')' : '');
$tile = static function (string $label, string $value, string $note, ?string $link = null): string {
    return '<div class="hr-stat"><div class="hr-stat-label">' . hr_e($label) . '</div><div class="hr-stat-value">' . hr_e($value) . '</div>'
        . '<div class="hr-stat-note">' . hr_e($note) . ($link ? ' · <a class="hr-link" href="' . hr_e(app_url($link)) . '">Open</a>' : '') . '</div></div>';
};
$pct = static fn (?float $v): string => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.') . '%';

require APP_ROOT . '/resources/views/shared/executive/dashboard.php';
