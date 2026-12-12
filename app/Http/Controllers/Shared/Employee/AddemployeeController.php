<?php

namespace App\Http\Controllers\Shared\Employee;

use App\Shared\Employee\EmployeeService;
use App\Shared\Employee\NewEmployeeService;
use App\Shared\User\UserAccounts;
use App\Support\Access;
use App\Support\Db;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Employee → Add employee (legacy shared/employee/addemployee.php; company-wide employee.edit): the new-employee form
 * with the legacy checks, and an optional sign-in account.
 */
final class AddemployeeController
{
    private const BASE = '/shared/employee/addemployee';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, NewEmployeeService $service, EmployeeService $staff, UserAccounts $accounts, Access $access): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($access->scope($user, 'employee.edit') === 'all', 403);
        if ($request->isMethod('post')) {
            $text = static fn (string $key, string $default = ''): string => is_scalar($v = $request->input($key, $default)) ? trim((string) $v) : '';
            $form = [];
            foreach (NewEmployeeService::FIELDS as $field) {
                $form[$field] = $text($field);
            }
            $form['salary_currency'] = strtoupper($text('salary_currency', 'PHP'));
            if ($errors = NewEmployeeService::validate($form)) {
                return redirect(self::BASE)->with('danger', 'Please correct the errors below.')->with('formErrors', $errors);
            }
            [$message, $type] = $service->create($user, $form, $request->filled('create_account'));

            return redirect(self::BASE)->with($type === 'success' ? 'success' : 'danger', $message)->with('saved', $type === 'success');
        }

        return Inertia::render('shared/employee/addemployee', [
            'departments' => Db::all('SELECT department_id, name FROM departments ORDER BY name'),
            'positions' => Db::all('SELECT position_id, title, department_id FROM positions ORDER BY title'),
            'contracts' => Db::all("SELECT contract_type_id, name FROM contract_types WHERE is_active = 1 AND name <> '' ORDER BY name"),
            'statuses' => $staff->statuses(),
            'canCreateAccount' => $accounts->creatorScope($user) !== null,
            'formErrors' => (array) $request->session()->get('formErrors', []),
            'saved' => (bool) $request->session()->get('saved', false),
        ]);
    }
}
