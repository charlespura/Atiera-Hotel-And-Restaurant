<?php

namespace App\Http\Controllers\Hr4\Analytics;

use App\Hr4\Analytics\OverviewService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HR analytics overview (legacy hr4/analytics/overview.php): managers see their department, HR admins everything. */
final class OverviewController
{
    private const BASE = '/hr4/analytics/overview';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, OverviewService $overview, Access $access): Response
    {
        $user = User::signedIn($request);
        $deptOnly = $access->scope($user, 'analytics.view') !== 'all';
        $days = in_array((int) $request->query('days'), OverviewService::PERIODS, true) ? (int) $request->query('days') : 90;
        $figures = $overview->figures($deptOnly, (string) ($access->for($user)['department_id'] ?? ''), $days);
        $charts = OverviewService::charts($figures);
        $figures['applications'] = array_sum($figures['stageCounts']);
        unset($figures['byDept'], $figures['stageCounts'], $figures['payroll']);

        return Inertia::render('hr4/analytics/overview', [
            'days' => $days,
            'deptOnly' => $deptOnly,
            'figures' => $figures,
            'charts' => $charts,
        ]);
    }
}
