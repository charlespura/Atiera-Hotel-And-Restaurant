<?php

namespace App\Http\Controllers\Core1\Hotel;

use App\Core1\Hotel\HousekeepingService;
use App\Exceptions\RuleViolation;
use App\Support\Access;
use App\Support\Db;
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
    public function __construct(private HousekeepingService $housekeeping)
    {
    }

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');
        $target = route('core1.housekeeping.index', absolute: false);

        return redirect()->away($target . ($query === '' ? '' : '?' . $query), 308);
    }

    public function index(Request $request, Access $access): Response
    {
        $me = Me::of($request->user());
        $canManage = Gate::allows('housekeeping.manage');
        $date = $request->string('date')->toString();
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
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
                'rooms' => Db::all(
                    "SELECT rm.*, t.code,
                            (SELECT 1 FROM hotel_reservations r WHERE r.room_id = rm.room_id AND r.status = 'Checked in' LIMIT 1) AS occupied
                       FROM hotel_rooms rm
                       JOIN hotel_room_types t ON t.type_id = rm.type_id
                      WHERE rm.is_active = 1
                      ORDER BY rm.floor, rm.room_no",
                ),
            ],
            'plan' => [
                'rooms' => $this->housekeeping->rooms(),
                'taskTypes' => Lookups::types('housekeeping_task'),
                'canManageTypes' => $access->scope($request->user(), 'housekeeping.manage') === 'all',
            ],
            default => [
                'tasks' => $this->housekeeping->tasks(
                    $date,
                    $canManage || $access->scope($request->user(), 'housekeeping.view') === 'all',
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
            ->with('success', 'Room ' . $row['room_no'] . ($employee ? ' assigned to ' . $employee['full_name'] . '.' : ' unassigned.'));
        if ($warning) {
            $redirect->with('warning', $warning);
        }

        return $redirect;
    }

    public function start(Request $request, string $task): RedirectResponse
    {
        $row = $this->requireTask($task);
        $me = Me::of($request->user());
        $this->authorizeTaskActor($row, $me['employee_id']);
        $input = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $started = $this->housekeeping->start($row, $me['employee_id']);

        $redirect = redirect()->route('core1.housekeeping.index', ['date' => $input['date'] ?? date('Y-m-d'), 'tab' => 'tasks']);
        if ($started) {
            $redirect->with('info', 'Room ' . $row['room_no'] . ' in progress.');
        }

        return $redirect;
    }

    public function finish(Request $request, string $task): RedirectResponse
    {
        $row = $this->requireTask($task);
        $me = Me::of($request->user());
        $this->authorizeTaskActor($row, $me['employee_id']);
        $input = $request->validate([
            'notes' => ['nullable', 'string', 'max:255'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $this->housekeeping->finish($row, (string) ($input['notes'] ?? ''));

        return redirect()->route('core1.housekeeping.index', ['date' => $input['date'] ?? date('Y-m-d'), 'tab' => 'tasks'])
            ->with('success', 'Room ' . $row['room_no'] . ' done. A supervisor inspects it next.');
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
        $this->housekeeping->inspect($row, $passed, (string) ($input['notes'] ?? ''), (string) $request->user()->user_id);

        return redirect()->route('core1.housekeeping.index', ['date' => $input['date'] ?? date('Y-m-d'), 'tab' => 'tasks'])
            ->with(
                $passed ? 'success' : 'warning',
                $passed
                    ? 'Room ' . $row['room_no'] . ' inspected and ready to sell.'
                    : 'Room ' . $row['room_no'] . ' sent back to the attendant.',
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
            ->with('success', $input['kind'] . ' planned for room ' . $room['room_no'] . ' (' . Format::date($input['date'], 'M j') . ').');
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
            ->with('success', 'Room ' . $row['room_no'] . ' is now ' . strtolower($status) . '.');
    }

    public function reportProblem(Request $request): RedirectResponse
    {
        $me = Me::of($request->user());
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
            ->with('success', "$woNo sent to maintenance (LOG1).");
    }

    /** @return array<string, mixed> */
    private function requireTask(string $id): array
    {
        $task = $this->housekeeping->task($id);
        if (!$task) {
            throw new RuleViolation('Task not found.');
        }

        return $task;
    }

    private function authorizeTaskActor(array $task, ?string $employeeId): void
    {
        $mine = !empty($task['employee_id']) && $task['employee_id'] === $employeeId;
        if (!Gate::allows('housekeeping.manage') && !$mine) {
            abort(403, 'This room is assigned to someone else.');
        }
    }
}
