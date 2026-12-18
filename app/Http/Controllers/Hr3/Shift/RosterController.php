<?php

namespace App\Http\Controllers\Hr3\Shift;

use App\Hr3\Shift\DiscordLinkService;
use App\Hr3\Shift\RosterService;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Exports\ProtectedExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RosterController
{
    private const BASE = '/hr3/shift/assign-shift';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, RosterService $roster, Access $access, AuditTrail $audit, ProtectedExport $exports): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $accessData = $access->for($user);
        $employeeId = (string) ($accessData['employee_id'] ?? '');
        $userDepartment = (string) ($accessData['department_id'] ?? '');
        $scope = $access->scope($user, 'schedule.manage');
        $isManager = in_array($scope, ['department', 'all'], true);
        $ownDepartment = $scope === 'department';

        if ($request->isMethod('post') && $request->input('action') === 'reset_calendar_link') {
            $feedUrl = $roster->calendarFeedUrl($employeeId, true);
            abort_unless($feedUrl !== null, 403, 'There is no calendar link to reset.');
            $audit->log('hr3.calendar_link.reset', ['employee_id' => $employeeId], ['description' => 'Reset their private calendar link']);
            $calendarQuery = array_filter([
                'year' => $request->input('year'),
                'month' => $request->input('month'),
            ], static fn ($value) => is_scalar($value) && (string) $value !== '');

            return redirect(self::BASE.($calendarQuery !== [] ? '?'.http_build_query($calendarQuery) : ''))
                ->with('success', __('Your calendar link was reset. Add it to your calendar again: the old link no longer works.'));
        }

        if ($request->isMethod('post')) {
            abort_unless($isManager, 403, 'You do not manage schedules.');
            $request->validate([
                'action' => ['required', 'in:save,fill,copy'],
                'department' => ['nullable', 'string', 'max:36'],
                'role' => ['nullable', 'string', 'max:36'],
                'week_start' => ['nullable', 'date_format:Y-m-d'],
            ]);

            $department = $ownDepartment ? $userDepartment : $request->string('department')->trim()->toString();
            $position = $request->string('role')->trim()->toString();
            $monday = RosterService::monday($request->string('week_start')->toString());
            $week = $roster->week($department, $position, $monday);
            $action = $request->string('action')->toString();
            $wanted = [];

            if ($action === 'save') {
                $wanted = (array) $request->input('cell', []);
            } elseif ($action === 'fill') {
                $dayIndexes = array_map('intval', array_filter((array) $request->input('fill_days', []), 'is_scalar'));
                $employees = array_map('strval', array_filter((array) $request->input('employees', []), 'is_scalar'));
                if ($employees === [] || $dayIndexes === []) {
                    return redirect($this->backUrl($department, $position, $monday, $ownDepartment))
                        ->with('warning', __('Tick at least one employee and one day first.'));
                }
                $fillValue = $request->input('fill_value', '');
                $value = is_scalar($fillValue) ? (string) $fillValue : '__invalid__';
                foreach ($employees as $id) {
                    foreach ($dayIndexes as $index) {
                        if (isset($week['days'][$index])) {
                            $wanted[$id][$week['days'][$index]] = $value;
                        }
                    }
                }
            } else {
                $previousMonday = CarbonImmutable::parse($monday)->subWeek()->toDateString();
                $previous = $roster->week($department, $position, $previousMonday);
                foreach ($week['employees'] as $person) {
                    $id = (string) $person['employee_id'];
                    foreach ($week['days'] as $index => $date) {
                        $wanted[$id][$date] = (string) ($previous['cells'][$id][$previous['days'][$index]] ?? '');
                    }
                }
            }

            $result = $roster->saveCells($user, $week, $wanted, $monday);
            $notesSaved = $action === 'save' ? $roster->saveNotes($user, $week, (array) $request->input('note', [])) : 0;
            $redirect = redirect($this->backUrl($department, $position, $monday, $ownDepartment));
            if ($result['errors'] !== []) {
                $errors = $result['errors'];
                $redirect->with('danger', __(':value1 cell(s) not saved: :value2:value3', ['value1' => count($errors), 'value2' => implode(' · ', array_slice($errors, 0, 6)), 'value3' => count($errors) > 6 ? ' …' : '']));
            }
            if ($result['warnings'] !== []) {
                $redirect->with('warning', implode(' ', array_keys($result['warnings'])));
            }

            return $redirect->with(
                $result['saved'] || $notesSaved ? 'success' : 'info',
                $result['saved'] || $notesSaved
                    ? $result['saved'].' schedule cell(s)'.($notesSaved ? " and $notesSaved note(s)" : '').' saved. The employees are told about their new schedule.'
                    : 'Nothing changed.',
            );
        }

        $request->validate([
            'department' => ['nullable', 'string', 'max:36'],
            'role' => ['nullable', 'string', 'max:36'],
            'id' => ['nullable', 'string', 'max:36'],
            'week_start' => ['nullable', 'date_format:Y-m-d'],
            'year' => ['nullable', 'integer'],
            'month' => ['nullable', 'integer'],
        ]);
        $discord = $roster->discordOf($employeeId);
        if ($isManager) {
            $department = $ownDepartment ? $userDepartment : $request->string('department')->trim()->toString();
            $position = $request->string('role')->trim()->toString();
            $monday = RosterService::monday($request->string('week_start')->toString());
            if ($request->string('id')->toString() !== '') {
                $hit = $roster->scheduleFor($request->string('id')->toString());
                if ($hit && (! $ownDepartment || (string) $hit['department_id'] === $userDepartment)) {
                    $department = (string) $hit['department_id'];
                    $position = (string) $hit['position_id'];
                    $monday = RosterService::monday((string) $hit['work_date']);
                }
            }
            if ($department !== '' && ! $roster->departmentExists($department)) {
                $department = '';
            }
            $departments = $roster->departments($ownDepartment, $userDepartment);
            $positions = $roster->positionsIn($department);
            if (! in_array($position, array_column($positions, 'position_id'), true)) {
                $position = '';
            }
            $week = $roster->week($department, $position, $monday);

            return Inertia::render('hr3/shift/assign-shift', [
                'isManager' => true,
                'ownDepartment' => $ownDepartment,
                'department' => $department,
                'departments' => $departments,
                'position' => $position,
                'positions' => $positions,
                'monday' => $monday,
                'week' => $week,
                'published' => $department !== '' && $roster->isPublished($department, $monday),
                'exportLevel' => $exports->level('shift_report'),
                'stats' => $roster->stats($user),
                'shifts' => $roster->activeShifts(),
                'discord' => $discord,
                'discordLink' => $employeeId !== '' && empty($discord['discord_id']) ? '/hr3/shift/discord-connect' : null,
            ]);
        }

        $year = max(2000, min(2100, $request->integer('year', (int) now()->format('Y'))));
        $month = max(1, min(12, $request->integer('month', (int) now()->format('m'))));
        $monthStart = sprintf('%04d-%02d-01', $year, $month);
        $monthEnd = CarbonImmutable::parse($monthStart)->endOfMonth()->toDateString();
        $monthDate = CarbonImmutable::parse($monthStart);

        return Inertia::render('hr3/shift/assign-shift', [
            'isManager' => false,
            'monthStart' => $monthStart,
            'monthEnd' => $monthEnd,
            'year' => $year,
            'month' => $month,
            'prev' => $monthDate->subMonth()->format('Y-m'),
            'next' => $monthDate->addMonth()->format('Y-m'),
            'draftWeeks' => $employeeId === '' ? [] : $roster->draftWeeks($employeeId, $monthStart, $monthEnd),
            'mine' => $roster->mySchedule($employeeId, $monthStart, $monthEnd),
            'myLeave' => $roster->myLeave($employeeId, $monthStart, $monthEnd),
            'monthHolidays' => $roster->holidaysBetween($monthStart, $monthEnd),
            'allShifts' => $roster->allShifts(),
            'discord' => $discord,
            'discordLink' => $employeeId !== '' && empty($discord['discord_id']) ? '/hr3/shift/discord-connect' : null,
            'icsUrl' => url('/hr3/shift/download-calendar.php').'?'.http_build_query(['employee_id' => $employeeId, 'month' => $month, 'year' => $year]),
            'feedUrl' => $employeeId !== '' ? $roster->calendarFeedUrl($employeeId) : null,
        ]);
    }

    public function discordConnect(Request $request, Access $access, DiscordLinkService $discord): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(($access->for($user)['employee_id'] ?? null) !== null, 403);

        return redirect()->away($discord->start(self::BASE));
    }

    private function backUrl(string $department, string $position, string $monday, bool $ownDepartment): string
    {
        $query = array_filter([
            'department' => $ownDepartment ? null : ($department !== '' ? $department : null),
            'role' => $position !== '' ? $position : null,
            'week_start' => $monday,
        ], static fn ($value) => $value !== null);

        return self::BASE.($query !== [] ? '?'.http_build_query($query) : '');
    }
}
