<?php

namespace App\Http\Controllers\Shared\Employee;

use App\Models\User;
use App\Shared\Employee\OrganizationService;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Employee → Department types (legacy shared/employee/department-type.php): company-wide employee.edit adds, changes and deletes departments. */
final class DepartmentTypeController
{
    private const BASE = '/shared/employee/department-type';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, OrganizationService $organization, Access $access): Response|RedirectResponse
    {
        abort_unless($access->scope(User::signedIn($request), 'employee.edit') === 'all', 403);
        $text = static fn (string $key): string => is_string($v = $request->input($key)) ? $v : '';
        if ($request->isMethod('post')) {
            if ($request->has('add_department')) {
                $organization->addDepartment($text('code'), $text('name'), $text('description'));
            } elseif ($request->has('edit_department')) {
                $organization->updateDepartment($text('id'), $text('code'), $text('name'), $text('description'));
            } elseif ($request->has('delete')) {
                $organization->deleteDepartment($text('delete'));
            }

            return redirect(self::BASE);
        }

        return Inertia::render('shared/employee/department-type', ['rows' => $organization->allDepartments()]);
    }
}
