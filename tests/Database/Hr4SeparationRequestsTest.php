<?php

namespace Tests\Database;

use App\Hr4\Separation\SeparationService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * The whole separation on MariaDB, legacy against Laravel: record, approve, clearance checks (HR3 and Logistics),
 * exit interview, deductions, the final pay estimate and completing it. Ella's final pay becomes a FIN voucher after
 * her cash advance comes off; Jose's loans take all of his final pay, so the settlement is a journal entry instead.
 */
final class Hr4SeparationRequestsTest extends TestCase
{
    use Hr4Parity;

    private const A = 'emp-employee';    // Ella: one issued asset, a small company loan

    private const B = '68b8078622457';   // Jose: a pending leave request, loans larger than final pay

    private const LAST_DAY = '2026-12-20';

    /** Everything the steps write, read the same way on both sides (ids and timestamps left out). */
    private const READ = [
        "SELECT employee_id, type, reason, last_day, status, filed_by, approved_by, other_deductions, final_pay_amount, final_pay_breakdown, completed_by
           FROM separations WHERE reason LIKE 'Parity %' ORDER BY employee_id",
        "SELECT s.employee_id, c.area, c.status, c.remarks, c.signed_by FROM clearance_items c JOIN separations s ON s.separation_id = c.separation_id
          WHERE s.reason LIKE 'Parity %' ORDER BY s.employee_id, c.area",
        "SELECT s.employee_id, x.main_reason, x.rating_job, x.rating_manager, x.rating_pay, x.would_return, x.comments
           FROM exit_interviews x JOIN separations s ON s.separation_id = x.separation_id WHERE s.reason LIKE 'Parity %' ORDER BY s.employee_id",
        "SELECT e.employee_id, e.status, e.end_date, u.is_active FROM employees e LEFT JOIN users u ON u.user_id = e.user_id
          WHERE e.employee_id IN ('emp-employee', '68b8078622457') ORDER BY e.employee_id",
        "SELECT loan_no, status, review_note FROM employee_loans WHERE loan_no LIKE 'SEPP-%' ORDER BY loan_no",
        "SELECT l.loan_no, d.amount, d.period_id FROM employee_loan_deductions d JOIN employee_loans l ON l.loan_id = d.loan_id
          WHERE l.loan_no LIKE 'SEPP-%' ORDER BY l.loan_no, d.amount",
        "SELECT employee_id, COUNT(*) AS n FROM employee_schedules WHERE employee_id IN ('emp-employee', '68b8078622457') AND work_date > '2026-12-20' GROUP BY employee_id ORDER BY employee_id",
        "SELECT employee_id, change_type, from_department_id, from_position_id, from_salary, effective_date, remarks, changed_by FROM employee_job_history
          WHERE change_type = 'Separation' AND remarks LIKE '%Parity %' ORDER BY employee_id",
        "SELECT s.employee_id, v.payee_type, v.payee_name, v.department_id, v.description, v.gross_amount, v.net_amount, v.status
           FROM fin_vouchers v JOIN separations s ON s.separation_id = v.source_id WHERE v.source_type = 'separations' AND s.reason LIKE 'Parity %' ORDER BY s.employee_id",
        "SELECT s.employee_id, j.description, j.source, j.status, l.account_code, l.debit, l.credit, l.memo
           FROM fin_journal j JOIN fin_journal_lines l ON l.entry_id = j.entry_id JOIN separations s ON s.separation_id = j.source_id
          WHERE j.source = 'Final pay' AND s.reason LIKE 'Parity %' ORDER BY s.employee_id, l.debit DESC",
    ];

    /** Loans for the two employees (both sides start from the same rows). */
    private function rows(): array
    {
        $loan = "INSERT INTO employee_loans (loan_id, loan_no, employee_id, loan_type, principal, installment, installments, reason, status, released_at, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'Parity', ?, ?, '2026-11-01 08:00:00')";

        return [
            [$loan, ['sepp-1', 'SEPP-1', self::A, 'Cash advance', 2000, 500, 4, 'Active', '2026-11-02 09:00:00']],
            [$loan, ['sepp-2', 'SEPP-2', self::B, 'Salary loan', 500000, 25000, 20, 'Active', '2026-11-02 09:00:00']],
            [$loan, ['sepp-3', 'SEPP-3', self::B, 'SSS salary loan', 20000, 1000, 20, 'Active', '2026-11-02 09:00:00']],
            [$loan, ['sepp-4', 'SEPP-4', self::B, 'Cash advance', 1000, 500, 2, 'Pending', null]],
        ];
    }

