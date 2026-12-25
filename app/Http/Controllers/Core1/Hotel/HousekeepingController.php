<?php

namespace App\Http\Controllers\Core1\Hotel;

use App\Core1\Hotel\HotelQueries;
use App\Core1\Hotel\HousekeepingService;
use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Format;
use App\Support\Lookups;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** CORE1 Housekeeping: cleaning tasks, room inspection, room status, and maintenance reporting. */
final class HousekeepingController
{
    public function __construct(private HousekeepingService $housekeeping, private HotelQueries $hotelQueries) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');
        $target = route('core1.housekeeping.index', absolute: false);

        return redirect()->away($target.($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request, Access $access): Response
    {
        $me = Me::of(User::signedIn($request));
        $canManage = Gate::allows('housekeeping.manage');
        $date = $request->string('date')->toString();
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }

        $tabs = ['tasks' => $canManage ? 'Tasks' : 'My rooms'];
        if ($canManage) {
            $tabs['rooms'] = 'Room status';
            $tabs['plan'] = 'Plan a task';
        }
        $requested = $request->string('tab')->toString();
        $tab = isset($tabs[$requested]) ? $requested : 'tasks';

        $data = match ($tab) {
            'rooms' => [
                'rooms' => $this->hotelQueries->housekeepingRooms(),
            ],
            'plan' => [
                'rooms' => $this->housekeeping->rooms(),
                'taskTypes' => Lookups::types('housekeeping_task'),
                'canManageTypes' => $access->scope(User::signedIn($request), 'housekeeping.manage') === 'all',
            ],
            default => [
                'tasks' => $this->housekeeping->tasks(
                    $date,
                    $canManage || $access->scope(User::signedIn($request), 'housekeeping.view') === 'all',
                    (string) ($me['employee_id'] ?? ''),
                ),
                'attendants' => $canManage ? $this->housekeeping->attendantChoices($date) : [],
                'rooms' => $this->housekeeping->rooms(),
            ],
        };

        return Inertia::render('core1/hotel/housekeeping', [
            'tabs' => $tabs,
            'tab' => $tab,
            'date' => $date,
            'canManage' => $canManage,
            'myEmployeeId' => $me['employee_id'],
            'canReportLostFound' => Gate::allows('lostfound.report'),
            'canRequestInventory' => Gate::allows('inventory.request'),
            'data' => $data,
        ]);
    }

