<?php

namespace App\Http\Controllers\Hr3\TimeAttendance;

use App\Exceptions\RuleViolation;
use App\Hr3\TimeAttendance\CorrectionService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CorrectionsController
{
    private const BASE = '/hr3/time-attendance/corrections';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function days(Request $request, CorrectionService $service, Access $access): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $employeeId = $request->query('employee_id', $request->query('employee', (string) ($access->for($user)['employee_id'] ?? '')));
        $scope = $access->scope($user, 'attendance.correction.approve');
        abort_unless($employeeId === (string) ($access->for($user)['employee_id'] ?? '') || $scope === 'all', 403);

        return response()->json(['days' => $service->days((string) $employeeId, $scope === 'all')]);
    }

    public function index(Request $request, CorrectionService $service, Access $access): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $employeeId = (string) ($access->for($user)['employee_id'] ?? '');
        $scope = $access->scope($user, 'attendance.correction.approve');
        $canApprove = $scope !== null;
        $canFile = $access->scope($user, 'attendance.correction.request') !== null;
        abort_unless($canApprove || $canFile, 403);

        if ($request->isMethod('post')) {
            $data = $request->validate([
                'action' => ['required', 'in:file,approve,reject,cancel'],
                'correction_id' => ['nullable', 'string', 'max:36'],
                'employee_id' => ['nullable', 'string', 'max:36'],
                'work_date' => ['nullable', 'date_format:Y-m-d'],
                'clock_in' => ['nullable', 'string', 'max:25'],
                'clock_out' => ['nullable', 'string', 'max:25'],
                'reason_type' => ['nullable', 'string', 'max:30'],
                'reason' => ['nullable', 'string', 'max:500'],
                'exception_id' => ['nullable', 'string', 'max:36'],
                'note' => ['nullable', 'string', 'max:500'],
            ]);
            $back = self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : '');
            try {
                $message = match ((string) $data['action']) {
                    'file' => $service->file($data, $user),
                    'approve', 'reject' => $service->decide((string) ($data['correction_id'] ?? ''), (string) $data['action'], (string) ($data['note'] ?? ''), $user),
                    'cancel' => $service->cancel((string) ($data['correction_id'] ?? ''), $user),
                    default => throw new RuleViolation(__('Choose a valid correction action.')),
                };

                return redirect($back)->with('success', $message);
            } catch (RuleViolation $exception) {
                return redirect($back)->withInput()->with('danger', $exception->getMessage());
            }
        }

        $defaultTarget = $scope === 'all' ? '' : $employeeId;
        $targetId = (string) $request->query('employee_id', $request->query('employee', $defaultTarget));
        $isHrEntry = $scope === 'all' && $targetId !== $employeeId;
        $date = (string) $request->query('date', '');
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.implode(',', CorrectionService::STATUSES)],
            'source' => ['nullable', 'in:'.implode(',', CorrectionService::SOURCES)],
        ]);
        $historyFilters = [
            'from' => (string) ($filters['from'] ?? now()->subDays(30)->toDateString()),
            'to' => (string) ($filters['to'] ?? now()->toDateString()),
            'q' => (string) ($filters['q'] ?? ''),
            'status' => (string) ($filters['status'] ?? ''),
            'source' => (string) ($filters['source'] ?? ''),
        ];

        return Inertia::render('hr3/time-attendance/corrections', [
            'currentEmployeeId' => $employeeId,
            'selectedEmployeeId' => $targetId,
            'selectedDate' => $date,
            'exceptionId' => (string) $request->query('exception', ''),
            'canApprove' => $canApprove,
            'canFile' => $canFile,
            'canEnterForOthers' => $scope === 'all',
            'hrEntry' => $isHrEntry,
            'employeeOptions' => $scope === 'all' ? $service->employeesFor($user) : [],
            'days' => $targetId !== '' ? $service->days($targetId, $isHrEntry) : [],
            'mine' => $employeeId !== '' ? $service->mine($employeeId) : [],
            'queue' => $canApprove ? $service->queue($user) : [],
            'history' => $canApprove ? $service->history($historyFilters, $user) : [],
            'filters' => $historyFilters,
            'reasons' => CorrectionService::REASONS,
        ]);
    }
}