    public function test_the_whole_separation_matches_legacy(): void
    {
        $args = ['seed' => $this->rows(), 'read' => self::READ, 'a' => self::A, 'b' => self::B, 'last' => self::LAST_DAY];
        $script = <<<'PHP'
            foreach ($args['seed'] as [$sql, $params]) {
                hr_exec($sql, $params);
            }
            $s = new Atiera\Hr4\Separation\SeparationService();
            $me = hr_me()['user_id'];
            $types = $s->types();
            $try = static function (callable $step) { try { return $step(); } catch (RuntimeException $e) { return $e->getMessage(); } };
            $out = ['steps' => []];
            $ids = [];
            foreach ([$args['a'], $args['b']] as $emp) {
                $ids[$emp] = $s->create($emp, 'Resignation', $args['last'], 'Parity '.$emp, $types, $me);
            }
            $out['steps'][] = $try(fn () => $s->create($args['a'], 'Resignation', $args['last'], 'Parity again', $types, $me));
            $out['steps'][] = $try(fn () => $s->create($args['a'], 'Layoff', $args['last'], 'Parity', $types, $me));
            foreach ($ids as $emp => $id) {
                $s->approve($s->find($id), hr_employee($emp), $me);
            }
            $out['steps'][] = $try(fn () => $s->approve($s->find($ids[$args['a']]), hr_employee($args['a']), $me));
            $out['steps'][] = $try(fn () => $s->sign($ids[$args['a']], 'HR3', hr_employee($args['a']), 'Parity ok', $me));
            $out['steps'][] = $try(fn () => $s->sign($ids[$args['a']], 'Logistics', hr_employee($args['a']), '', $me));
            $out['steps'][] = $try(fn () => $s->sign($ids[$args['b']], 'HR3', hr_employee($args['b']), '', $me));
            $out['steps'][] = $try(fn () => $s->complete($s->find($ids[$args['a']]), hr_employee($args['a'])));
            hr_exec("UPDATE clearance_items SET status = 'Cleared', signed_by = ? WHERE status <> 'Cleared' AND separation_id IN (?, ?)", [$me, ...array_values($ids)]);
            $s->saveExitInterview($ids[$args['a']], ['main_reason' => 'Relocation', 'rating_job' => '9', 'rating_manager' => '0', 'rating_pay' => '4', 'comments' => 'Parity'], true);
            $s->saveExitInterview($ids[$args['b']], ['main_reason' => '', 'rating_job' => '3', 'rating_manager' => '3', 'rating_pay' => '3', 'comments' => ''], false);
            $s->setDeductions($ids[$args['a']], 300);
            $s->setDeductions($ids[$args['b']], -50);
            foreach ($ids as $emp => $id) {
                $out['estimate'][] = $s->finalPay($s->find($id), hr_employee($emp));
            }
            foreach ($ids as $emp => $id) {
                $out['total'][] = $s->complete($s->find($id), hr_employee($emp));
            }
            $out['final'] = $s->finalPay($s->find($ids[$args['a']]), hr_employee($args['a']));
            foreach ($args['read'] as $sql) {
                $out['read'][] = hr_all($sql);
            }
            PHP;
        $expected = $this->legacy('demo.admin', $script, $args, ['Hr4/hr4.php', 'Hr4/Loans/loans.php', 'Log1/log1.php', 'Fin/fin.php']);

        foreach ($args['seed'] as [$sql, $params]) {
            DB::statement($sql, $params);
        }
        // Completing deactivates the employee's user row inside this test's open transaction; the audit row (written on
        // its own connection on MySQL) points at that user and would wait on the lock, so it joins this transaction.
        DB::purge('audit');
        DB::extend('audit', fn () => DB::connection('mysql'));
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $this->actingAs($admin);
        $s = app(SeparationService::class);
        $me = (string) $admin->user_id;
        $try = static function (callable $step) {
            try {
                return $step();
            } catch (\RuntimeException $e) {
                return $e->getMessage();
            }
        };
        $employee = fn (string $id) => $s->employee($id);
        $actual = ['steps' => []];
        $ids = [];
        foreach ([self::A, self::B] as $emp) {
            $ids[$emp] = $s->create($emp, 'Resignation', self::LAST_DAY, 'Parity '.$emp, $me);
        }
        $actual['steps'][] = $try(fn () => $s->create(self::A, 'Resignation', self::LAST_DAY, 'Parity again', $me));
        $actual['steps'][] = $try(fn () => $s->create(self::A, 'Layoff', self::LAST_DAY, 'Parity', $me));
        foreach ($ids as $emp => $id) {
            $s->approve($s->find($id), $employee($emp), $me);
        }
        $actual['steps'][] = $try(fn () => $s->approve($s->find($ids[self::A]), $employee(self::A), $me));
        $actual['steps'][] = $try(fn () => $s->sign($ids[self::A], 'HR3', $employee(self::A), 'Parity ok', $me));
        $actual['steps'][] = $try(fn () => $s->sign($ids[self::A], 'Logistics', $employee(self::A), '', $me));
        $actual['steps'][] = $try(fn () => $s->sign($ids[self::B], 'HR3', $employee(self::B), '', $me));
        $actual['steps'][] = $try(fn () => $s->complete($s->find($ids[self::A]), $employee(self::A), $me));
        DB::update("UPDATE clearance_items SET status = 'Cleared', signed_by = ? WHERE status <> 'Cleared' AND separation_id IN (?, ?)", [$me, ...array_values($ids)]);
        $s->saveExitInterview($ids[self::A], ['main_reason' => 'Relocation', 'rating_job' => '9', 'rating_manager' => '0', 'rating_pay' => '4', 'comments' => 'Parity'], true);
        $s->saveExitInterview($ids[self::B], ['main_reason' => '', 'rating_job' => '3', 'rating_manager' => '3', 'rating_pay' => '3', 'comments' => ''], false);
        $s->setDeductions($ids[self::A], 300);
        $s->setDeductions($ids[self::B], -50);
        foreach ($ids as $emp => $id) {
            $actual['estimate'][] = $s->finalPay($s->find($id), $employee($emp));
        }
        $actual['total'][] = $s->complete($s->find($ids[self::A]), $employee(self::A), $me);
        // Jose is completed through the page's own route (step-up already done).
        $name = $employee(self::B)['full_name'];
        $this->withSession(['step_up_until' => time() + 600])->post('/hr4/separation/requests/complete', ['id' => $ids[self::B]])
            ->assertRedirect('/hr4/separation/requests?id='.$ids[self::B])
            ->assertSessionHas('success', $name.' is separated. Final pay '."\u{20B1}".'0.00. Their account is deactivated, so they can no longer sign in or clock in.');
        $actual['total'][] = (float) DB::table('separations')->where('separation_id', $ids[self::B])->value('final_pay_amount');
        $actual['final'] = $s->finalPay($s->find($ids[self::A]), $employee(self::A));
        foreach (self::READ as $sql) {
            $actual['read'][] = \App\Support\Db::all($sql);
        }

        $normal = static function (array $out): array {
            $out = json_decode(json_encode($out), true);
            foreach ($out['read'][0] as &$row) {
                $row['final_pay_breakdown'] = json_decode((string) $row['final_pay_breakdown'], true);
            }
            $out['total'] = array_map('floatval', $out['total']);

            return $out;
        };
        $this->assertEquals($normal($expected), $normal($actual));

        // The scenario reaches every branch: blocked clearance, a voucher, a journal entry, loans closed three ways.
        $this->assertStringStartsWith('Logistics cannot clear yet: still issued ', $actual['steps'][4]);
        $this->assertStringStartsWith('HR3 cannot clear yet: 1 pending leave request(s)', $actual['steps'][5]);
        $this->assertGreaterThan(0, $actual['total'][0]);
        $this->assertEquals(0, $actual['total'][1]);
        $this->assertCount(1, $actual['read'][8]);
        $this->assertNotEmpty($actual['read'][9]);
        $this->assertSame(['Paid', 'Stopped', 'Stopped', 'Cancelled'], array_column($actual['read'][4], 'status'));

        // The completed page shows the recorded final pay and the certificate.
        $this->get('/hr4/separation/requests?coe=1&id='.$ids[self::A])->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/separation/requests')
                ->where('separation.status', 'Completed')
                ->where('finalPay.total', $expected['final']['total'])
                ->where('finalPayVoucher.status', $actual['read'][8][0]['status'])
                ->where('coe.last_day', 'December 20, 2026'));
    }
}
