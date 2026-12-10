<?php

namespace Tests\Database;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr3LeaveRequestsTest extends TestCase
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

    public function test_employee_and_approver_see_their_scoped_leave_requests(): void
    {
        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $manager = User::where('username', 'demo.manager')->firstOrFail();

        $this->actingAs($employee)->get('/hr3/leave/assign-leave')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/leave/assign-leave')->where('tab', 'mine')->where('canRequest', true)->where('isApprover', false));
        $this->actingAs($manager)->get('/hr3/leave/assign-leave?tab=approve')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/leave/assign-leave')->where('tab', 'approve')->where('isApprover', true)->has('requests'));
        $this->actingAs($employee)->get('/hr3/leave/assign-leave.php?tab=mine')->assertRedirect('/hr3/leave/assign-leave?tab=mine');
    }

    public function test_users_without_leave_permissions_cannot_open_the_page(): void
    {
        $user = User::where('username', 'demo.employee')->firstOrFail();
        DB::table('role_permissions')->whereIn('role_id', function ($query) use ($user) {
            $query->select('role_id')->from('user_roles')->where('user_id', $user->user_id);
        })->whereIn('permission_id', function ($query) {
            $query->select('permission_id')->from('permissions')->whereIn('name', ['leave.request', 'leave.approve']);
        })->delete();
        $this->actingAs($user)->get('/hr3/leave/assign-leave')->assertForbidden();
    }
}
