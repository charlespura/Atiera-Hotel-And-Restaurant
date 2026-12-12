<?php

namespace Tests\Feature\Shared\Employee;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class OrganizationTypesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::create('departments', function (Blueprint $table) {
            $table->string('department_id')->primary();
            $table->string('code')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->dateTime('created_at')->nullable();
        });
        Schema::create('positions', function (Blueprint $table) {
            $table->string('position_id')->primary();
            $table->string('code')->nullable();
            $table->string('title');
            $table->string('grade')->nullable();
            $table->decimal('default_hours_per_week', 6, 2)->nullable();
            $table->string('department_id')->nullable();
            $table->dateTime('created_at')->nullable();
        });
    }

    public function test_only_company_wide_editors_and_old_links(): void
    {
        foreach (['department-type', 'position-type'] as $page) {
            $this->get('/shared/employee/'.$page)->assertRedirect('/index.php');
            $this->get('/shared/employee/'.$page.'.php')->assertRedirect();
        }
        $this->actingAs(Hr4Schema::user('dept', ['employee.edit' => 'department']));
        $this->get('/shared/employee/department-type')->assertForbidden();
        $this->post('/shared/employee/position-type', ['add_position' => '1', 'code' => 'X', 'title' => 'X'])->assertForbidden();
        $this->assertSame(0, DB::table('positions')->count());
        $this->actingAs(Hr4Schema::user('hr', ['employee.edit' => 'all']))->get('/shared/employee/department-type.php')->assertStatus(308)
            ->assertRedirect('/shared/employee/department-type');
    }

    public function test_departments_add_edit_delete(): void
    {
        $this->actingAs(Hr4Schema::user('hr', ['employee.edit' => 'all']));
        $url = '/shared/employee/department-type';
        $this->post($url, ['add_department' => '1', 'code' => 'KIT', 'name' => 'Kitchen', 'description' => 'Hot line'])->assertRedirect($url);
        $id = DB::table('departments')->value('department_id');
        $this->post($url, ['edit_department' => '1', 'id' => $id, 'code' => 'KTN', 'name' => 'Main kitchen', 'description' => ''])->assertRedirect($url);
        $this->assertDatabaseHas('departments', ['department_id' => $id, 'code' => 'KTN', 'name' => 'Main kitchen']);
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->component('shared/employee/department-type')->where('rows.0.name', 'Main kitchen'));
        $this->post($url, ['delete' => $id])->assertRedirect($url);
        $this->assertSame(0, DB::table('departments')->count());
    }

    public function test_positions_for_one_department_or_all(): void
    {
        $this->actingAs(Hr4Schema::user('hr', ['employee.edit' => 'all']));
        DB::table('departments')->insert(['department_id' => 'd1', 'code' => 'KIT', 'name' => 'Kitchen']);
        $url = '/shared/employee/position-type';
        $this->post($url, ['add_position' => '1', 'code' => 'CK', 'title' => 'Cook', 'grade' => 'G2', 'default_hours_per_week' => '40', 'department_id' => 'd1']);
        $this->post($url, ['add_position' => '1', 'code' => 'CL', 'title' => 'Cleaner', 'grade' => '', 'default_hours_per_week' => '', 'department_id' => 'unknown']);
        $this->assertDatabaseHas('positions', ['title' => 'Cook', 'department_id' => 'd1', 'default_hours_per_week' => 40]);
        $this->assertDatabaseHas('positions', ['title' => 'Cleaner', 'department_id' => null]); // an unknown department means every department
        $cook = DB::table('positions')->where('title', 'Cook')->value('position_id');
        $this->post($url, ['edit_position' => '1', 'id' => $cook, 'code' => 'CK', 'title' => 'Line cook', 'grade' => 'G3', 'default_hours_per_week' => '44', 'department_id' => '']);
        $this->assertDatabaseHas('positions', ['position_id' => $cook, 'title' => 'Line cook', 'department_id' => null]);
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->component('shared/employee/position-type')->has('rows', 2)->has('departments', 1));
        $this->post($url, ['delete' => $cook]);
        $this->assertSame(1, DB::table('positions')->count());
    }
}
