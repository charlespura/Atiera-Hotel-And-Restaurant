<?php

namespace Tests\Feature\Shared\Dashboard;

use App\Models\User;
use App\Shared\Dashboard\DashboardOverview;
use App\Shared\Dashboard\TodayWork;
use App\Support\Db;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB as Database;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Hr3\Timesheet\TimesheetSchema;
use Tests\TestCase;

/** The home dashboard's "Today" lists: each person sees only the work their permissions cover. */
final class TodayWorkTest extends TestCase
{
    private const NOW = '2026-12-11 09:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        $pdo = Database::connection()->getPdo();
        $pdo->sqliteCreateFunction('CONCAT', static fn (...$parts): string => implode('', $parts));
        $pdo->sqliteCreateFunction('TIMESTAMP', static fn (string $date, ?string $time): ?string => $time === null ? null : "$date $time", 2);
        TimesheetSchema::create();
        $this->hotelTables();
        $this->stockTables();
        foreach (['d1' => 'Front Office', 'd2' => 'Kitchen'] as $id => $name) {
            Db::exec('INSERT INTO departments (department_id, name) VALUES (?, ?)', [$id, $name]);
        }
    }

    public function test_the_front_desk_sees_arrivals_and_departures_but_no_stock(): void
    {
        $this->stay('Maria', 'Santos', 'Confirmed', '2026-12-11', '2026-12-13', 'r1');
        $this->stay('Liam', 'Walsh', 'Confirmed', '2026-12-10', '2026-12-12', null);
        $this->stay('Later', 'Guest', 'Confirmed', '2026-12-12', '2026-12-13', null);
        $this->stay('Rey', 'Fernandez', 'Checked in', '2026-12-09', '2026-12-11', 'r1');
        $this->stay('Still', 'Here', 'Checked in', '2026-12-09', '2026-12-14', 'r1');
        $this->item('Coffee beans', 'kg', 5, 4);

        $lists = $this->lists($this->person('desk', 'd1', ['frontdesk.manage' => 'all']));

        $this->assertSame(['arrivals', 'departures'], array_column($lists, 'key'));
        $this->assertSame([2, 1], array_column($lists, 'count'));
        $this->assertSame(['Liam Walsh', 'Maria Santos'], array_column($lists[0]['rows'], 'title'), 'the guest who should have come yesterday is first');
        $this->assertSame(['danger', 'info'], array_column($lists[0]['rows'], 'tone'));
        $this->assertStringContainsString('No room yet', $lists[0]['rows'][0]['sub']);
        $this->assertStringContainsString('Room 101', $lists[0]['rows'][1]['sub']);
        $this->assertSame(['Rey Fernandez'], array_column($lists[1]['rows'], 'title'));
    }

    public function test_low_stock_puts_what_has_run_out_first_and_shows_five_names(): void
    {
        $this->item('Enough', 'pc', 5, 6);
        $this->item('Half left', 'pc', 10, 5);
        $this->item('Run out', 'pc', 10, 0);
        foreach (range(1, 5) as $n) {
            $this->item("At the level $n", 'pc', 10, 10);
        }

        $lists = $this->lists($this->person('store', 'd2', ['inventory.manage' => 'all']));

        $this->assertSame(['stock'], array_column($lists, 'key'));
        $this->assertSame(7, $lists[0]['count']);
        $this->assertCount(TodayWork::ROWS, $lists[0]['rows']);
        $this->assertSame(['Run out', 'Half left'], array_slice(array_column($lists[0]['rows'], 'title'), 0, 2));
        $this->assertSame(['Out of stock', '5 pc left'], array_slice(array_column($lists[0]['rows'], 'end'), 0, 2));
    }

    public function test_a_manager_sees_late_staff_of_their_department_only(): void
    {
        $manager = $this->person('boss', 'd2', ['attendance.view' => 'department']);
        $this->shift($this->employee('Lito', 'Late', 'd2'), '08:00:00', '2026-12-11 08:34:00');
        $this->shift($this->employee('Nina', 'Notin', 'd2'), '08:00:00', null);
        $this->shift($this->employee('Omar', 'Ontime', 'd2'), '08:00:00', '2026-12-11 07:55:00');
        $this->shift($this->employee('Ella', 'Evening', 'd2'), '16:00:00', null);
        $this->shift($this->employee('Otto', 'Other', 'd1'), '08:00:00', null);

        $today = app(TodayWork::class)->today($manager, strtotime(self::NOW));

        $this->assertSame(['staff'], array_column($today['lists'], 'key'));
        $this->assertSame(['Nina Notin', 'Lito Late'], array_column($today['lists'][0]['rows'], 'title'), 'not in yet comes before late');
        $this->assertSame(['Not in yet', '34 min late'], array_column($today['lists'][0]['rows'], 'end'));
        $this->assertCount(1, $today['todos']);
        $this->assertSame(2, $today['todos'][0]['count']);
        $this->assertSame('danger', $today['todos'][0]['tone']);
        $this->assertStringContainsString('1 not in yet', $today['todos'][0]['note']);
    }

    public function test_people_with_their_own_records_only_or_nothing_to_do_get_no_list(): void
    {
        $this->shift($this->employee('Nina', 'Notin', 'd2'), '08:00:00', null);
        $this->item('Run out', 'pc', 10, 0);

        $nothing = ['lists' => [], 'todos' => []];
        $this->assertSame($nothing, app(TodayWork::class)->today($this->person('self', 'd2', ['attendance.view' => 'own']), strtotime(self::NOW)));
        $this->assertSame($nothing, app(TodayWork::class)->today($this->person('none', 'd2', []), strtotime(self::NOW)));
        $this->assertSame([], $this->lists($this->person('desk', 'd1', ['frontdesk.manage' => 'all'])), 'no guest is due');
    }

    public function test_a_module_that_is_not_installed_does_not_break_the_page(): void
    {
        $this->item('Run out', 'pc', 10, 0);
        $user = $this->person('mixed', 'd1', ['trip.dispatch' => 'all', 'banquet.manage' => 'all', 'inventory.manage' => 'all']);

        $this->assertSame(['stock'], array_column($this->lists($user), 'key'));
    }

    public function test_the_most_urgent_work_comes_first(): void
    {
        $todo = static fn (string $label, string $tone, bool $overdue, bool $approval): array => [
            'label' => $label, 'tone' => $tone, 'overdue' => $overdue, 'approval' => $approval, 'count' => 1,
        ];
        $sorted = DashboardOverview::mostUrgentFirst([
            $todo('reminder', 'info', false, false), $todo('late staff', 'danger', false, false), $todo('overdue approval', 'info', true, true),
        ]);

        $this->assertSame('overdue approval', $sorted[0]['label']);
        $this->assertSame('reminder', $sorted[2]['label']);
    }

    /** @return list<array<string, mixed>> */
    private function lists(User $user): array
    {
        return app(TodayWork::class)->today($user, strtotime(self::NOW))['lists'];
    }

    /** @param array<string, string> $permissions name => scope */
    private function person(string $id, string $department, array $permissions): User
    {
        Db::exec('INSERT INTO users (user_id, username) VALUES (?, ?)', [$id, $id]);
        Db::exec('INSERT INTO roles (role_id, name) VALUES (?, ?)', ["role-$id", $id]);
        Db::exec('INSERT INTO user_roles (role_id, user_id) VALUES (?, ?)', ["role-$id", $id]);
        Db::exec('INSERT INTO employees (employee_id, user_id, first_name, last_name, department_id) VALUES (?, ?, ?, ?, ?)', ["emp-$id", $id, $id, 'User', $department]);
        foreach ($permissions as $name => $scope) {
            Db::exec('INSERT OR IGNORE INTO permissions (permission_id, name) VALUES (?, ?)', [$name, $name]);
            Db::exec('INSERT INTO role_permissions (role_id, permission_id, scope) VALUES (?, ?, ?)', ["role-$id", $name, $scope]);
        }

        return (new User)->forceFill(['user_id' => $id, 'username' => $id, 'is_active' => true]);
    }

    private function employee(string $first, string $last, string $department): string
    {
        Db::exec('INSERT INTO employees (employee_id, first_name, last_name, department_id) VALUES (?, ?, ?, ?)', [$first, $first, $last, $department]);

        return $first;
    }

    private function shift(string $employee, string $starts, ?string $clockIn): void
    {
        Db::exec('INSERT OR IGNORE INTO shifts (shift_id, shift_code, name, start_time, end_time) VALUES (?, ?, ?, ?, ?)', [$starts, $starts, 'Day', $starts, '17:00:00']);
        Db::exec('INSERT INTO employee_schedules (schedule_id, employee_id, work_date, shift_id) VALUES (?, ?, ?, ?)', ["s-$employee", $employee, '2026-12-11', $starts]);
        if ($clockIn !== null) {
            Db::exec('INSERT INTO attendance (attendance_id, schedule_id, user_id, employee_id, clock_in) VALUES (?, ?, ?, ?, ?)', ["a-$employee", "s-$employee", $employee, $employee, $clockIn]);
        }
    }

    private function stay(string $first, string $last, string $status, string $arrival, string $departure, ?string $room): void
    {
        Db::exec('INSERT INTO hotel_guests (guest_id, first_name, last_name) VALUES (?, ?, ?)', [$first, $first, $last]);
        Db::exec('INSERT INTO hotel_reservations (reservation_id, guest_id, type_id, room_id, status, arrival, departure) VALUES (?, ?, ?, ?, ?, ?, ?)',
            ["res-$first", $first, 't1', $room, $status, $arrival, $departure]);
    }

    private function item(string $name, string $unit, int $reorderAt, int $onHand): void
    {
        Db::exec('INSERT INTO inventory_items (item_id, name, unit, reorder_level, is_active) VALUES (?, ?, ?, ?, 1)', [$name, $name, $unit, $reorderAt]);
        Db::exec('INSERT INTO inventory_stock (item_id, qty) VALUES (?, ?)', [$name, $onHand]);
    }

    private function hotelTables(): void
    {
        Schema::create('hotel_guests', function (Blueprint $table): void {
            $table->string('guest_id')->primary();
            $table->string('first_name');
            $table->string('last_name');
        });
        Schema::create('hotel_room_types', function (Blueprint $table): void {
            $table->string('type_id')->primary();
            $table->string('name');
        });
        Schema::create('hotel_rooms', function (Blueprint $table): void {
            $table->string('room_id')->primary();
            $table->string('room_no');
        });
        Schema::create('hotel_reservations', function (Blueprint $table): void {
            $table->string('reservation_id')->primary();
            $table->string('guest_id');
            $table->string('type_id');
            $table->string('room_id')->nullable();
            $table->string('status');
            $table->date('arrival');
            $table->date('departure');
        });
        Db::exec("INSERT INTO hotel_room_types (type_id, name) VALUES ('t1', 'Deluxe Room')");
        Db::exec("INSERT INTO hotel_rooms (room_id, room_no) VALUES ('r1', '101')");
    }

    private function stockTables(): void
    {
        Schema::create('inventory_items', function (Blueprint $table): void {
            $table->string('item_id')->primary();
            $table->string('name');
            $table->string('unit');
            $table->decimal('reorder_level', 10, 2);
            $table->boolean('is_active');
        });
        Schema::create('inventory_stock', function (Blueprint $table): void {
            $table->string('item_id');
            $table->decimal('qty', 10, 2);
        });
    }
}
