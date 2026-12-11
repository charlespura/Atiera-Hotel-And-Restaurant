<?php

namespace Tests\Database;

use App\Hr4\Loans\LoanService;
use App\Models\User;
use App\Support\Me;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr4LoanRequestsTest extends TestCase
{
    use Hr4Parity;

    public function test_decisions_cancel_stop_government_loans_and_lists_match_legacy(): void
    {
        $args = ['employee' => 'emp-employee', 'other' => 'emp-cook'];
        $script = <<<'PHP'
            $s = new Atiera\Hr4\Loans\LoanService(); $me = hr_me();
            foreach ([['parity-l1', $args['employee'], 'Pending'], ['parity-l2', $args['other'], 'Pending'], ['parity-l3', $args['other'], 'Active']] as [$id, $emp, $status]) {
                hr_exec("INSERT INTO employee_loans (loan_id, loan_no, employee_id, loan_type, principal, installment, installments, reason, status, created_at) VALUES (?, ?, ?, 'Cash advance', 1500, 750, 2, 'Parity', ?, '2026-12-01 08:00:00')", [$id, strtoupper($id), $emp, $status]);
            }
            $out = ['queues' => $s->approvalQueues()];
            $out['approve'] = $s->decide($s->find('parity-l1'), 'approve', '', $me);
            try { $s->decide($s->find('parity-l2'), 'reject', '', $me); } catch (Throwable $e) { $out['refused'] = $e->getMessage(); }
            $out['reject'] = $s->decide($s->find('parity-l2'), 'reject', 'Too soon', $me);
            $out['voucher'] = hr_one("SELECT voucher_no, payee_type, payee_name, department_id, description, gross_amount, net_amount, status FROM fin_vouchers WHERE source_type = 'employee_loans' AND source_id = 'parity-l1'");
            $s->cancel($s->find('parity-l1'), '');
            $out['voided'] = hr_val("SELECT status FROM fin_vouchers WHERE source_type = 'employee_loans' AND source_id = 'parity-l1'");
            $s->stop($s->find('parity-l3'), 'Paid at the cashier');
            $out['gov'] = $s->addGovernment(['employee_id' => $args['other'], 'loan_type' => 'SSS salary loan', 'monthly' => 1000.5, 'months' => 24, 'start' => '2026-12-15', 'reference' => 'PARITY-SSS'], array_column(loan_types('Government'), 'name'), $me);
            try { $s->addGovernment(['employee_id' => $args['other'], 'loan_type' => 'SSS salary loan', 'monthly' => 1000.5, 'months' => 24, 'start' => '2026-12-15', 'reference' => 'PARITY-SSS'], array_column(loan_types('Government'), 'name'), $me); } catch (Throwable $e) { $out['duplicate'] = $e->getMessage(); }
            $out['rows'] = hr_all("SELECT loan_no, employee_id, loan_type, principal, installment, installments, reference_no, start_date, status, requested_by, reviewed_by, review_note, reviewed_at IS NOT NULL AS reviewed, closed_at IS NOT NULL AS closed FROM employee_loans WHERE loan_id LIKE 'parity-%' OR reference_no = 'PARITY-SSS' ORDER BY loan_no");
            $out['told'] = hr_all("SELECT recipient_role, recipient_id, source_table, title, message FROM notifications WHERE (source_table = 'employee_loans' AND (source_id LIKE 'parity-%' OR source_id IN (SELECT loan_id FROM employee_loans WHERE reference_no = 'PARITY-SSS'))) OR (source_table = 'fin_vouchers' AND title = 'Loan approved: ready to pay out') ORDER BY title, recipient_id, message");
            $strip = static fn (array $rows) => array_map(static function ($r) { unset($r['loan_id'], $r['created_at'], $r['reviewed_at'], $r['closed_at'], $r['loan_no']); return $r; }, $rows);
            $out['all'] = $strip($s->list('loan.manage', 'all'));
            $out['open'] = $strip($s->list('loan.manage', 'open'));
            $out['closed'] = $strip($s->list('loan.approve', 'closed'));
            $out['outstanding'] = $s->outstanding();
            PHP;
        $expected = $this->legacy('demo.admin', $script, $args, ['Hr4/Loans/loans.php', 'Fin/fin.php']);

        $user = User::where('username', 'demo.admin')->firstOrFail();
        $this->actingAs($user);
        $me = Me::of($user);
        $s = app(LoanService::class);
        foreach ([['parity-l1', $args['employee'], 'Pending'], ['parity-l2', $args['other'], 'Pending'], ['parity-l3', $args['other'], 'Active']] as [$id, $emp, $status]) {
            DB::insert("INSERT INTO employee_loans (loan_id, loan_no, employee_id, loan_type, principal, installment, installments, reason, status, created_at) VALUES (?, ?, ?, 'Cash advance', 1500, 750, 2, 'Parity', ?, '2026-12-01 08:00:00')", [$id, strtoupper($id), $emp, $status]);
        }
        $out = ['queues' => $s->approvalQueues($user)];
        $out['approve'] = $s->decide($s->find('parity-l1'), 'approve', '', $me);
        try {
            $s->decide($s->find('parity-l2'), 'reject', '', $me);
        } catch (\Throwable $e) {
            $out['refused'] = $e->getMessage();
        }
        $out['reject'] = $s->decide($s->find('parity-l2'), 'reject', 'Too soon', $me);
        $out['voucher'] = (array) DB::selectOne("SELECT voucher_no, payee_type, payee_name, department_id, description, gross_amount, net_amount, status FROM fin_vouchers WHERE source_type = 'employee_loans' AND source_id = 'parity-l1'");
        $s->cancel($s->find('parity-l1'), '');
        $out['voided'] = DB::table('fin_vouchers')->where('source_type', 'employee_loans')->where('source_id', 'parity-l1')->value('status');
        $s->stop($s->find('parity-l3'), 'Paid at the cashier');
        $gov = array_column($s->types('Government'), 'name');
        $in = ['employee_id' => $args['other'], 'loan_type' => 'SSS salary loan', 'monthly' => 1000.5, 'months' => 24, 'start' => '2026-12-15', 'reference' => 'PARITY-SSS'];
        $out['gov'] = $s->addGovernment($user, $in, $gov, $me);
        try {
            $s->addGovernment($user, $in, $gov, $me);
        } catch (\Throwable $e) {
            $out['duplicate'] = $e->getMessage();
        }
        $rows = fn (string $sql) => array_map(fn ($r) => (array) $r, DB::select($sql));
        $out['rows'] = $rows("SELECT loan_no, employee_id, loan_type, principal, installment, installments, reference_no, start_date, status, requested_by, reviewed_by, review_note, reviewed_at IS NOT NULL AS reviewed, closed_at IS NOT NULL AS closed FROM employee_loans WHERE loan_id LIKE 'parity-%' OR reference_no = 'PARITY-SSS' ORDER BY loan_no");
        $out['told'] = $rows("SELECT recipient_role, recipient_id, source_table, title, message FROM notifications WHERE (source_table = 'employee_loans' AND (source_id LIKE 'parity-%' OR source_id IN (SELECT loan_id FROM employee_loans WHERE reference_no = 'PARITY-SSS'))) OR (source_table = 'fin_vouchers' AND title = 'Loan approved: ready to pay out') ORDER BY title, recipient_id, message");
        $strip = static fn (array $rows) => array_map(static function ($r) {
            unset($r['loan_id'], $r['created_at'], $r['reviewed_at'], $r['closed_at'], $r['loan_no']);

            return $r;
        }, $rows);
        $out['all'] = $strip($s->list($user, 'loan.manage', 'all'));
        $out['open'] = $strip($s->list($user, 'loan.manage', 'open'));
        $out['closed'] = $strip($s->list($user, 'loan.approve', 'closed'));
        $out['outstanding'] = $s->outstanding();

        $this->assertNotEmpty($expected['voucher']);
        $this->assertSame('Void', $expected['voided']);
        $this->assertCount(4, $expected['rows']);
        $this->assertNotEmpty($expected['told']);
        $this->assertEquals($expected, $out);
    }

    public function test_the_page_shows_the_same_lists_as_legacy(): void
    {
        $script = '$s = new Atiera\Hr4\Loans\LoanService(); $out = [$s->approvalQueues(), $s->list("loan.manage", "open"), $s->outstanding(), array_column(loan_types("Government"), "name")];';
        [[$queue, $approved], $all, $outstanding, $types] = $this->legacy('demo.admin', $script, [], ['Hr4/Loans/loans.php', 'Fin/fin.php']);
        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail())->get('/hr4/loans/requests')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/loans/requests')->where('queue', $queue)->where('approved', $approved)
                ->where('all', $all)->where('outstanding', $outstanding)->where('governmentLoanTypes', $types)->where('canManageTypes', true));
        $this->actingAs(User::where('username', 'demo.employee')->firstOrFail())->get('/hr4/loans/requests')->assertForbidden();
    }
}
