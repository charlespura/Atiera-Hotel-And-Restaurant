<?php

namespace App\Http\Controllers\Hr3\Timesheet;

use App\Hr3\Timesheet\PayPeriodService;
use App\Hr3\Timesheet\TimesheetExportService;
use App\Hr3\Timesheet\TimesheetNotices;
use App\Hr3\Timesheet\TimesheetService;
use App\Hr3\Timesheet\TimesheetSync;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * HR3 Cut-off review (legacy app/Http/Controllers/Hr3/Timesheet/Timesheet15dayController.php). timesheet.approve,
 * department scope: the semi-monthly pay periods (1–15 and 16 to the end of the month) with their timesheet status.
 * ?period=YYYY-MM-DD (the first day) shows each employee's hours in that period. Approving or rejecting a period
 * decides every Pending timesheet in it that the approver may decide. ?view_pdf / ?download_pdf: the protected PDF of
 * the filtered period totals.
 */
final class Timesheet15dayController
{
    private const BASE = '/hr3/timesheet/timesheet15day';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(
        Request $request,
        PayPeriodService $payPeriods,
        TimesheetService $timesheets,
        TimesheetSync $sync,
        TimesheetNotices $notices,
        TimesheetExportService $exports,
        Access $access,
    ): Response|RedirectResponse|null {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        // Page access as legacy app/System/page-access.php: timesheet.approve at department scope or wider.
        $canEdit = in_array($access->scope($user, 'timesheet.approve'), ['department', 'all'], true);
        abort_unless($canEdit, 403);
        $scope = $timesheets->scope($user); // 'all', 'department' or 'own' (department without a department)
        $me = $access->for($user);

        $since = now()->format('Y-m-d H:i:s');
        try {
            $sync->sync($scope === 'own' ? ['user_id' => (string) $user->user_id] : []);
        } catch (Throwable $error) {
            Log::error('Timesheet sync failed: '.$error->getMessage());
        }
        $notices->waiting($since);

        $query = $request->query();
        $text = static fn (string $key): string => is_string($query[$key] ?? null) ? trim($query[$key]) : '';

        if ($request->isMethod('get') && ($request->has('view_pdf') || $request->has('download_pdf'))) {
            $legacy = $request->attributes->get('atiera.legacy_session');
            abort_unless(is_array($legacy) && $legacy['user_id'] === $user->user_id, 403, 'Sign in again before exporting this report.');
            $rows = $payPeriods->totals($scope, (string) $user->user_id, [
                'employee_name' => $text('employee_name'), 'department' => $text('department'), 'position' => $text('position'),
                'status' => $text('status'), 'start_date' => $text('start_date'), 'end_date' => $text('end_date'),
            ]);
            $exports->sendPdf('timesheet_report', '15-day timesheet report', PayPeriodService::reportHtml($rows), 'timesheet_report.pdf');

            return null;
        }

        // Approve / reject a whole period: every Pending timesheet of the period that this approver may decide.
        if ($request->isMethod('post')) {
            $action = (string) $request->input('timesheet_action', '');
            $date = static fn (string $value): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
            $periodStart = $date((string) $request->input('period_start_15', ''));
            $periodEnd = $date((string) $request->input('period_end_15', ''));
            $back = self::BASE.($request->input('back') === 'detail' && $periodStart !== '' ? '?period='.$periodStart : '');
            if (! $canEdit) {
                return redirect($back)->with('danger', 'You are not authorized to review timesheets.');
            }
            if (! in_array($action, ['Approved', 'Rejected'], true) || $periodStart === '' || $periodEnd === '') {
                return redirect($back)->with('danger', 'Invalid action or missing period range.');
            }
            [$type, $message] = $payPeriods->decidePeriod($user, $action, $periodStart, $periodEnd);

            return redirect($back)->with($type, $message);
        }

        $periods = $payPeriods->periods($user, $scope);

        // One period's employees (?period=).
        $detail = null;
        $detailRows = [];
        $viewStart = $text('period');
        if (preg_match('/^\d{4}-\d{2}-(01|16)$/', $viewStart) === 1 && checkdate((int) substr($viewStart, 5, 2), 1, (int) substr($viewStart, 0, 4))) {
            $viewEnd = str_ends_with($viewStart, '01') ? substr($viewStart, 0, 8).'15' : date('Y-m-t', (int) strtotime($viewStart));
            foreach ($periods as $period) {
                if ($period['period_start_15'] === $viewStart) {
                    $detail = $period;
                }
            }
            $detail ??= ['period_start_15' => $viewStart, 'period_end_15' => $viewEnd, 'statuses' => '', 'timesheets' => 0, 'people' => 0, 'pending' => 0, 'hours' => 0.0];
            $detailRows = $payPeriods->employeesIn($viewStart, $viewEnd, $scope, (string) $user->user_id, (string) ($me['department_id'] ?? ''));
        }

        $current = (int) date('j') <= 15 ? date('Y-m-01') : date('Y-m-16');
        $currentPeriod = null;
        foreach ($periods as $period) {
            if ($period['period_start_15'] === $current) {
                $currentPeriod = $period;
            }
        }

        return Inertia::render('hr3/timesheet/timesheet15day', [
            'scope' => $scope,
            'canEdit' => $canEdit,
            'periods' => array_map(fn (array $period): array => $this->period($period), $periods),
            'detail' => $detail ? $this->period($detail) : null,
            'detailRows' => $detailRows,
            'current' => [
                'start' => $current,
                'end' => (int) date('j') <= 15 ? date('Y-m-15') : date('Y-m-t'),
                'status' => $currentPeriod ? self::status($currentPeriod['statuses']) : null,
            ],
        ]);
    }

    /** One status when every timesheet in the period has it, otherwise "Mixed". */
    public static function status(string $statuses): string
    {
        $unique = array_values(array_unique(array_filter(array_map('trim', explode(',', $statuses)), static fn (string $s): bool => $s !== '')));

        return match (count($unique)) {
            0 => '',
            1 => $unique[0],
            default => 'Mixed',
        };
    }

    /** @param array<string, mixed> $period */
    private function period(array $period): array
    {
        return [
            'start' => (string) $period['period_start_15'],
            'end' => (string) $period['period_end_15'],
            'status' => self::status((string) $period['statuses']),
            'timesheets' => (int) $period['timesheets'],
            'people' => (int) $period['people'],
            'pending' => (int) $period['pending'],
            'hours' => (float) $period['hours'],
        ];
    }
}
