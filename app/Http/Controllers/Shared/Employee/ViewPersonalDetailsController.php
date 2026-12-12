<?php

namespace App\Http\Controllers\Shared\Employee;

use App\Shared\Employee\EmployeeService;
use App\Support\Access;
use App\Support\Db;
use App\Support\Target;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Employee → Employee details (legacy shared/employee/view-personal-details.php?id= and update-employee.php): one
 * employee's record. Company-wide employee.edit changes it; others who may view the employee get a read-only page
 * (the salary only with employee.sensitive.view).
 */
final class ViewPersonalDetailsController
{
    private const BASE = '/shared/employee/view-personal-details';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, EmployeeService $staff, Access $access): Response|RedirectResponse
    {
        $user = $request->user();
        $canEdit = $access->scope($user, 'employee.edit') === 'all';
        $id = is_string($v = $request->input('id', $request->input('employee_id'))) ? trim($v) : '';
        abort_if($id === '', 404, 'Invalid Employee ID');
        $employee = $staff->find($id);
        abort_unless($employee, 404, 'Employee not found.');
        abort_unless($access->can($user, 'employee.view', Target::of($employee)), 403, 'You do not have permission to view this employee.');

        if ($request->isMethod('post')) {
            abort_unless($canEdit, 403, 'You do not have permission to edit employee records.');
            $form = [];
            foreach (EmployeeService::EDIT_FIELDS as $field) {
                $value = $request->input($field);
                $form[$field] = is_scalar($value) ? (string) $value : null;
            }
            foreach (['dob', 'hire_date', 'end_date'] as $date) {
                $form[$date] = empty($form[$date]) ? null : $form[$date]; // empty dates are stored as NULL
            }
            [$message, $type] = $staff->update($id, $form);

            return redirect(self::BASE.'?'.http_build_query(['id' => $id]))->with($type === 'success' ? 'success' : 'danger', $message);
        }

        $sensitive = $canEdit || $access->can($user, 'employee.sensitive.view', Target::of($employee));

        return Inertia::render('shared/employee/view-personal-details', [
            'employee' => $sensitive ? $employee : array_diff_key($employee, ['salary_amount' => 1, 'salary_currency' => 1]),
            'canEdit' => $canEdit,
            'showSalary' => $sensitive,
            'departments' => Db::all('SELECT department_id, name FROM departments ORDER BY name'),
            'positions' => Db::all('SELECT position_id, title, department_id FROM positions ORDER BY title'),
            'contracts' => $staff->contractTypesFor($employee['contract_type_id'] ?? null),
            'statuses' => $staff->statuses(),
        ]);
    }
}
