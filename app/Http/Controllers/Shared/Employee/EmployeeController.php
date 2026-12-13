<?php

namespace App\Http\Controllers\Shared\Employee;

use App\Shared\Employee\EmployeeService;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Me;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Employee → View Employees (legacy shared/employee/employee.php and delete-employee.php): the staff list in the
 * viewer's employee.view scope, searchable by name and filtered by department and position. Company-wide employee
 * editors delete one or several employees.
 */
final class EmployeeController
{
    private const BASE = '/shared/employee/employee';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, EmployeeService $staff, Access $access): Response
    {
        $user = $request->user();
        $scope = (string) $access->scope($user, 'employee.view');
        $me = Me::of($user);
        $departmentId = $scope === 'department' && ! empty($me['employee_id']) ? $staff->departmentOf((string) $me['employee_id']) : null;
        $query = static fn (string $key): string => is_string($v = $request->query($key)) ? $v : '';
        $msg = $query('msg');
        $legacyMessage = ['deleted' => ['success', 'Employee(s) deleted successfully'], 'error' => ['danger', 'Error deleting employee(s)'],
            'invalid' => ['danger', 'Invalid request - No employee selected']][$msg] ?? null;

        return Inertia::render('shared/employee/employee', [
            'employees' => $staff->search($scope, $departmentId, $query('search_name'), $query('department_id'), $query('position_id')),
            'filters' => ['search_name' => $query('search_name'), 'department_id' => $query('department_id'), 'position_id' => $query('position_id')],
            'departments' => Db::all('SELECT department_id, name FROM departments ORDER BY name'),
            'positions' => Db::all('SELECT position_id, title, department_id FROM positions ORDER BY title'),
            'scope' => $scope,
            'canDelete' => $access->scope($user, 'employee.edit') === 'all',
            'legacyMessage' => $legacyMessage,
        ]);
    }

    /** POST delete: one id or a comma-separated list (company-wide employee.edit). */
    public function delete(Request $request, Access $access, AuditTrail $audit): RedirectResponse
    {
        if ($access->scope($request->user(), 'employee.edit') !== 'all') {
            return redirect(self::BASE)->with('danger', 'You do not have permission to delete employees');
        }
        $raw = $request->input('ids', $request->input('id'));
        if (! is_string($raw)) {
            return redirect(self::BASE)->with('danger', 'No employee ID provided');
        }
        $ids = array_values(array_filter(array_map('trim', explode(',', $raw))));
        if (! $ids) {
            return redirect(self::BASE)->with('danger', 'No employees selected for deletion');
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        // Audit trail: keep the names, because the rows are about to be removed.
        $deleted = Db::all("SELECT employee_id, employee_code, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id IN ($marks)", $ids);
        try {
            $count = Db::exec("DELETE FROM employees WHERE employee_id IN ($marks)", $ids);
        } catch (QueryException $error) {
            Log::error('Deleting employees failed: '.$error->getMessage());

            return redirect(self::BASE)->with('danger', 'Error deleting employees: they still have linked records (attendance, payroll, accounts). Set them to Terminated instead.');
        }
        $audit->log('employee.employee.delete', ['employees' => $deleted], ['description' => 'Deleted '.$count.' employee(s): '.implode(', ', array_column($deleted, 'name'))]);

        return redirect(self::BASE)->with('success', $count.' employee(s) deleted successfully');
    }
}
