<?php

/**
 * HR analytics overview (/hr4/analytics/overview.php through public/router.php, which signs the user in first): managers see their
 * department, HR admins everything. The figures come from app/Hr4/Analytics/OverviewService.php; the page is
 * resources/views/hr4/analytics/overview.php.
 */

use Atiera\Hr4\Analytics\OverviewService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('analytics.view');

// Managers see their department; HR admins see everything.
$deptOnly = hr_scope('analytics.view') !== 'all';
$days = in_array((int) hr_get('days'), OverviewService::PERIODS, true) ? (int) hr_get('days') : 90;

$figures = (new OverviewService())->figures($deptOnly, $_SESSION['department_id'] ?? '', $days);
[
    'headcount' => $headcount,
    'newHires' => $newHires,
    'separated' => $separated,
    'turnover' => $turnover,
    'openPostings' => $openPostings,
    'stageCounts' => $stageCounts,
    'timeToHire' => $timeToHire,
    'acceptance' => $acceptance,
    'attendance30' => $attendance30,
    'anomalies30' => $anomalies30,
    'late30' => $late30,
    'leave30' => $leave30,
    'completion' => $completion,
    'mandatoryGap' => $mandatoryGap,
    'payroll' => $payroll,
] = $figures;
$charts = OverviewService::charts($figures);
$stat = static function (string $label, $value, string $note = ''): string {
    return '<div class="hr-stat"><div class="hr-stat-label">' . hr_e($label) . '</div><div class="hr-stat-value">' . hr_e($value) . '</div>'
        . ($note !== '' ? '<div class="hr-stat-note">' . hr_e($note) . '</div>' : '') . '</div>';
};
$dataTable = static function (array $chart): string {
    $rows = '';
    foreach ($chart['labels'] as $i => $label) {
        $rows .= '<tr><td>' . hr_e($label) . '</td><td class="hr-num">' . hr_e(number_format($chart['values'][$i], $chart['unit'] === 'PHP gross' ? 2 : 0)) . '</td></tr>';
    }
    return '<details class="hr-chart-data"><summary>Show data</summary><table class="ui-table"><thead><tr><th>Label</th><th class="hr-num">' . hr_e($chart['unit']) . '</th></tr></thead><tbody>'
        . ($rows ?: '<tr><td colspan="2" class="hr-empty">No data</td></tr>') . '</tbody></table></details>';
};

require APP_ROOT . '/resources/views/hr4/analytics/overview.php';
