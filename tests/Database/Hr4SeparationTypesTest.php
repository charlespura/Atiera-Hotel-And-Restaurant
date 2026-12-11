<?php

namespace Tests\Database;

use App\Hr4\Separation\TypeService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr4SeparationTypesTest extends TestCase
{
    use Hr4Parity;

    public function test_the_list_and_who_can_open_it_match_legacy(): void
    {
        $expected = $this->legacy('demo.admin', '$out = (new Atiera\Hr4\Separation\TypeService())->all();');
        $this->assertNotEmpty($expected);
        $this->assertEquals($expected, app(TypeService::class)->all());
        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail())->get('/hr4/separation/types')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/separation/types')->where('types', $expected));
        $this->actingAs(User::where('username', 'demo.employee')->firstOrFail())->get('/hr4/separation/types')->assertForbidden();
    }

    public function test_add_rename_deactivate_delete_and_workflow_types_match_legacy(): void
    {
        $args = [
            'name' => 'Parity type '.bin2hex(random_bytes(4)),
            'employee' => (string) DB::table('employees')->value('employee_id'),
            'filer' => (string) DB::table('users')->where('username', 'demo.admin')->value('user_id'),
        ];
        $script = <<<'PHP'
            $service = new Atiera\Hr4\Separation\TypeService();
            $out = [$service->save('', $args['name'], true)];
            $id = hr_val('SELECT separation_type_id FROM hr_separation_types WHERE name = ?', [$args['name']]);
            $out[] = $service->save($id, $args['name'].' 2', false);
            $row = $service->find($id); unset($row['separation_type_id'], $row['created_at']); $out[] = $row;
            $out[] = $service->delete($id);
            $out[] = $service->find($id);
            $usedId = hr_val("SELECT separation_type_id FROM hr_separation_types WHERE name = 'Termination'");
            hr_exec("INSERT INTO separations (separation_id, employee_id, type, reason, last_day, filed_by) VALUES (?, ?, 'Termination', 'Parity', CURDATE(), ?)", [hr_uuid(), $args['employee'], $args['filer']]);
            try { $service->save($usedId, 'Renamed', true); } catch (Throwable $e) { $out[] = $e->getMessage(); }
            $out[] = $service->delete($usedId);
            $out[] = (int) hr_val('SELECT is_active FROM hr_separation_types WHERE separation_type_id = ?', [$usedId]);
            $systemId = hr_val("SELECT separation_type_id FROM hr_separation_types WHERE system_key = 'resignation'");
            $out[] = $service->save($systemId, 'Resignation', false);
            $out[] = (int) hr_val('SELECT is_active FROM hr_separation_types WHERE separation_type_id = ?', [$systemId]);
            try { $service->delete($systemId); } catch (Throwable $e) { $out[] = $e->getMessage(); }
            PHP;
        $expected = $this->legacy('demo.admin', $script, $args);

        $service = app(TypeService::class);
        $out = [$service->save('', $args['name'], true)];
        $id = DB::table('hr_separation_types')->where('name', $args['name'])->value('separation_type_id');
        $out[] = $service->save($id, $args['name'].' 2', false);
        $row = $service->find($id);
        unset($row['separation_type_id'], $row['created_at']);
        $out[] = $row;
        $out[] = $service->delete($id);
        $out[] = $service->find($id);
        $usedId = DB::table('hr_separation_types')->where('name', 'Termination')->value('separation_type_id');
        DB::table('separations')->insert(['separation_id' => (string) Str::uuid(), 'employee_id' => $args['employee'], 'type' => 'Termination', 'reason' => 'Parity', 'last_day' => now()->toDateString(), 'filed_by' => $args['filer']]);
        try {
            $service->save($usedId, 'Renamed', true);
        } catch (\Throwable $e) {
            $out[] = $e->getMessage();
        }
        $out[] = $service->delete($usedId);
        $out[] = (int) DB::table('hr_separation_types')->where('separation_type_id', $usedId)->value('is_active');
        $systemId = DB::table('hr_separation_types')->where('system_key', 'resignation')->value('separation_type_id');
        $out[] = $service->save($systemId, 'Resignation', false);
        $out[] = (int) DB::table('hr_separation_types')->where('separation_type_id', $systemId)->value('is_active');
        try {
            $service->delete($systemId);
        } catch (\Throwable $e) {
            $out[] = $e->getMessage();
        }
        $this->assertEquals($expected, $out);
        $this->assertSame(['info', 'This type is used by separation records, so it was deactivated instead of deleted.'], $out[6]);
        $this->assertSame(1, $out[9]);
    }
}
