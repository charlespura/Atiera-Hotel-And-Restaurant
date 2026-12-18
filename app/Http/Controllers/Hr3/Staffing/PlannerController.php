<?php

namespace App\Http\Controllers\Hr3\Staffing;

use App\Hr3\Staffing\PlannerService;
use App\Models\User;
use App\Support\Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PlannerController
{
    private const BASE = '/hr3/staffing/planner';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, PlannerService $service, Access $access): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $scope = $access->scope($user, 'schedule.manage');
        abort_unless(in_array($scope, ['department', 'all'], true), 403, 'You do not manage schedules.');
        $me = $access->for($user);
        $all = $scope === 'all';

        if ($request->isMethod('post')) {
            $validated = $request->validate([
                'action' => ['required', 'in:settings,assign'],
                'start' => ['nullable', 'date_format:Y-m-d'],
                'date' => ['required_if:action,assign', 'nullable', 'date_format:Y-m-d'],
                'area' => ['required_if:action,assign', 'nullable', 'in:housekeeping,frontoffice,fnb'],
                'shift_id' => ['required_if:action,assign', 'nullable', 'string', 'max:36'],
                'employees' => ['required_if:action,assign', 'array', 'min:1'],
                'employees.*' => ['string', 'max:36'],
                'staffing_dept_housekeeping' => ['required_if:action,settings', 'nullable', 'string', 'max:36'],
                'staffing_dept_frontoffice' => ['required_if:action,settings', 'nullable', 'string', 'max:36'],
                'staffing_dept_fnb' => ['required_if:action,settings', 'nullable', 'string', 'max:36'],
                'staffing_rooms_per_attendant' => ['required_if:action,settings', 'integer', 'min:1', 'max:40'],
                'staffing_frontoffice_base' => ['required_if:action,settings', 'integer', 'min:0', 'max:20'],
                'staffing_arrivals_per_agent' => ['required_if:action,settings', 'integer', 'min:1', 'max:200'],
                'staffing_fnb_base' => ['required_if:action,settings', 'integer', 'min:0', 'max:50'],
                'staffing_guests_per_server' => ['required_if:action,settings', 'integer', 'min:1', 'max:100'],
            ]);
            $start = (string) ($validated['start'] ?? CarbonImmutable::today()->toDateString());
            if ($validated['action'] === 'settings') {
                abort_unless($all, 403, 'Only all-department schedulers change the planner settings.');
                $settings = [];
                foreach ([...PlannerService::DEPARTMENT_SETTINGS, ...array_keys(PlannerService::RATIO_SETTINGS)] as $key) {
                    $settings[$key] = (string) ($validated[$key] ?? '');
                }
                $service->saveSettings($settings);

                return redirect($this->url(['start' => $start]))->with('success', __('Planner settings saved.'));
            }

            $date = (string) $validated['date'];
            $area = (string) $validated['area'];
            $employeeIds = array_values(array_filter(
                (array) ($validated['employees'] ?? []),
                'is_string',
            ));
            $flashes = $service->assign(
                $user,
                $date,
                $area,
                (string) $validated['shift_id'],
                $employeeIds,
            );
            $redirect = redirect($this->url(['start' => $start, 'date' => $date, 'area' => $area]));
            $messages = [];
            foreach ($flashes as $flash) {
                $messages[$flash['type']][] = $flash['message'];
            }
            foreach ($messages as $type => $texts) {
                $redirect->with($type, implode(' ', $texts));
            }

            return $redirect;
        }

        $validated = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'area' => ['nullable', 'string', 'max:32'],
        ]);
        $start = (string) ($validated['start'] ?? CarbonImmutable::today()->toDateString());
        $pickDate = (string) ($validated['date'] ?? '');
        $pickArea = in_array($validated['area'] ?? null, ['housekeeping', 'frontoffice', 'fnb'], true)
            ? (string) $validated['area']
            : null;
        $data = $service->dashboard($start);
        $missing = array_values(array_filter(
            array_map(
                static fn (array $area): string => $area['departmentId'] === '' ? $area['label'] : '',
                $data['areas'],
            ),
        ));
        $mayPlan = static fn (string $departmentId): bool => $departmentId !== ''
            && ($all || $departmentId === (string) ($me['department_id'] ?? ''));
        $selectedDay = null;
        foreach ($data['days'] as $day) {
            if ($day['date'] === $pickDate) {
                $selectedDay = $day;
                break;
            }
        }
        $freeEmployees = [];
        if ($pickDate !== '' && $pickArea !== null) {
            $departmentId = $data['areas'][$pickArea]['departmentId'];
            if ($mayPlan($departmentId)) {
                $freeEmployees = $service->freeEmployees($departmentId, $pickDate);
            }
        }

        return Inertia::render('hr3/staffing/planner', [
            'all' => $all,
            'areas' => $data['areas'],
            'csrfToken' => $request->session()->token(),
            'days' => $data['days'],
            'departments' => $data['departments'],
            'freeEmployees' => $freeEmployees,
            'mayPlan' => array_map(static fn (array $area): bool => $mayPlan($area['departmentId']), $data['areas']),
            'missing' => $missing,
            'pickArea' => $pickArea,
            'pickDate' => $pickDate,
            'selectedDay' => $selectedDay,
            'settings' => $data['settings'],
            'shifts' => $data['shifts'],
            'start' => $start,
            'today' => CarbonImmutable::today()->toDateString(),
        ]);
    }

    /** @param array<string, string> $query */
    private function url(array $query): string
    {
        $query = array_filter($query, static fn (string $value): bool => $value !== '');

        return self::BASE.($query !== [] ? '?'.http_build_query($query) : '');
    }
}
