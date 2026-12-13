<?php

namespace App\Http\Controllers\Hr3\Shift;

use App\Hr3\Shift\ScheduleListService;
use App\Models\User;
use App\Support\Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ViewShiftController
{
    private const BASE = '/hr3/shift/view-shift';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ScheduleListService $service, Access $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        $scope = $access->scope($user, 'schedule.manage');
        abort_unless(in_array($scope, ['department', 'all'], true), 403, 'You do not have access to the department schedule.');

        $request->validate([
            'date' => ['nullable', 'string', 'max:10'],
            'employee' => ['nullable', 'string', 'max:80'],
            'shift' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', 'in:scheduled,rest_day,completed,absent'],
            'notes' => ['nullable', 'string', 'max:80'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ]);

        $accessData = $access->for($user);
        $departmentId = $scope === 'department'
            ? (string) ($accessData['department_id'] ?? '__none__')
            : null;
        $date = $this->dateInput($request->input('date'));
        $filters = [
            'date' => $date,
            'employee' => $request->string('employee')->trim()->toString(),
            'shift' => $request->string('shift')->trim()->toString(),
            'status' => $request->string('status')->toString(),
            'notes' => $request->string('notes')->trim()->toString(),
        ];
        $today = CarbonImmutable::today();
        $stats = $service->stats($departmentId, $today->toDateString(), $today->addDays(6)->toDateString());
        $result = $service->rows(
            $departmentId,
            $filters,
            $request->integer('page', 1),
            $request->integer('per_page', 10),
        );
        $rows = array_map(
            static fn (array $row): array => $row + ['isToday' => $row['date'] === $today->toDateString()],
            $result['rows'],
        );

        return Inertia::render('hr3/shift/view-shift', [
            'filters' => $filters,
            'pagination' => $result['pagination'],
            'rows' => $rows,
            'scope' => $scope,
            'stats' => $stats,
            'today' => $today->toDateString(),
        ]);
    }

    private function dateInput(mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            return '';
        }
        $date = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $value), null, false);

        return $date && $date->format('Y-m-d') === $value ? $value : '';
    }
}
