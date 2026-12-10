<?php

namespace App\Http\Controllers\Hr2\Competency;

use App\Hr2\Competency\AssessmentService;
use App\Support\Access;
use App\Support\Db;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AssessmentsController
{
    public function index(Request $request, AssessmentService $assessments, Access $access): Response|RedirectResponse
    {
        $user = $request->user();
        $me = Me::of($user);
        $employeeId = $request->string('employee')->trim()->toString() ?: (string) $me['employee_id'];
        $employee = Db::one("SELECT e.employee_id, e.user_id, e.position_id, e.department_id,
            CONCAT(e.first_name, ' ', e.last_name) AS full_name, d.name AS department_name, p.title AS position_title
            FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
            LEFT JOIN positions p ON p.position_id = e.position_id WHERE e.employee_id = ?", [$employeeId]);
        abort_unless($employee && $access->can($user, 'competency.assess', $employee), 403);
        $scope = $access->scope($user, 'competency.assess');
        $assessorType = $employeeId === $me['employee_id'] ? 'Self' : ($scope === 'all' ? 'HR' : 'Manager');
        if ($request->isMethod('post')) {
            $request->validate(['level' => ['nullable', 'array'], 'notes' => ['nullable', 'string']]);
            $saved = $assessments->rate($employeeId, $employee, $me, $assessorType,
                $request->input('level', []), $request->string('notes')->trim()->toString());

            return redirect('/hr2/competency/assessments?employee='.rawurlencode($employeeId))
                ->with($saved ? 'success' : 'warning', $saved ? "$saved rating(s) saved as a $assessorType assessment." : 'Choose at least one rating.');
        }
        [$where, $params] = $access->scopeWhere($user, 'competency.assess', 'e');
        $employees = $scope === 'own' ? [] : Db::all("SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS full_name,
            d.name AS department_name FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
            WHERE $where AND e.status IN (1, 2) ORDER BY e.first_name, e.last_name", $params);

        return Inertia::render('hr2/competency/assessments', [
            'employee' => $employee, 'employees' => $employees, 'assessorType' => $assessorType,
            'rows' => $assessments->competenciesFor($employee['position_id']), 'latest' => $assessments->latest($employeeId),
            'showGapReport' => in_array($scope, ['department', 'all'], true),
            'gapReport' => in_array($scope, ['department', 'all'], true) ? $assessments->gapReport($user) : [],
            'scope' => $scope,
        ]);
    }
}
