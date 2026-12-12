<?php

namespace Tests\Database;

use App\Exceptions\RuleViolation;
use App\Shared\Settings\ConfigurableTypeService;
use App\Support\Db;
use Tests\TestCase;

final class SharedConfigurableTypesTest extends TestCase
{
    use Hr4Parity;

    public function test_every_group_lists_and_counts_like_legacy_and_saves_alike(): void
    {
        $script = <<<'PHP'
            $out['groups'] = array_keys(hr_configurable_type_groups());
            foreach (hr_configurable_type_groups() as $key => $spec) {
                $s = new Atiera\Shared\Settings\ConfigurableTypeService($key, $spec);
                $out['types'][$key] = array_map(static fn (array $t): array => [$t['type_id'], $t['name'], (int) $t['used'], (int) $t['is_active']], $s->types());
            }
            require_once APP_ROOT . '/app/System/audit.php';
            $s = new Atiera\Shared\Settings\ConfigurableTypeService('vehicle_fuel', hr_configurable_type_groups()['vehicle_fuel']);
            $steps = [];
            foreach ([['', 'Parity fuel', '0', true], ['', 'Parity fuel', '0', true], ['', '', '0', true]] as [$id, $name, $order, $active]) {
                try {
                    $steps[] = $s->save($id, ['name' => $name, 'description' => '', 'behavior_key' => '', 'sort_order' => $order], $active);
                } catch (RuntimeException $e) {
                    $steps[] = $e->getMessage();
                }
            }
            $row = hr_one("SELECT name, is_active, sort_order FROM hr_configurable_types WHERE group_key = 'vehicle_fuel' AND name = 'Parity fuel'");
            $steps[] = $s->remove((string) hr_val("SELECT type_id FROM hr_configurable_types WHERE group_key = 'vehicle_fuel' AND name = 'Parity fuel'"));
            $out['steps'] = $steps;
            $out['row'] = $row;
            PHP;
        $expected = $this->legacy('demo.admin', $script);

        $service = app(ConfigurableTypeService::class);
        $this->assertSame($expected['groups'], array_keys(ConfigurableTypeService::GROUPS));
        foreach (ConfigurableTypeService::GROUPS as $key => $spec) {
            $this->assertSame($expected['types'][$key], array_map(static fn (array $t): array => [$t['type_id'], $t['name'], (int) $t['used'], (int) $t['is_active']], $service->types($key)), $key);
        }
        $steps = [];
        foreach ([['', 'Parity fuel', '0', true], ['', 'Parity fuel', '0', true], ['', '', '0', true]] as [$id, $name, $order, $active]) {
            try {
                $steps[] = $service->save('vehicle_fuel', $id, ['name' => $name, 'description' => '', 'behavior_key' => '', 'sort_order' => $order], $active);
            } catch (RuleViolation $e) {
                $steps[] = $e->getMessage();
            }
        }
        $row = Db::one("SELECT name, is_active, sort_order FROM hr_configurable_types WHERE group_key = 'vehicle_fuel' AND name = 'Parity fuel'");
        $steps[] = $service->remove('vehicle_fuel', (string) Db::val("SELECT type_id FROM hr_configurable_types WHERE group_key = 'vehicle_fuel' AND name = 'Parity fuel'"));
        $this->assertSame($expected['steps'], $steps);
        $this->assertEquals($expected['row'], $row);
    }
}
