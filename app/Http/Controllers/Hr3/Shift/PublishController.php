<?php

namespace App\Http\Controllers\Hr3\Shift;

use App\Hr3\Shift\RosterService;
use App\Models\User;
use App\Support\Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PublishController
{
    private const BASE = '/hr3/shift/publish';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, RosterService $roster, Access $access): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $scope = $access->scope($user, 'schedule.manage');
        abort_unless(in_array($scope, ['department', 'all'], true), 403, 'You do not manage schedules.');

        if ($request->isMethod('post')) {
            $validated = $request->validate([
                'action' => ['required', 'in:publish'],
                'department' => ['required', 'string', 'max:36'],
                'week' => ['required', 'date_format:Y-m-d'],
            ]);
            $departmentId = (string) $validated['department'];
            $monday = RosterService::monday((string) $validated['week']);
            $result = $roster->publishWeek($user, $departmentId, $monday);
            $query = http_build_query(['department' => $departmentId, 'week' => $monday]);

            return redirect(self::BASE.'?'.$query)->with($result['ok'] ? 'success' : 'danger', $result['message']);
        }

        $request->validate([
            'department' => ['nullable', 'string', 'max:36'],
            'week' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $departments = $roster->departments($scope === 'department', (string) ($access->for($user)['department_id'] ?? ''));
        $departmentIds = array_column($departments, 'department_id');
        $requestedDepartment = $request->string('department')->trim()->toString();
        $departmentId = $scope === 'all'
            ? (in_array($requestedDepartment, $departmentIds, true) ? $requestedDepartment : (string) ($departmentIds[0] ?? ''))
            : (string) ($access->for($user)['department_id'] ?? '');
        abort_unless($departmentId !== '', 403, 'Your account is not assigned to a department.');

        $defaultWeek = CarbonImmutable::today()->startOfWeek()->addWeek()->toDateString();
        $monday = RosterService::monday($request->string('week')->toString() ?: $defaultWeek);
        $overview = $roster->publicationOverview($user, $departmentId, $monday);

        return Inertia::render('hr3/shift/publish', [
            'allDepartments' => $scope === 'all',
            'csrfToken' => $request->session()->token(),
            'departments' => $departments,
            'overview' => $overview,
        ]);
    }
}
