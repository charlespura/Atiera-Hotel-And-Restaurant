<?php

namespace Tests\Feature\Hr4\Compensation;

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class SalaryGradesTest extends TestCase
{
    private string $base = '/hr4/compensation/grades';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::compensation();
        DB::table('departments')->insert(['department_id' => 'd1', 'name' => 'Rooms']);
        DB::table('positions')->insert([['position_id' => 'p1', 'title' => 'Clerk', 'grade' => 'SG-1', 'department_id' => 'd1'], ['position_id' => 'p2', 'title' => 'Agent', 'grade' => null, 'department_id' => null]]);
        DB::table('employees')->insert([
            ['employee_id' => 'e1', 'position_id' => 'p1', 'salary_amount' => 15000, 'status' => 1],
            ['employee_id' => 'e2', 'position_id' => 'p1', 'salary_amount' => 30000, 'status' => 2],
            ['employee_id' => 'e3', 'position_id' => 'p1', 'salary_amount' => 99000, 'status' => 3],
        ]);
    }

    public function test_either_compensation_permission_opens_and_edits_it(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none'))->get($this->base)->assertForbidden();
        $this->actingAs(Hr4Schema::user('approver', ['compensation.approve' => 'all']))->get($this->base)->assertOk();
        $this->actingAs(Hr4Schema::user('manager', ['compensation.manage' => 'department']));
        DB::table('salary_grades')->insert(['grade_id' => 'g1', 'code' => 'SG-1', 'name' => 'Entry', 'min_salary' => 14000, 'max_salary' => 20000]);
        $this->get($this->base.'?edit=g1')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/compensation/grades')
            ->where('codes', ['SG-1'])->where('editing.code', 'SG-1')
            ->where('grades.0.positions', 1)->where('grades.0.employees', 2)->where('grades.0.outside', 1)
            ->where('positions.0.title', 'Agent')->where('positions.1.department_name', 'Rooms'));
    }

    public function test_grades_are_saved_checked_and_assigned_like_before(): void
    {
        $this->actingAs(Hr4Schema::user('manager', ['compensation.manage' => 'all']));
        $grade = ['action' => 'save', 'code' => 'SG-2', 'name' => 'Senior', 'min_salary' => '20000', 'max_salary' => '30000'];
        $this->post($this->base, $grade)->assertRedirect($this->base)->assertSessionHas('success', 'Salary grade saved.');
        $this->from($this->base.'?edit=new')->post($this->base, $grade)->assertRedirect($this->base.'?edit=new')->assertSessionHasErrors(['code' => 'That grade code already exists.']);
        foreach ([['code' => ''], ['min_salary' => '0'], ['max_salary' => '100']] as $bad) {
            $this->post($this->base, array_merge($grade, ['code' => 'SG-3'], $bad))->assertSessionHasErrors(['code' => 'Enter a code, name and a valid salary range.']);
        }
        $id = DB::table('salary_grades')->value('grade_id');
        $this->post($this->base, array_merge($grade, ['grade_id' => $id, 'name' => 'Senior 2']))->assertSessionHas('success');
        $this->assertDatabaseHas('salary_grades', ['grade_id' => $id, 'name' => 'Senior 2']);
        $this->post($this->base, ['action' => 'assign', 'position_id' => 'p2', 'grade' => 'SG-2'])->assertSessionHas('success', 'Position grade updated.');
        $this->assertDatabaseHas('positions', ['position_id' => 'p2', 'grade' => 'SG-2']);
        $this->post($this->base, ['action' => 'assign', 'position_id' => 'p2', 'grade' => ''])->assertSessionHas('success');
        $this->assertDatabaseHas('positions', ['position_id' => 'p2', 'grade' => null]);
        $this->get($this->base.'.php?edit=new')->assertStatus(308)->assertRedirect($this->base.'?edit=new');
    }
}
