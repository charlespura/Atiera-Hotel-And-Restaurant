<?php

namespace Tests\Database;

use App\Hr4\Benefits\PlanService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr4BenefitTypesTest extends TestCase
{
    use Hr4Parity;

    public function test_the_list_and_who_can_open_it_match_legacy(): void
    {
        $expected = $this->legacy('demo.admin', '$out = (new Atiera\Hr4\Benefits\PlanService())->types();');
        $this->assertNotEmpty($expected);
        $this->assertEquals($expected, app(PlanService::class)->types());
        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail())->get('/hr4/benefits/types')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/benefits/types')->where('types', $expected));
        $this->actingAs(User::where('username', 'demo.employee')->firstOrFail())->get('/hr4/benefits/types')->assertForbidden();
    }

    public function test_add_rename_deactivate_and_delete_match_legacy(): void
    {
        $name = 'Parity type '.bin2hex(random_bytes(4));
        $used = (string) DB::table('benefit_plans')->value('type');
        $script = <<<'PHP'
            $service = new Atiera\Hr4\Benefits\PlanService();
            $out = [$service->saveType('', $args['name'], true)];
            $id = hr_val('SELECT benefit_type_id FROM hr_benefit_types WHERE name = ?', [$args['name']]);
            $out[] = $service->saveType($id, $args['name'].' 2', false);
            $row = $service->findType($id); unset($row['benefit_type_id'], $row['created_at']); $out[] = $row;
            $out[] = $service->deleteType($id);
            $out[] = $service->findType($id);
            $usedId = hr_val('SELECT benefit_type_id FROM hr_benefit_types WHERE name = ?', [$args['used']]);
            try { $service->saveType($usedId, 'Renamed', true); } catch (Throwable $e) { $out[] = $e->getMessage(); }
            $out[] = $service->deleteType($usedId);
            $out[] = (int) hr_val('SELECT is_active FROM hr_benefit_types WHERE benefit_type_id = ?', [$usedId]);
            PHP;
        $expected = $this->legacy('demo.admin', $script, ['name' => $name, 'used' => $used]);

        $service = app(PlanService::class);
        $out = [$service->saveType('', $name, true)];
        $id = DB::table('hr_benefit_types')->where('name', $name)->value('benefit_type_id');
        $out[] = $service->saveType($id, $name.' 2', false);
        $row = $service->findType($id);
        unset($row['benefit_type_id'], $row['created_at']);
        $out[] = $row;
        $out[] = $service->deleteType($id);
        $out[] = $service->findType($id);
        $usedId = DB::table('hr_benefit_types')->where('name', $used)->value('benefit_type_id');
        try {
            $service->saveType($usedId, 'Renamed', true);
        } catch (\Throwable $e) {
            $out[] = $e->getMessage();
        }
        $out[] = $service->deleteType($usedId);
        $out[] = (int) DB::table('hr_benefit_types')->where('benefit_type_id', $usedId)->value('is_active');
        $this->assertEquals($expected, $out);
        $this->assertSame(['info', 'This type is used by benefit plans, so it was deactivated instead of deleted.'], $out[6]);
    }
}
