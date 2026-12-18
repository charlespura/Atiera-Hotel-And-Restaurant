<?php

namespace App\Hr3\Staffing;

use App\Hr3\Shift\RosterService;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PlannerService
{
    public const DEPARTMENT_SETTINGS = [
        'staffing_dept_housekeeping',
        'staffing_dept_frontoffice',
        'staffing_dept_fnb',
    ];

    /** @var array<string, array{0: int, 1: int}> */
    public const RATIO_SETTINGS = [
        'staffing_rooms_per_attendant' => [1, 40],
        'staffing_frontoffice_base' => [0, 20],
        'staffing_arrivals_per_agent' => [1, 200],
        'staffing_fnb_base' => [0, 50],
        'staffing_guests_per_server' => [1, 100],
    ];

    private const DEFAULTS = [
        'staffing_rooms_per_attendant' => 14,
        'staffing_frontoffice_base' => 3,
        'staffing_arrivals_per_agent' => 20,
        'staffing_fnb_base' => 4,
        'staffing_guests_per_server' => 15,
    ];

    public function __construct(
        private Access $access,
        private AuditTrail $audit,
        private RosterService $roster,
    ) {}

    /**
     * @return array{
     *     areas: array<string, array{key: string, label: string, setting: string, description: string, departmentId: string}>,
     *     departments: list<array{id: string, name: string}>,
     *     days: list<array{date: string, inHouse: int, toClean: int, arrivals: int, departures: int, banquets: int, banquetGuests: int, areas: array<string, array{label: string, departmentId: string, scheduled: int, need: int, gap: int}>}>,
     *     settings: array<string, string>,
     *     shifts: list<array{id: string, label: string}>
     * }
     */
    public function dashboard(string $start): array
    {
        $settings = $this->settings();
        $roomsPerAttendant = max(1, (int) $settings['staffing_rooms_per_attendant']);
        $arrivalsPerAgent = max(1, (int) $settings['staffing_arrivals_per_agent']);
        $guestsPerServer = max(1, (int) $settings['staffing_guests_per_server']);
        $departmentRows = DB::table('departments')->orderBy('name')->get(['department_id', 'name']);
        $departments = [];
        foreach ($departmentRows as $department) {
            $departments[] = ['id' => (string) $department->department_id, 'name' => (string) $department->name];
        }

        $areas = $this->areas($settings);
        $startDay = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $start), null, false) ?: CarbonImmutable::today();
        $dates = array_map(
            static fn (int $offset): string => $startDay->addDays($offset)->toDateString(),
            range(0, 6),
        );
        $stays = DB::table('hotel_reservations')
            ->whereIn('status', ['Confirmed', 'Checked in', 'Checked out'])
            ->where('departure', '>=', $dates[0])
            ->where('arrival', '<=', $dates[6])
            ->get(['arrival', 'departure']);
        $hasRooms = DB::table('hotel_rooms')->where('is_active', 1)->exists();
        $banquetsByDate = [];
        foreach (DB::table('rest_events')
            ->where('status', 'Confirmed')
            ->whereIn('event_date', $dates)
            ->select('event_date')
            ->selectRaw('COUNT(*) AS event_count, COALESCE(SUM(pax), 0) AS guests')
            ->groupBy('event_date')
            ->get() as $banquet) {
            $banquetsByDate[(string) $banquet->event_date] = [
                'count' => (int) $banquet->event_count,
                'guests' => (int) $banquet->guests,
            ];
        }
        $scheduledByDateDepartment = [];
        foreach (DB::table('employee_schedules as es')
            ->join('employees as e', 'e.employee_id', '=', 'es.employee_id')
            ->whereIn('es.work_date', $dates)
            ->whereNotNull('es.shift_id')
            ->select('es.work_date', 'e.department_id')
            ->selectRaw('COUNT(*) AS scheduled')
            ->groupBy('es.work_date', 'e.department_id')
            ->get() as $scheduled) {
            $scheduledByDateDepartment[(string) $scheduled->work_date.'|'.(string) $scheduled->department_id] = (int) $scheduled->scheduled;
        }

        $days = [];
        foreach ($dates as $date) {
            $previous = CarbonImmutable::parse($date)->subDay()->toDateString();
            $inHouse = 0;
            $toClean = 0;
            $arrivals = 0;
            $departures = 0;
            foreach ($stays as $stay) {
                $arrival = (string) $stay->arrival;
                $departure = (string) $stay->departure;
                $inHouse += $arrival <= $date && $departure > $date ? 1 : 0;
                $toClean += $arrival <= $previous && $departure > $previous ? 1 : 0;
                $arrivals += $arrival === $date ? 1 : 0;
                $departures += $departure === $date ? 1 : 0;
            }

            $banquet = $banquetsByDate[$date] ?? ['count' => 0, 'guests' => 0];
            $needs = [
                'housekeeping' => $hasRooms ? max($toClean > 0 ? 1 : 0, (int) ceil($toClean / $roomsPerAttendant)) : 0,
                'frontoffice' => $hasRooms ? (int) $settings['staffing_frontoffice_base'] + (int) ceil($arrivals / $arrivalsPerAgent) : 0,
                'fnb' => (int) $settings['staffing_fnb_base'] + (int) ceil($banquet['guests'] / $guestsPerServer),
            ];
            $areaData = [];
            foreach ($areas as $key => $area) {
                $departmentId = $area['departmentId'];
                $scheduled = $departmentId === ''
                    ? 0
                    : ($scheduledByDateDepartment[$date.'|'.$departmentId] ?? 0);
                $areaData[$key] = [
                    'label' => $area['label'],
                    'departmentId' => $departmentId,
                    'scheduled' => $scheduled,
                    'need' => $needs[$key],
                    'gap' => max(0, $needs[$key] - $scheduled),
                ];
            }
            $days[] = [
                'date' => $date,
                'inHouse' => $inHouse,
                'toClean' => $toClean,
                'arrivals' => $arrivals,
                'departures' => $departures,
                'banquets' => $banquet['count'],
                'banquetGuests' => $banquet['guests'],
                'areas' => $areaData,
            ];
        }

        $shifts = [];
        foreach ($this->roster->activeShifts() as $shift) {
            $shifts[] = [
                'id' => (string) $shift['shift_id'],
                'label' => (string) $shift['name'].' '.substr((string) $shift['start_time'], 0, 5).'–'.substr((string) $shift['end_time'], 0, 5),
            ];
        }

        return [
            'areas' => $areas,
            'departments' => $departments,
            'days' => $days,
            'settings' => $settings,
            'shifts' => $shifts,
        ];
    }

    /** @param array<string, string> $input */
    public function saveSettings(array $input): void
    {
        foreach (self::DEPARTMENT_SETTINGS as $key) {
            $departmentId = $input[$key];
            if ($departmentId !== '' && ! DB::table('departments')->where('department_id', $departmentId)->exists()) {
                throw ValidationException::withMessages([$key => 'Choose an existing department.']);
            }
        }

        DB::transaction(function () use ($input): void {
            foreach (self::DEPARTMENT_SETTINGS as $key) {
                DB::table('erp_settings')->updateOrInsert(
                    ['setting_key' => $key],
                    ['value' => $input[$key]],
                );
            }
            foreach (self::RATIO_SETTINGS as $key => [$min, $max]) {
                DB::table('erp_settings')->updateOrInsert(
                    ['setting_key' => $key],
                    ['value' => (string) max($min, min($max, (int) $input[$key]))],
                );
            }
        });
        $this->audit->log('hr3.staffing.settings', []);
    }

    /**
     * @param  list<string>  $employeeIds
     * @return list<array{type: string, message: string}>
     */
    public function assign(User $user, string $date, string $areaKey, string $shiftId, array $employeeIds): array
    {
        $settings = $this->settings();
        $areas = $this->areas($settings);
        $area = $areas[$areaKey] ?? null;
        if ($area === null || $shiftId === '' || $employeeIds === []) {
            return [['type' => 'warning', 'message' => __('Choose the day, the shift and at least one employee.')]];
        }
        if ($date < CarbonImmutable::today()->toDateString()) {
            return [['type' => 'warning', 'message' => __('Choose today or a future day.')]];
        }
        $departmentId = $area['departmentId'];
        if ($departmentId === '' || ! $this->access->can($user, 'schedule.manage', ['department_id' => $departmentId])) {
            abort(403, 'You can plan only your own department.');
        }

        $free = $this->freeEmployees($departmentId, $date);
        $freeById = array_column($free, null, 'id');
        $selected = array_values(array_unique(array_filter(
            $employeeIds,
            static fn (string $employeeId): bool => isset($freeById[$employeeId]),
        )));
        $shift = collect($this->roster->activeShifts())->firstWhere('shift_id', $shiftId);
        if ($shift === null) {
            return [['type' => 'warning', 'message' => __('Choose an active shift.')]];
        }
        if ($selected === []) {
            return [['type' => 'warning', 'message' => __('Nobody was added: they are already scheduled or on leave.')]];
        }

        $assigned = [];
        $refused = [];
        foreach ($selected as $employeeId) {
            $result = $this->roster->assignStaffingShift(
                $user,
                $employeeId,
                $date,
                $shiftId,
                'Staffing planner: '.$area['label'].' ('.$area['description'].')',
            );
            if (! $result['saved']) {
                $refused[] = $freeById[$employeeId]['name'].': '.($result['errors'][0] ?? 'not allowed');

                continue;
            }
            $assigned[] = $freeById[$employeeId]['name'].($result['rest_day_work'] ? ' (rest-day work)' : '');
        }

        $this->audit->log('hr3.staffing.assign', [
            'date' => $date,
            'area' => $areaKey,
            'shift' => $shift['name'],
            'count' => count($assigned),
        ]);
        $flashes = [];
        if ($refused !== []) {
            $flashes[] = ['type' => 'warning', 'message' => 'Not added: '.implode('; ', $refused)];
        }
        $flashes[] = [
            'type' => $assigned !== [] ? 'success' : 'warning',
            'message' => $assigned !== []
                ? count($assigned).' '.$area['label'].' shift(s) added on '.CarbonImmutable::parse($date)->format('M j').' ('.$shift['name'].'): '.implode(', ', $assigned).'. They are notified.'
                : 'Nobody was added: they are already scheduled or on leave.',
        ];

        return $flashes;
    }

    /**
     * @return list<array{id: string, name: string, position: ?string}>
     */
    public function freeEmployees(string $departmentId, string $date): array
    {
        if ($departmentId === '') {
            return [];
        }
        $rows = DB::table('employees as e')
            ->leftJoin('positions as p', 'p.position_id', '=', 'e.position_id')
            ->where('e.department_id', $departmentId)
            ->whereIn('e.status', [1, 2])
            ->whereNotExists(static function ($query) use ($date): void {
                $query->selectRaw('1')
                    ->from('employee_schedules as es')
                    ->whereColumn('es.employee_id', 'e.employee_id')
                    ->where('es.work_date', $date)
                    ->whereNotNull('es.shift_id');
            })
            ->whereNotExists(static function ($query) use ($date): void {
                $query->selectRaw('1')
                    ->from('leave_requests as l')
                    ->whereColumn('l.employee_id', 'e.employee_id')
                    ->where('l.status', 'Approved')
                    ->whereNull('l.half_day')
                    ->where('l.start_date', '<=', $date)
                    ->where('l.end_date', '>=', $date);
            })
            ->orderBy('e.first_name')
            ->orderBy('e.last_name')
            ->get(['e.employee_id', 'e.first_name', 'e.last_name', 'p.title as position']);

        $free = [];
        foreach ($rows as $row) {
            $free[] = [
                'id' => (string) $row->employee_id,
                'name' => trim((string) $row->first_name.' '.(string) $row->last_name),
                'position' => $row->position !== null ? (string) $row->position : null,
            ];
        }

        return $free;
    }

    /** @return array<string, string> */
    private function settings(): array
    {
        $keys = [...self::DEPARTMENT_SETTINGS, ...array_keys(self::RATIO_SETTINGS)];
        $stored = DB::table('erp_settings')->whereIn('setting_key', $keys)->pluck('value', 'setting_key');
        $settings = [];
        foreach (self::DEPARTMENT_SETTINGS as $key) {
            $settings[$key] = (string) ($stored[$key] ?? '');
        }
        foreach (self::DEFAULTS as $key => $default) {
            $settings[$key] = (string) ($stored[$key] ?? $default);
        }

        return $settings;
    }

    /**
     * @param  array<string, string>  $settings
     * @return array<string, array{key: string, label: string, setting: string, description: string, departmentId: string}>
     */
    private function areas(array $settings): array
    {
        $rooms = (int) $settings['staffing_rooms_per_attendant'];
        $frontBase = (int) $settings['staffing_frontoffice_base'];
        $arrivalsPerAgent = (int) $settings['staffing_arrivals_per_agent'];
        $fnbBase = (int) $settings['staffing_fnb_base'];
        $guestsPerServer = (int) $settings['staffing_guests_per_server'];

        return [
            'housekeeping' => [
                'key' => 'housekeeping',
                'label' => 'Housekeeping',
                'setting' => 'staffing_dept_housekeeping',
                'description' => 'Rooms to clean ÷ '.$rooms.' per attendant',
                'departmentId' => $settings['staffing_dept_housekeeping'],
            ],
            'frontoffice' => [
                'key' => 'frontoffice',
                'label' => 'Front Office',
                'setting' => 'staffing_dept_frontoffice',
                'description' => $frontBase.' per day + 1 per '.$arrivalsPerAgent.' arrivals',
                'departmentId' => $settings['staffing_dept_frontoffice'],
            ],
            'fnb' => [
                'key' => 'fnb',
                'label' => 'Food & Beverage',
                'setting' => 'staffing_dept_fnb',
                'description' => $fnbBase.' per day + 1 per '.$guestsPerServer.' banquet guests',
                'departmentId' => $settings['staffing_dept_fnb'],
            ],
        ];
    }
}
