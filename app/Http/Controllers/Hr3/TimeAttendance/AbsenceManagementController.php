<?php

namespace App\Http\Controllers\Hr3\TimeAttendance;

use App\Exceptions\RuleViolation;
use App\Hr3\TimeAttendance\AbsenceService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AbsenceManagementController
{
    private const BASE = '/hr3/time-attendance/absence-management';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, AbsenceService $absences, Access $access): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $viewScope = $access->scope($user, 'attendance.view');
        abort_unless($viewScope !== null, 403);
        $manageScope = $access->scope($user, 'attendance.correction.approve');
        $canManage = $manageScope === 'all';
        $canDetect = in_array($manageScope, ['department', 'all'], true);

        if ($request->isMethod('post')) {
            $validated = $request->validate([
                'action' => ['required', 'in:decide,create,detect'],
                'absence_id' => ['nullable', 'string', 'max:36'],
                'decision' => ['nullable', 'in:unexcused,excused,leave'],
                'leave_type_id' => ['nullable', 'integer', 'min:1'],
                'reason' => ['nullable', 'string', 'max:500'],
                'employee_id' => ['nullable', 'string', 'max:36'],
                'absence_date' => ['nullable', 'date_format:Y-m-d'],
                'start_date' => ['nullable', 'date_format:Y-m-d'],
                'end_date' => ['nullable', 'date_format:Y-m-d'],
            ]);
            $back = $this->backUrl($request);
            try {
                if ($validated['action'] === 'decide') {
                    abort_unless($canManage, 403);
                    $decisionData = $request->validate([
                        'absence_id' => ['required', 'string', 'max:36'],
                        'decision' => ['required', 'in:unexcused,excused,leave'],
                    ]);
                    $message = $absences->decide(
                        $decisionData['absence_id'],
                        $decisionData['decision'],
                        (string) ($validated['reason'] ?? ''),
                        (int) ($validated['leave_type_id'] ?? 0),
                        $user,
                    );

                    return redirect($back)->with('success', $message);
                }
                if ($validated['action'] === 'create') {
                    abort_unless($canManage, 403);
                    $recordData = $request->validate([
                        'employee_id' => ['required', 'string', 'max:36'],
                        'absence_date' => ['required', 'date_format:Y-m-d'],
                        'reason' => ['nullable', 'string', 'max:1000'],
                    ]);
                    $absences->record(
                        $recordData['employee_id'],
                        $recordData['absence_date'],
                        (string) ($validated['reason'] ?? ''),
                        $user,
                    );

                    return redirect($back)->with('success', 'Absence recorded (unexcused until it is excused or covered by leave).');
                }

                abort_unless($canDetect, 403);
                $detectionData = $request->validate([
                    'start_date' => ['required', 'date_format:Y-m-d'],
                    'end_date' => ['required', 'date_format:Y-m-d'],
                ]);
                $result = $absences->detect($user, $detectionData['start_date'], $detectionData['end_date']);

                return redirect($back)->with('success', $result['count'] > 0
                    ? "Absence detection completed: {$result['count']} absences found."
                    : 'Absence detection completed. No new absences found.');
            } catch (RuleViolation $exception) {
                return redirect($back)->withInput()->with('danger', $exception->getMessage());
            }
        }

        $query = $request->validate([
            'employee_id' => ['nullable', 'string', 'max:60'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', 'in:'.implode(',', AbsenceService::STATUSES)],
            'absence_type' => ['nullable', 'in:'.implode(',', array_keys(AbsenceService::TYPES))],
            'auto_detected' => ['nullable', 'in:0,1'],
            'decide' => ['nullable', 'string', 'max:36'],
            'new' => ['nullable', 'in:1'],
        ]);
        $filters = [];
        foreach (AbsenceService::FILTERS as $key) {
            $filters[$key] = (string) ($query[$key] ?? '');
        }
        $rows = $absences->records($filters, $user);
        $deciding = $canManage && ! empty($query['decide'])
            ? $absences->forDecision($query['decide'], $user)
            : null;
        $creating = $canManage && ! empty($query['new']);
        $leaveTypes = $deciding ? $absences->leaveTypes() : [];
        $employeeOptions = $creating ? $absences->employeeOptions() : [];
        $stats = $absences->today($user);

        return Inertia::render('hr3/time-attendance/absence-management', [
            'absences' => $rows,
            'scope' => $viewScope,
            'currentEmployeeId' => (string) ($access->for($user)['employee_id'] ?? ''),
            'canDetect' => $canDetect,
            'canManage' => $canManage,
            'deciding' => $deciding,
            'creating' => $creating,
            'leaveTypes' => $leaveTypes,
            'employeeOptions' => $employeeOptions,
            'filters' => $filters,
            'statuses' => AbsenceService::STATUSES,
            'types' => AbsenceService::TYPES,
            'stats' => $stats,
        ]);
    }

    private function backUrl(Request $request): string
    {
        $query = array_intersect_key($request->query(), array_flip([...AbsenceService::FILTERS, 'decide', 'new']));

        return self::BASE.($query !== [] ? '?'.http_build_query($query) : '');
    }
}
