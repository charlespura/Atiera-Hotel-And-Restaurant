<?php

namespace App\Http\Controllers\Shared\Employee;

use App\Models\User;
use App\Shared\Employee\OrganizationService;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Employee → Position types (legacy shared/employee/position-type.php): company-wide employee.edit adds, changes and
 * deletes positions, each for one department or for all.
 */
final class PositionTypeController
{
    private const BASE = '/shared/employee/position-type';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, OrganizationService $organization, Access $access): Response|RedirectResponse
    {
        abort_unless($access->scope(User::signedIn($request), 'employee.edit') === 'all', 403);
        $departments = $organization->departmentNames();
        if ($request->isMethod('post')) {
            $text = static fn (string $key): string => is_string($v = $request->input($key)) ? $v : '';
            $departmentId = trim($text('department_id'));
            if ($request->hasAny(['add_position', 'edit_position']) && ! in_array($departmentId, array_column($departments, 'department_id'), true)) {
                return back()->withErrors(['department_id' => 'Select a valid department.']);
            }
            $hours = (float) $text('default_hours_per_week');
            if ($request->has('add_position')) {
                $organization->addPosition($text('code'), $text('title'), $text('grade'), $hours, $departmentId);
            } elseif ($request->has('edit_position')) {
                $organization->updatePosition($text('id'), $text('code'), $text('title'), $text('grade'), $hours, $departmentId);
            } elseif ($request->has('delete')) {
                $organization->deletePosition($text('delete'));
            }

            return redirect(self::BASE);
        }

        return Inertia::render('shared/employee/position-type', ['rows' => $organization->allPositions(), 'departments' => $departments]);
    }
}
