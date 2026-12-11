<?php

namespace Tests\Database;

use App\Hr4\Loans\LoanTypeService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr4LoanTypesTest extends TestCase
{
    use Hr4Parity;

    public function test_the_list_accounts_and_who_can_open_it_match_legacy(): void
    {
        $expected = $this->legacy('demo.admin', '$s = new Atiera\Hr4\Loans\LoanTypeService(); $out = [$s->all(), $s->accounts(null), $s->accounts("1010")];');
        $this->assertNotEmpty($expected[0]);
        $service = app(LoanTypeService::class);
        $this->assertEquals($expected, [$service->all(), $service->accounts(null), $service->accounts('1010')]);
        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail())->get('/hr4/loans/types')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/loans/types')->where('types', $expected[0])->where('accounts', $expected[1]));
        $this->actingAs(User::where('username', 'demo.employee')->firstOrFail())->get('/hr4/loans/types')->assertForbidden();
    }

    public function test_add_change_lock_deactivate_delete_and_refusals_match_legacy(): void
    {
        $args = ['name' => 'Parity loan '.bin2hex(random_bytes(4)), 'employee' => (string) DB::table('employees')->value('employee_id')];
        $script = <<<'PHP'
            $s = new Atiera\Hr4\Loans\LoanTypeService();
            $out = [$s->save('', ['name' => $args['name'], 'category' => 'Company', 'agency' => 'SSS', 'account_code' => '1120'], true)];
            $id = hr_val('SELECT loan_type_id FROM hr_loan_types WHERE name = ?', [$args['name']]);
            $out[] = $s->save($id, ['name' => $args['name'].' 2', 'category' => 'Government', 'agency' => 'pag-ibig', 'account_code' => '2135'], false);
            $row = $s->find($id); unset($row['loan_type_id'], $row['created_at']); $out[] = $row;
            foreach ([['', 'Company', '', '1120'], ['X', 'Other', '', '1120'], ['X', 'Government', '', '2135'], ['X', 'Company', '', '2135'], ['X', 'Government', 'SSS', '1120'], ['Cash advance', 'Company', '', '1120']] as [$n, $c, $a, $acct]) {
                try { $s->save('', ['name' => $n, 'category' => $c, 'agency' => $a, 'account_code' => $acct], true); } catch (Throwable $e) { $out[] = $e->getMessage(); }
            }
            try { $s->save('missing', [], true); } catch (Throwable $e) { $out[] = $e->getMessage(); }
            $out[] = $s->delete($id);
            $out[] = $s->find($id);
            $usedId = hr_val("SELECT loan_type_id FROM hr_loan_types WHERE name = 'Salary loan'");
            hr_exec("INSERT INTO employee_loans (loan_id, loan_no, employee_id, loan_type, principal, installment, installments) VALUES (?, ?, ?, 'Salary loan', 1000, 500, 2)", [hr_uuid(), 'PARITY-'.substr($args['name'], -8), $args['employee']]);
            $out[] = $s->save($usedId, ['name' => 'Renamed', 'category' => 'Government', 'agency' => 'SSS', 'account_code' => '2115'], false);
            $row = $s->find($usedId); unset($row['loan_type_id'], $row['created_at']); $out[] = $row;
            $out[] = $s->delete($usedId);
            PHP;
        $expected = $this->legacy('demo.admin', $script, $args);

        $s = app(LoanTypeService::class);
        $out = [$s->save('', ['name' => $args['name'], 'category' => 'Company', 'agency' => 'SSS', 'account_code' => '1120'], true)];
        $id = DB::table('hr_loan_types')->where('name', $args['name'])->value('loan_type_id');
        $out[] = $s->save($id, ['name' => $args['name'].' 2', 'category' => 'Government', 'agency' => 'pag-ibig', 'account_code' => '2135'], false);
        $row = $s->find($id);
        unset($row['loan_type_id'], $row['created_at']);
        $out[] = $row;
        foreach ([['', 'Company', '', '1120'], ['X', 'Other', '', '1120'], ['X', 'Government', '', '2135'], ['X', 'Company', '', '2135'], ['X', 'Government', 'SSS', '1120'], ['Cash advance', 'Company', '', '1120']] as [$n, $c, $a, $acct]) {
            try {
                $s->save('', ['name' => $n, 'category' => $c, 'agency' => $a, 'account_code' => $acct], true);
            } catch (\Throwable $e) {
                $out[] = $e->getMessage();
            }
        }
        try {
            $s->save('missing', [], true);
        } catch (\Throwable $e) {
            $out[] = $e->getMessage();
        }
        $out[] = $s->delete($id);
        $out[] = $s->find($id);
        $usedId = DB::table('hr_loan_types')->where('name', 'Salary loan')->value('loan_type_id');
        DB::table('employee_loans')->insert(['loan_id' => (string) Str::uuid(), 'loan_no' => 'PARITY-'.substr($args['name'], -8), 'employee_id' => $args['employee'], 'loan_type' => 'Salary loan', 'principal' => 1000, 'installment' => 500, 'installments' => 2]);
        $out[] = $s->save($usedId, ['name' => 'Renamed', 'category' => 'Government', 'agency' => 'SSS', 'account_code' => '2115'], false);
        $row = $s->find($usedId);
        unset($row['loan_type_id'], $row['created_at']);
        $out[] = $row;
        $out[] = $s->delete($usedId);
        $this->assertEquals($expected, $out);
        $this->assertSame('Pag-IBIG', $out[2]['agency']);
        $this->assertSame(['info', 'This type is used by loan records, so it was deactivated instead of deleted.'], $out[14]);
    }
}
