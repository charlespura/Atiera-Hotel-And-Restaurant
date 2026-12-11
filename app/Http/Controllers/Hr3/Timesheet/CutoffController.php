<?php

namespace App\Http\Controllers\Hr3\Timesheet;

use App\Hr3\Timesheet\CutoffService;
use App\Hr3\Timesheet\TimeRules;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR3 → HR4 hand-off (legacy app/Http/Controllers/Hr3/Timesheet/CutoffController.php): the cut-off checklist and
 * closing. The rules are in App\Hr3\Timesheet\CutoffService.
 *   Managers (timesheet.approve, department) see their department's open items so they can clear them.
 *   HR (timesheet.approve, everyone) closes the period once it has ended; its HR3 records are then final and
 *   payroll is told. Payroll officers (payroll.run) see the status.
 */
final class CutoffController
{
    private const BASE = '/hr3/timesheet/cutoff';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, CutoffService $cutoffs, Access $access): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $canClear = in_array($access->scope($user, 'timesheet.approve'), ['department', 'all'], true);
        $canPayroll = $access->scope($user, 'payroll.run') !== null;
        abort_unless($canClear || $canPayroll, 403);

        $hr = $access->scope($user, 'timesheet.approve') === 'all';
        $seesAll = $hr || $canPayroll;
        $periods = $cutoffs->periods(8);
        $date = static fn (mixed $value): ?string => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
            && strtotime($value) !== false ? $value : null;
        $pick = $date($request->query('start'));
        [$start, $end] = $pick ? TimeRules::halfMonth($pick) : $periods[1]; // the last finished period by default
        $requested = $request->query('department');
        $departmentId = $seesAll
            ? (is_string($requested) && $requested !== '' ? $requested : null)
            : (string) ($access->for($user)['department_id'] ?? '');

        if ($request->isMethod('post')) {
            $action = trim((string) $request->input('action', ''));
            [$postStart, $postEnd] = TimeRules::halfMonth($date($request->input('start')) ?? $start);
            $flash = null;
            if ($action === 'refresh') {
                abort_unless($canClear, 403);
                $cutoffs->refresh($postStart, $postEnd);
                $flash = ['success', 'Checked again: absences, timesheets and attendance exceptions are up to date.'];
            } elseif ($action === 'close') {
                $done = $cutoffs->close($user, $postStart, $postEnd, (string) $request->input('override', ''));
                $flash = [$done['ok'] ? 'success' : 'danger', $done['message']];
            } elseif ($action === 'reopen') {
                $done = $cutoffs->reopen($user, $postStart, $postEnd, (string) $request->input('reason', ''));
                $flash = [$done['ok'] ? 'success' : 'danger', $done['message']];
            }
            $query = array_filter(['start' => $postStart, 'department' => $seesAll ? trim((string) $request->input('department', '')) : '']);
            $redirect = redirect(self::BASE.'?'.http_build_query($query));

            return $flash ? $redirect->with($flash[0], $flash[1]) : $redirect;
        }

        $cutoff = $cutoffs->get($start, $end);
        $closed = $cutoff && $cutoff['status'] === 'Closed';
        $checklist = $cutoffs->checklist($start, $end, $departmentId ?: null);
        $today = now()->toDateString();
        $payroll = $cutoffs->payrollFor($start, $end);

        return Inertia::render('hr3/timesheet/cutoff', [
            'periods' => array_map(function (array $period) use ($cutoffs, $today): array {
                [$s, $e] = $period;
                $row = $cutoffs->get($s, $e);

                return [
                    'start' => $s,
                    'label' => CutoffService::label($s, $e).', '.substr($s, 0, 4),
                    'state' => $row && $row['status'] === 'Closed' ? 'closed'
                        : ($cutoffs->payrollApproved($s, $e) ? 'final (payroll approved)' : ($e >= $today ? 'in progress' : 'open')),
                ];
            }, $periods),
            'departments' => $seesAll ? $cutoffs->departments() : [],
            'departmentId' => $departmentId ?: null,
            'start' => $start,
            'end' => $end,
            'label' => CutoffService::label($start, $end),
            'year' => substr($start, 0, 4),
            'cutoff' => $cutoff ? [
                'status' => (string) $cutoff['status'],
                'closed_by' => $cutoff['closed_by_name'] ?? null,
                'closed_at' => self::datetime($cutoff['closed_at'] ?? null),
                'override_reason' => $cutoff['override_reason'] ?? null,
                'reopened_by' => $cutoff['reopened_by_name'] ?? null,
                'reopened_at' => self::datetime($cutoff['reopened_at'] ?? null),
                'reopen_reason' => $cutoff['reopen_reason'] ?? null,
            ] : null,
            'closed' => $closed,
            'checklist' => array_values(array_map(static function (array $item) use ($start, $end): array {
                if ($item['link'] === '/hr3/time-attendance/exceptions.php') {
                    $item['link'] .= '?'.http_build_query(['from' => $start, 'to' => $end]);
                }

                return $item;
            }, $checklist)),
            'blocking' => CutoffService::blocking($checklist),
            'ended' => $end < $today,
            'closableFrom' => CutoffService::date(CutoffService::dayAfter($end)),
            'closableFromShort' => CutoffService::date(CutoffService::dayAfter($end), 'M j'),
            'payroll' => $payroll,
            'payrollFinal' => $payroll !== null && in_array($payroll['status'], ['Approved', 'Released'], true),
            'hr' => $hr,
            'canRefresh' => $canClear,
        ]);
    }

    private static function datetime(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? CutoffService::date($value, 'M j, Y g:i A') : null;
    }
}
