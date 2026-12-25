<?php

namespace App\Http\Controllers\Shared\Executive;

use App\Models\User;
use App\Shared\Approvals\ApprovalInbox;
use App\Shared\Executive\DashboardService;
use App\Support\Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Owner / GM dashboard (legacy shared/executive/dashboard.php; executive.dashboard.view, the route middleware): all
 * departments on one screen for a month, compared with the same days of the month before. View only.
 */
final class DashboardController
{
    public function legacy(Request $request): RedirectResponse
    {
        return redirect('/shared/executive/dashboard'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, DashboardService $dashboard, Access $access, ApprovalInbox $approvals): Response
    {
        [$month, $from, $to, $prevFrom, $prevTo] = $dashboard->period(is_string($m = $request->query('month')) ? $m : '');
        $first = CarbonImmutable::parse($from);
        $label = $first->format('F Y').($to < $first->endOfMonth()->format('Y-m-d') ? ' (to '.CarbonImmutable::parse($to)->format('M j').')' : '');

        return Inertia::render('shared/executive/dashboard', [
            'month' => $month,
            'maxMonth' => CarbonImmutable::today()->format('Y-m'),
            'periodLabel' => $label,
            'compareLabel' => CarbonImmutable::parse($prevFrom)->format('M j').'–'.CarbonImmutable::parse($prevTo)->format('M j'),
            'figures' => $dashboard->figures($from, $to, $prevFrom, $prevTo, $access->can(User::signedIn($request), 'security.alerts.receive')),
            'escalationDays' => $approvals->escalationDays(),
        ]);
    }
}