    public function assign(Request $request, string $task): RedirectResponse
    {
        Gate::authorize('housekeeping.manage');
        $row = $this->requireTask($task);
        $input = $request->validate([
            'employee_id' => ['nullable', 'string', 'max:36'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        [$employee, $warning] = $this->housekeeping->assign($row, (string) ($input['employee_id'] ?? ''));

        $redirect = redirect()->route('core1.housekeeping.index', ['date' => $input['date'] ?? date('Y-m-d'), 'tab' => 'tasks'])
            ->with('success', __('Room :value1:value2', ['value1' => $row['room_no'], 'value2' => $employee ? ' assigned to '.$employee['full_name'].'.' : ' unassigned.']));
        if ($warning) {
            $redirect->with('warning', $warning);
        }

        return $redirect;
    }

    public function start(Request $request, string $task): RedirectResponse
    {
        $row = $this->requireTask($task);
        $me = Me::of(User::signedIn($request));
        $this->authorizeTaskActor($row, $me['employee_id']);
        $input = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $started = $this->housekeeping->start($row, $me['employee_id']);

        $redirect = redirect()->route('core1.housekeeping.index', ['date' => $input['date'] ?? date('Y-m-d'), 'tab' => 'tasks']);
        if ($started) {
            $redirect->with('info', __('Room :value1 in progress.', ['value1' => $row['room_no']]));
        }

        return $redirect;
    }

    public function finish(Request $request, string $task): RedirectResponse
    {
        $row = $this->requireTask($task);
        $me = Me::of(User::signedIn($request));
        $this->authorizeTaskActor($row, $me['employee_id']);
        $input = $request->validate([
            'notes' => ['nullable', 'string', 'max:255'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $this->housekeeping->finish($row, (string) ($input['notes'] ?? ''));

        return redirect()->route('core1.housekeeping.index', ['date' => $input['date'] ?? date('Y-m-d'), 'tab' => 'tasks'])
            ->with('success', __('Room :value1 done. A supervisor inspects it next.', ['value1' => $row['room_no']]));
    }

    public function inspect(Request $request, string $task): RedirectResponse
    {
        Gate::authorize('housekeeping.manage');
        $row = $this->requireTask($task);
        $input = $request->validate([
            'result' => ['nullable', 'string', 'in:ok,redo'],
            'notes' => ['nullable', 'string', 'max:240'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $passed = ($input['result'] ?? 'ok') !== 'redo';
        $this->housekeeping->inspect($row, $passed, (string) ($input['notes'] ?? ''), (string) User::signedIn($request)->user_id);

        return redirect()->route('core1.housekeeping.index', ['date' => $input['date'] ?? date('Y-m-d'), 'tab' => 'tasks'])
            ->with(
                $passed ? 'success' : 'warning',
                $passed
                    ? 'Room '.$row['room_no'].' inspected and ready to sell.'
                    : 'Room '.$row['room_no'].' sent back to the attendant.',
            );
    }

    public function plan(Request $request): RedirectResponse
    {
        Gate::authorize('housekeeping.manage');
        $input = $request->validate([
            'room_id' => ['required', 'string', 'max:36'],
            'kind' => ['required', 'string', 'max:80'],
            'date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $room = $this->housekeeping->plan($input['room_id'], $input['kind'], $input['date'], (string) ($input['notes'] ?? ''));

        return redirect()->route('core1.housekeeping.index', ['date' => $input['date'], 'tab' => 'plan'])
            ->with('success', __(':value1 planned for room :value2 (:value3).', ['value1' => $input['kind'], 'value2' => $room['room_no'], 'value3' => Format::date($input['date'], 'M j')]));
    }

    public function roomStatus(Request $request, string $room): RedirectResponse
    {
        Gate::authorize('housekeeping.manage');
        $input = $request->validate([
            'status' => ['required', 'string', 'in:Inspected,Clean,Dirty,Out of order'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        [$row, $status] = $this->housekeeping->setRoomStatus($room, $input['status'], (string) ($input['note'] ?? ''));

        return redirect()->route('core1.housekeeping.index', ['tab' => 'rooms'])
            ->with('success', __('Room :value1 is now :value2.', ['value1' => $row['room_no'], 'value2' => strtolower($status)]));
    }

    public function reportProblem(Request $request): RedirectResponse
    {
        $me = Me::of(User::signedIn($request));
        $input = $request->validate([
            'room_id' => ['required', 'string', 'max:36'],
            'issue' => ['required', 'string', 'max:500'],
            'priority' => ['nullable', 'string', 'in:Low,Medium,High,Urgent'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $woNo = $this->housekeeping->reportProblem(
            $input['room_id'],
            $input['issue'],
            (string) ($input['priority'] ?? 'Medium'),
            $me['employee_id'],
        );

        return redirect()->route('core1.housekeeping.index', ['date' => $input['date'] ?? date('Y-m-d'), 'tab' => 'tasks'])
            ->with('success', __(':value1 sent to maintenance (LOG1).', ['value1' => $woNo]));
    }

    /** @return array<string, mixed> */
    private function requireTask(string $id): array
    {
        $task = $this->housekeeping->task($id);
        if (! $task) {
            throw new RuleViolation(__('Task not found.'));
        }

        return $task;
    }

    /** @param array<string, mixed> $task */
    private function authorizeTaskActor(array $task, ?string $employeeId): void
    {
        $mine = ! empty($task['employee_id']) && $task['employee_id'] === $employeeId;
        if (! Gate::allows('housekeeping.manage') && ! $mine) {
            abort(403, 'This room is assigned to someone else.');
        }
    }
}
