<?php

namespace Tests\Database;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class Hr2TrainingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('ATIERA_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Enable ATIERA_MARIADB_TEST for a seeded disposable MariaDB database.');
        }

        config(['database.connections.mysql.database' => 'atiera_db_test']);
        DB::setDefaultConnection('mysql');
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->withoutVite();
    }

    public function test_manager_creates_session_adds_participants_marks_attendance_and_cancels(): void
    {
        $manager = User::findOrFail('user-admin');
        $employeeId = DB::table('employees')->where('user_id', 'user-employee')->value('employee_id');
        $anotherEmployeeId = DB::table('employees')->where('status', 1)->where('employee_id', '<>', $employeeId)->value('employee_id');
        $this->assertNotEmpty($employeeId);
        $this->assertNotEmpty($anotherEmployeeId);

        $this->actingAs($manager)->post('/hr2/training/sessions', [
            'action' => 'create', 'title' => 'Laravel training workflow', 'description' => 'Workflow test',
            'trainer' => 'Test trainer', 'location' => 'Online', 'starts_at' => '2099-02-01T09:00',
            'ends_at' => '2099-02-01T10:00', 'capacity' => 1, 'facility_id' => '',
            'estimated_cost' => 0, 'department_id' => '', 'budget_reason' => '',
        ])->assertRedirect();

        $sessionId = DB::table('training_sessions')->where('title', 'Laravel training workflow')->value('session_id');
        $this->assertNotEmpty($sessionId);
        $base = '/hr2/training/sessions?id='.$sessionId;
        $this->get($base)->assertInertia(fn ($page) => $page->component('hr2/training/sessions')->where('session.session_id', $sessionId));
        $this->post($base, ['action' => 'add_participants', 'employees' => [$employeeId, $anotherEmployeeId]])
            ->assertSessionHas('danger', 'That would exceed the session capacity of 1.');
        $this->assertDatabaseMissing('training_participants', ['session_id' => $sessionId]);

        $this->post($base, ['action' => 'add_participants', 'employees' => [$employeeId]])
            ->assertSessionHas('success', '1 participant(s) added.');
        $this->assertDatabaseHas('training_participants', ['session_id' => $sessionId, 'employee_id' => $employeeId, 'attendance' => 'Invited']);
        $this->post($base, ['action' => 'attendance', 'attendance' => [$employeeId => 'Present']])
            ->assertSessionHas('success', 'Attendance saved.');
        $this->assertDatabaseHas('training_participants', ['session_id' => $sessionId, 'employee_id' => $employeeId, 'attendance' => 'Present']);

        $this->post($base, ['action' => 'cancel'])->assertSessionHas('success', 'Session cancelled. Its room booking and budget commitment were released.');
        $this->assertDatabaseHas('training_sessions', ['session_id' => $sessionId, 'status' => 'Cancelled']);
        $this->assertDatabaseHas('training_participants', ['session_id' => $sessionId, 'employee_id' => $employeeId]);
    }
}
