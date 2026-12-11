<?php

namespace Tests\Database;

use App\Hr4\Compensation\GradeService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr4SalaryGradesTest extends TestCase
{
    use Hr4Parity;

    public function test_grades_positions_and_changes_match_legacy(): void
    {
        $position = (string) DB::table('positions')->value('position_id');
        $script = <<<'PHP'
            $service = new Atiera\Hr4\Compensation\GradeService();
            $out = ['grades' => $service->all(), 'positions' => $service->positions()];
            $service->save('', 'ZZ-PARITY', 'Parity', 12345.67, 23456.78);
            $id = hr_val("SELECT grade_id FROM salary_grades WHERE code = 'ZZ-PARITY'");
            $service->save($id, 'ZZ-PARITY', 'Parity 2', 13000, 13000);
            $service->assign($args['position'], 'ZZ-PARITY');
            $row = $service->find($id); unset($row['grade_id'], $row['created_at']);
            $out['saved'] = $row;
            $out['after'] = array_values(array_filter($service->all(), static fn ($g) => $g['code'] === 'ZZ-PARITY'));
            foreach ($out['after'] as &$g) { unset($g['grade_id'], $g['created_at']); }
            PHP;
        $expected = $this->legacy('demo.admin', $script, ['position' => $position]);
        $service = app(GradeService::class);
        $this->assertNotEmpty($expected['grades']);
        $this->assertEquals($expected['grades'], $service->all());
        $this->assertEquals($expected['positions'], $service->positions());
        $service->save('', 'ZZ-PARITY', 'Parity', 12345.67, 23456.78);
        $id = DB::table('salary_grades')->where('code', 'ZZ-PARITY')->value('grade_id');
        $service->save($id, 'ZZ-PARITY', 'Parity 2', 13000, 13000);
        $service->assign($position, 'ZZ-PARITY');
        $row = $service->find($id);
        unset($row['grade_id'], $row['created_at']);
        $this->assertEquals($expected['saved'], $row);
        $after = array_values(array_filter($service->all(), static fn ($g) => $g['code'] === 'ZZ-PARITY'));
        foreach ($after as &$g) {
            unset($g['grade_id'], $g['created_at']);
        }
        $this->assertEquals($expected['after'], $after);
        DB::rollBack();
        DB::beginTransaction();
        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail())->get('/hr4/compensation/grades')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/compensation/grades')->where('grades', $expected['grades']));
        $this->actingAs(User::where('username', 'demo.employee')->firstOrFail())->get('/hr4/compensation/grades')->assertForbidden();
    }
}
