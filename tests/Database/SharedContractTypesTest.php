<?php

namespace Tests\Database;

use App\Shared\Employee\ContractTypeService;
use App\Support\Db;
use Tests\TestCase;

final class SharedContractTypesTest extends TestCase
{
    use Hr4Parity;

    public function test_list_save_and_delete_match_legacy(): void
    {
        $args = ['name' => 'Parity type '.bin2hex(random_bytes(4))];
        $script = <<<'PHP'
            $s = new Atiera\Shared\Employee\ContractTypeService();
            $out = ['all' => $s->all()];
            $try = static function (callable $step) { try { return $step(); } catch (Throwable $e) { return $e->getMessage(); } };
            $out['steps'][] = $try(fn () => $s->save('', $args['name'], 'Parity', true, true));
            $id = hr_val('SELECT contract_type_id FROM contract_types WHERE name = ?', [$args['name']]);
            $out['steps'][] = $try(fn () => $s->save($id, $args['name'].' 2', '', true, false));
            $out['steps'][] = $try(fn () => $s->save('', '', '', false, true));
            $system = hr_val("SELECT contract_type_id FROM contract_types WHERE system_key IS NOT NULL LIMIT 1");
            $out['steps'][] = $try(fn () => $s->save($system, 'Renamed', '', false, true));
            $out['steps'][] = $try(fn () => $s->delete($system));
            $used = hr_val('SELECT contract_type_id FROM employees WHERE contract_type_id IS NOT NULL AND contract_type_id NOT IN (SELECT contract_type_id FROM contract_types WHERE system_key IS NOT NULL) LIMIT 1');
            $out['steps'][] = $used ? $s->delete($used) : 'none used';
            $out['steps'][] = $s->delete($id);
            $out['after'] = $s->all();
            PHP;
        $expected = $this->legacy('demo.admin', $script, $args);

        $s = app(ContractTypeService::class);
        $actual = ['all' => $s->all()];
        $try = static function (callable $step) {
            try {
                return $step();
            } catch (\Throwable $e) {
                return $e->getMessage();
            }
        };
        $actual['steps'][] = $try(fn () => $s->save('', $args['name'], 'Parity', true, true));
        $id = (string) Db::val('SELECT contract_type_id FROM contract_types WHERE name = ?', [$args['name']]);
        $actual['steps'][] = $try(fn () => $s->save($id, $args['name'].' 2', '', true, false));
        $actual['steps'][] = $try(fn () => $s->save('', '', '', false, true));
        $system = (string) Db::val('SELECT contract_type_id FROM contract_types WHERE system_key IS NOT NULL LIMIT 1');
        $actual['steps'][] = $try(fn () => $s->save($system, 'Renamed', '', false, true));
        $actual['steps'][] = $try(fn () => $s->delete($system));
        $used = Db::val('SELECT contract_type_id FROM employees WHERE contract_type_id IS NOT NULL AND contract_type_id NOT IN (SELECT contract_type_id FROM contract_types WHERE system_key IS NOT NULL) LIMIT 1');
        $actual['steps'][] = $used ? $s->delete((string) $used) : 'none used';
        $actual['steps'][] = $s->delete($id);
        $actual['after'] = $s->all();

        $this->assertNotEmpty($expected['all']);
        $this->assertEquals($expected, json_decode(json_encode($actual), true));
    }
}
