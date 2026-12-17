<?php

namespace App\Http\Controllers\Hr3\Shift;

use App\Hr3\Shift\AutoBalanceService;
use App\Models\User;
use App\Support\Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AutoBalanceController
{
    private const BASE = '/hr3/shift/shift-auto-balance';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, AutoBalanceService $service, Access $access): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $scope = $access->scope($user, 'schedule.manage');
        abort_unless(in_array($scope, ['department', 'all'], true), 403, 'You do not manage schedules.');

        $accessData = $access->for($user);
        $ownDepartment = $scope === 'department';
        $userDepartment = (string) ($accessData['department_id'] ?? '');
        $departments = $service->departments($ownDepartment, $userDepartment);
        $departmentIds = array_map('strval', array_column($departments, 'department_id'));

        $preview = $request->isMethod('get') && $request->boolean('preview');
        $plan = null;
        $previewError = null;
        $settings = null;
        if ($request->isMethod('post') || $preview) {
            $validated = $request->validate([
                'department_id' => ['nullable', 'string', 'max:36'],
                'position_id' => ['required', 'string', 'max:36'],
                'start_date' => ['required', 'date_format:Y-m-d'],
                'duration_days' => ['required', 'integer', 'min:1', 'max:31'],
                'replace_existing' => ['nullable', 'boolean'],
                'shift_ids' => ['nullable', 'array'],
                'shift_ids.*' => ['string', 'max:36'],
                'reviewed' => ['nullable', 'regex:/\A[a-f0-9]{64}\z/'],
            ]);
            $departmentId = $ownDepartment ? $userDepartment : (string) ($validated['department_id'] ?? '');
            abort_unless(in_array($departmentId, $departmentIds, true), 403, 'Choose a department you manage.');
            $shiftIds = array_values(array_filter(
                (array) ($validated['shift_ids'] ?? []),
                static fn ($value): bool => is_string($value),
            ));
            $result = $service->balance(
                $user,
                $departmentId,
                (string) $validated['position_id'],
                (string) $validated['start_date'],
                (int) $validated['duration_days'],
                $request->boolean('replace_existing'),
                $shiftIds,
                $preview,
                $validated['reviewed'] ?? null,
            );

            if (! $preview) {
                return redirect($this->backUrl($departmentId, (string) $validated['position_id'], $ownDepartment))
                    ->with($result['ok'] ? 'success' : 'danger', $result['message']);
            }
            $plan = $result['plan'] ?? null;
            $previewError = $result['ok'] ? null : $result['message'];
            $settings = [
                'startDate' => (string) $validated['start_date'],
                'durationDays' => (int) $validated['duration_days'],
                'shiftIds' => $shiftIds,
                'replace' => $request->boolean('replace_existing'),
            ];
        }

        $departmentId = $ownDepartment ? $userDepartment : $request->string('department_id')->trim()->toString();
        if ($departmentId === '' && count($departmentIds) === 1) {
            $departmentId = $departmentIds[0];
        }
        if (! in_array($departmentId, $departmentIds, true)) {
            $departmentId = '';
        }
        $positions = $service->positionsIn($departmentId);
        $positionIds = array_map('strval', array_column($positions, 'position_id'));
        $requestedPosition = $request->string('position_id')->trim()->toString();
        if ($requestedPosition === '' && count($positionIds) === 1) {
            $requestedPosition = $positionIds[0];
        }
        $positionId = in_array($requestedPosition, $positionIds, true) ? $requestedPosition : '';
        $people = $service->staff($departmentId, $positionId);
        $people = array_map(
            static fn (int $index, array $person): array => [
                'employee_id' => (string) $person['employee_id'],
                'name' => (string) $person['fullname'],
                'restDay' => CarbonImmutable::today()->startOfWeek()->addDays($index % 7)->format('l'),
            ],
            array_keys($people),
            $people,
        );

        return Inertia::render('hr3/shift/shift-auto-balance', [
            'allDepartments' => $scope === 'all',
            'csrfToken' => $request->session()->token(),
            'departmentId' => $departmentId,
            'departments' => $departments,
            'durationDays' => 7,
            'minDate' => CarbonImmutable::today()->toDateString(),
            'people' => $people,
            'positionId' => $positionId,
            'positions' => $positions,
            'shifts' => $service->activeShifts(),
            'plan' => $plan,
            'previewError' => $previewError,
            'previewSettings' => $settings,
        ]);
    }

    private function backUrl(string $departmentId, string $positionId, bool $ownDepartment): string
    {
        $query = array_filter([
            'department_id' => $ownDepartment ? null : ($departmentId !== '' ? $departmentId : null),
            'position_id' => $positionId !== '' ? $positionId : null,
        ], static fn ($value): bool => $value !== null);

        return self::BASE.($query !== [] ? '?'.http_build_query($query) : '');
    }
}
