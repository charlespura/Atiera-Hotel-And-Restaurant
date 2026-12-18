<?php

namespace App\Http\Controllers\Hr3\TimeAttendance;

use App\Exceptions\RuleViolation;
use App\Hr3\TimeAttendance\ExceptionService;
use App\Models\User;
use App\Support\Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ExceptionsController
{
    private const BASE = '/hr3/time-attendance/exceptions';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ExceptionService $service, Access $access): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $scope = $access->scope($user, 'attendance.view');
        abort_unless($scope !== null, 403);
        $approvalScope = $access->scope($user, 'attendance.correction.approve');
        $canDecide = in_array($approvalScope, ['department', 'all'], true);

        if ($request->isMethod('post')) {
            $data = $request->validate([
                'action' => ['required', 'in:recheck,explain,resolve'],
                'exception_id' => ['nullable', 'string', 'max:36'],
                'resolution' => ['nullable', 'string', 'max:40'],
                'note' => ['nullable', 'string', 'max:500'],
                'leave_type_id' => ['nullable', 'integer', 'min:1'],
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => ['nullable', 'date_format:Y-m-d'],
            ]);
            $back = self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : '');
            try {
                $message = match ((string) $data['action']) {
                    'recheck' => $canDecide
                        ? $service->recheck($data['from'] ?? null, $data['to'] ?? null, $user)
                        : throw new RuleViolation(__('Only attendance approvers run the check.')),
                    'explain' => $service->explain((string) ($data['exception_id'] ?? ''), (string) ($data['note'] ?? ''), $user),
                    'resolve' => $service->resolve(
                        (string) ($data['exception_id'] ?? ''),
                        (string) ($data['resolution'] ?? ''),
                        (string) ($data['note'] ?? ''),
                        (int) ($data['leave_type_id'] ?? 0),
                        $user,
                    ),
                    default => throw new RuleViolation(__('Choose a valid exception action.')),
                };

                return redirect($back)->with('success', $message);
            } catch (RuleViolation $exception) {
                return redirect($back)->withInput()->with('danger', $exception->getMessage());
            }
        }

        $defaultFrom = CarbonImmutable::today()->day <= 15
            ? CarbonImmutable::today()->subMonthNoOverflow()->day(16)->toDateString()
            : CarbonImmutable::today()->startOfMonth()->toDateString();
        $query = $request->validate([
            'status' => ['nullable', 'in:open,closed,all'],
            'type' => ['nullable', 'in:'.implode(',', array_keys(ExceptionService::TYPES))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'department' => ['nullable', 'string', 'max:36'],
            'q' => ['nullable', 'string', 'max:60'],
        ]);
        $filters = [
            'status' => (string) ($query['status'] ?? 'open'),
            'type' => (string) ($query['type'] ?? ''),
            'from' => (string) ($query['from'] ?? $defaultFrom),
            'to' => (string) ($query['to'] ?? now()->toDateString()),
            'department' => $scope === 'all' ? (string) ($query['department'] ?? '') : '',
            'q' => (string) ($query['q'] ?? ''),
        ];
        if ($canDecide) {
            $service->refreshIfStale($user);
        }
        $rows = $service->rows($filters, $user);
        $open = array_filter($rows, static fn (array $row): bool => in_array($row['status'], ['Open', 'Explained'], true));
        $actionable = array_filter($open, function (array $row) use ($access, $user, $approvalScope): bool {
            return $this->canDecide($row, $access, $user, $approvalScope);
        });
        $own = array_filter($open, static fn (array $row): bool => $row['employee_id'] === (string) ($access->for($user)['employee_id'] ?? '') && $row['owner'] === 'employee');
        $serious = array_filter($open, static fn (array $row): bool => $row['severity'] === 'serious');

        return Inertia::render('hr3/time-attendance/exceptions', [
            'exceptions' => $rows,
            'filters' => $filters,
            'scope' => $scope,
            'currentEmployeeId' => (string) ($access->for($user)['employee_id'] ?? ''),
            'canDecide' => $canDecide,
            'canEnterForOthers' => $approvalScope === 'all',
            'actionableIds' => array_values(array_map(static fn (array $row): string => (string) $row['exception_id'], $actionable)),
            'actionableCount' => count($actionable),
            'ownCount' => count($own),
            'seriousCount' => count($serious),
            'closedCount' => count($rows) - count($open),
            'departments' => $scope === 'all' ? $service->departments($user) : [],
            'leaveTypes' => $canDecide ? $service->leaveTypes() : [],
            'types' => ExceptionService::TYPES,
            'resolutions' => $this->allResolutions(),
        ]);
    }

    /** @param array<string, mixed> $row */
    private function canDecide(array $row, Access $access, User $user, ?string $scope): bool
    {
        return in_array($scope, ['department', 'all'], true)
            && ($row['owner'] !== 'hr' || $scope === 'all')
            && $row['employee_id'] !== (string) ($access->for($user)['employee_id'] ?? '')
            && $access->can($user, 'attendance.correction.approve', [
                'employee_id' => $row['employee_id'],
                'department_id' => $row['department_id'],
            ]);
    }

    /** @return array<string, array<string, string>> */
    private function allResolutions(): array
    {
        return [
            'absent' => ['unexcused' => 'Unexcused (deduct)', 'excused' => 'Excused', 'covered_by_leave' => 'Cover with leave'],
            'missing_clock_out' => ['confirmed' => 'Keep with no clock-out', 'dismissed' => 'Dismiss (false alarm)'],
            'early_out' => ['confirmed' => 'Confirm (it is deducted)', 'dismissed' => 'Dismiss (false alarm)'],
            'unapproved_overtime' => ['overtime_approved' => 'Approve overtime', 'not_paid' => 'Not paid', 'dismissed' => 'Dismiss (false alarm)'],
            'worked_on_leave' => ['confirmed' => 'Checked', 'dismissed' => 'Dismiss (false alarm)'],
            'weak_face_match' => ['confirmed' => 'It is them', 'not_them' => 'Not them: follow up', 'dismissed' => 'Dismiss (false alarm)'],
            'late_pattern' => ['coached' => 'Talked with them', 'notice_to_explain' => 'Notice to Explain sent', 'dismissed' => 'Dismiss (false alarm)'],
            'absence_pattern' => ['coached' => 'Talked with them', 'notice_to_explain' => 'Notice to Explain sent', 'dismissed' => 'Dismiss (false alarm)'],
        ];
    }
}
