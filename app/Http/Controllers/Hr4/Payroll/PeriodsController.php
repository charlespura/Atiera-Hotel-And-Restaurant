<?php

namespace App\Http\Controllers\Hr4\Payroll;

use App\Hr3\Timesheet\CutoffService;
use App\Hr4\Payroll\PayrollPeriodService;
use App\Hr4\Payroll\PayrollRules;
use App\Support\Access;
use App\Support\Format;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * HR4 Payroll → Periods (legacy hr4/payroll/periods.php): the list of payroll runs, one run with its payslips, and
 * the buttons Create, Compute, Approve and Send back. The route lets in payroll.run, payroll.approve or
 * payroll.release; creating and computing need payroll.run, approving and sending back need payroll.approve and
 * a fresh step-up (their own routes carry the step-up middleware). Releasing is done in FIN → Payments.
 */
final class PeriodsController
{
    private const BASE = '/hr4/payroll/periods';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, PayrollPeriodService $payroll, CutoffService $cutoff, PayrollRules $rules, Access $access): Response|RedirectResponse
    {
        $user = $request->user();
        $id = $this->text($request, 'id');
        $period = $id !== '' ? $payroll->find($id) : null;
        [$cutoffTone, $cutoffText, $cutoffClosed] = $this->cutoff($period, $cutoff);

        if ($request->isMethod('post')) {
            $action = $this->text($request, 'action');
            abort_if(in_array($action, ['create', 'compute'], true) && ! $access->can($user, 'payroll.run'), 403);
            try {
                if ($action === 'create') {
                    $thirteenth = $this->text($request, 'run_type') === PayrollPeriodService::THIRTEENTH_MONTH;
                    $year = (int) $this->text($request, 'year');
                    $newId = $payroll->create($thirteenth, $year, $this->date($request, 'start_date'), $this->date($request, 'end_date'), $this->date($request, 'pay_date'), $this->text($request, 'name'));

                    return redirect(self::BASE.'?id='.rawurlencode($newId))->with('success', $thirteenth
                        ? "13th-month run for $year created. Compute it after the last regular payroll you want included is released."
                        : 'Payroll period created. Compute it when HR3 timesheets are approved.');
                }
                if (! $period) {
                    throw new RuntimeException('Payroll period not found.');
                }
                if ($action === 'compute') {
                    $totals = $payroll->compute($period, (string) $user->user_id);
                    $warnings = [];
                    if (! empty($totals['unscheduled'])) {
                        $names = $payroll->unscheduled($period['period_id']);
                        $warnings[] = count($names).' employee(s) have no HR3 schedule, attendance or leave in this period but are paid the full salary: '
                            .implode(', ', array_slice($names, 0, 8)).(count($names) > 8 ? ' and others' : '').'. Check them in HR3 before approving.';
                    }
                    if (($totals['unapproved_ot_hours'] ?? 0) > 0) {
                        $warnings[] = sprintf(
                            '%s hour(s) of overtime on timesheets were not paid because no approved overtime request covers them. Employees can file them under HR3 → Overtime, then recompute.',
                            rtrim(rtrim(number_format($totals['unapproved_ot_hours'], 2), '0'), '.')
                        );
                    }
                    $redirect = $this->back($period)->with('success', sprintf('Computed %d payslip(s): gross %s, net %s. Ask an approver (not you) to review.', $totals['count'], Format::money($totals['gross']), Format::money($totals['net'])));

                    return $warnings ? $redirect->with('warning', implode(' ', $warnings)) : $redirect;
                }
                if ($action === 'release') {
                    // Releasing payroll is a payment: FIN → Payments posts the journal entry and releases the payslips.
                    throw new RuntimeException('Payroll is released in FIN → Payments now.');
                }
            } catch (RuntimeException $error) {
                return $this->back($period)->with('danger', $error->getMessage());
            }

            return $this->back($period);
        }

        $payslips = [];
        $totals = null;
        $names = [];
        $pending = 0;
        $pool = null;
        $missing = [];
        $voucher = null;
        if ($period) {
            $payslips = $payroll->payslips($period['period_id']);
            $totals = $payroll->totals($payslips);
            $names = $payroll->stepUsernames($period);
            $pending = $payroll->pendingTimesheets($period);
            if ($period['run_type'] === PayrollPeriodService::REGULAR) {
                $pool = $payroll->serviceChargePool($period['period_id']);
            }
            if ($period['status'] === 'Computed' && $access->can($user, 'payroll.approve')) {
                $missing = $payroll->unscheduled($period['period_id']); // the approver ticks that they checked these people
            }
            if ($period['status'] === 'Approved') {
                $voucher = $payroll->voucher($period['period_id']);
            }
        }
        $trim = static fn ($value): string => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
        $year = (int) date('Y');

        return Inertia::render('hr4/payroll/periods', [
            'period' => $period ? $period + [
                'computed_name' => $names[$period['computed_by']] ?? '',
                'approved_name' => $names[$period['approved_by']] ?? '',
                'released_name' => $names[$period['released_by']] ?? '',
                'year' => (int) substr($period['end_date'], 0, 4),
            ] : null,
            'periods' => $period ? [] : $payroll->all(),
            'payslips' => array_map(static fn (array $p): array => $p + [
                'ot_shown' => $trim($p['overtime_hours']), 'nd_shown' => $trim($p['night_diff_hours']), 'unpaid_shown' => $trim($p['unpaid_leave_days']),
            ], $payslips),
            'totals' => $totals,
            'pendingTimesheets' => $pending,
            'cutoff' => ['tone' => $cutoffTone, 'text' => $cutoffText, 'closed' => $cutoffClosed],
            'pool' => $pool,
            'hr3Missing' => $missing,
            'voucher' => $voucher,
            'thirteenthTaxExempt' => $period && $period['run_type'] === PayrollPeriodService::THIRTEENTH_MONTH ? $rules->setting('thirteenth_month_tax_exempt', 90000) : null,
            'suggested' => $payroll->suggestedDates(),
            'years' => [$year - 1, $year],
            'thirteenthPayDate' => $year.'-12-15',
            'me' => (string) $user->user_id,
            'can' => [
                'run' => $access->can($user, 'payroll.run'),
                'approve' => $access->can($user, 'payroll.approve'),
                'release' => $access->can($user, 'disbursement.release'),
            ],
        ]);
    }

    /** POST approve (route: payroll.approve + step-up "approve payroll"). */
    public function approve(Request $request, PayrollPeriodService $payroll, CutoffService $cutoff): RedirectResponse
    {
        $period = $payroll->find($this->text($request, 'id'));
        try {
            if (! $period) {
                throw new RuntimeException('Payroll period not found.');
            }
            [, $cutoffText, $cutoffClosed] = $this->cutoff($period, $cutoff);
            $payroll->approve($period, (string) $request->user()->user_id, ! empty($request->input('confirm_unscheduled')), $cutoffClosed, $cutoffText);
        } catch (RuntimeException $error) {
            return $this->back($period)->with('danger', $error->getMessage());
        }

        return $this->back($period)->with('success', 'Payroll approved. Finance releases it in FIN → Payments; employees see their payslips after that.');
    }

    /** POST reopen (route: payroll.approve + step-up "send payroll back"). */
    public function reopen(Request $request, PayrollPeriodService $payroll): RedirectResponse
    {
        $period = $payroll->find($this->text($request, 'id'));
        try {
            if (! $period) {
                throw new RuntimeException('Payroll period not found.');
            }
            $payroll->reopen($period);
        } catch (RuntimeException $error) {
            return $this->back($period)->with('danger', $error->getMessage());
        }

        return $this->back($period)->with('info', 'Sent back to Computed for corrections. The FIN payment voucher was cancelled.');
    }

    /**
     * The HR3 → HR4 hand-off: has HR closed the attendance cut-off for a regular period's dates?
     *
     * @return array{0: string, 1: string, 2: bool}
     */
    private function cutoff(?array $period, CutoffService $cutoff): array
    {
        if (! $period || $period['run_type'] !== PayrollPeriodService::REGULAR) {
            return ['', '', true];
        }
        [$tone, $text] = $cutoff->payrollStatus($period['start_date'], $period['end_date']);

        return [$tone, $text, $tone === 'success'];
    }

    private function back(?array $period): RedirectResponse
    {
        return redirect(self::BASE.($period ? '?id='.rawurlencode($period['period_id']) : ''));
    }

    private function text(Request $request, string $key): string
    {
        $value = $request->input($key);

        return is_string($value) ? trim($value) : '';
    }

    /** hr_date_in(): a Y-m-d form value, or null when it is not a valid date. */
    private function date(Request $request, string $key): ?string
    {
        $value = $this->text($request, $key);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
