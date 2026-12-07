<?php
/**
 * HR4 Payroll → Remittances: the monthly SSS, PhilHealth, Pag-IBIG and BIR 1601-C reports and the yearly
 * BIR alphalist, in each agency's column layout (app/Support/remittances.php). Every table has PDF / Excel
 * buttons through the protected exports (report "remittances", identity confirmed). Built from released
 * payslips only. The HR head keeps the employer's registration numbers here.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/remittances.php';
hr_require_any('payroll.run', 'payroll.approve', 'fin.reports.view');
$canEdit = hr_can('payroll.approve');
$isFinContext = hr_get('module') === 'fin';

if (hr_is_post()) {
    hr_csrf_check();
    if (!$canEdit || hr_in('action') !== 'employer') {
        hr_forbidden();
    }
    $before = rem_employer();
    foreach (array_keys($before) as $key) {
        hr_exec('INSERT INTO erp_settings (setting_key, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$key, mb_substr(hr_in($key), 0, 255)]);
    }
    hr_audit('hr4.remittance.employer', [], null, ['before' => $before, 'after' => array_map(static fn ($key) => mb_substr(hr_in($key), 0, 255), array_combine(array_keys($before), array_keys($before)))]);
    hr_flash('success', 'Employer details saved.');
    hr_redirect(hr_self(array_filter(['module' => $isFinContext ? 'fin' : null, 'tab' => hr_get('tab'), 'month' => hr_get('month'), 'year' => hr_get('year')])));
}

$tabs = [
    'sss' => ['SSS contributions (R3)', null], 'sss_loans' => ['SSS loans', null], 'philhealth' => ['PhilHealth RF-1', null],
    'pagibig' => ['Pag-IBIG MCRF', null], 'pagibig_loans' => ['Pag-IBIG loans', null], 'other_loans' => ['Other loans', null],
    'bir' => ['BIR 1601-C', null], 'alphalist' => ['Alphalist (year)', null],
];
$tab = erp_current_tab($tabs);
$month = preg_match('/^\d{4}-\d{2}$/', hr_get('month')) ? hr_get('month') : date('Y-m', strtotime('first day of last month'));
[$from, $to] = rem_month_bounds($month);
$year = (int) (preg_match('/^\d{4}$/', hr_get('year')) ? hr_get('year') : date('Y'));
$isYear = $tab === 'alphalist';
$unreleased = $isYear ? rem_unreleased("$year-01-01", "$year-12-31") : rem_unreleased($from, $to);
$employer = rem_employer();
$period = $isYear ? (string) $year : date('F Y', strtotime($from));
$name = static fn (array $r): string => trim($r['last_name'] . ', ' . $r['first_name'] . ' ' . $r['middle_initial']);
$missing = static fn (string $value): string => $value !== '' ? hr_e($value) : '<span class="hr-muted">missing</span>';

switch ($tab) {
    case 'sss': $rows = rem_sss($from, $to);
        break;
    case 'sss_loans': $rows = rem_loans('SSS', $from, $to);
        break;
    case 'philhealth': $rows = rem_philhealth($from, $to);
        break;
    case 'pagibig': $rows = rem_pagibig($from, $to);
        break;
    case 'pagibig_loans': $rows = rem_loans('Pag-IBIG', $from, $to);
        break;
    case 'other_loans': $rows = rem_loans('Other', $from, $to);
        break;
    case 'bir': $bir = rem_bir_1601c($from, $to);
        $rows = $bir['schedule'];
        break;
    default: $rows = rem_alphalist($year);
}
$total = static fn (string $key): string => hr_money(array_sum(array_column($rows, $key)));
$due = [
    'sss' => 'Pay by the due date for your employer number in the month after (My.SSS / PRN).',
    'sss_loans' => 'Remit with the contributions, using the loan collection list.',
    'philhealth' => 'Pay and file RF-1 through the PhilHealth EPRS by the 15th of the next month.',
    'pagibig' => 'Remit through Pag-IBIG eSRS / Virtual Pag-IBIG by the 15th of the next month.',
    'pagibig_loans' => 'Remit with the contributions (STLRF).',
    'other_loans' => 'Review payroll deductions for configured government loan agencies other than SSS and Pag-IBIG.',
    'bir' => 'File BIR Form 1601-C (eFPS or eBIRForms) by the 10th of the next month; December by January 15.',
    'alphalist' => 'Submit with BIR Form 1604-C by January 31; give each employee a BIR 2316.',
][$tab];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($isFinContext ? 'Government Remittances | ' . $tabs[$tab][0] : 'Remittance reports'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open($isFinContext ? 'Government Remittances | ' . $tabs[$tab][0] : 'Payroll', $isFinContext ? 'fin_remittances' : 'payroll'); ?>

<?php if (!$isFinContext): ?>
  <?= erp_tabs($tabs, $tab, $isYear ? ['year' => $year] : ['month' => $month]) ?>
<?php endif; ?>

<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($tabs[$tab][0]) ?> · <?= hr_e($period) ?></span>
        <form method="get" class="hr-inline-form"><?php if ($isFinContext): ?><input type="hidden" name="module" value="fin"><?php endif; ?><input type="hidden" name="tab" value="<?= hr_e($tab) ?>">
          <?php if ($isYear): ?><input class="hr-input" type="number" name="year" min="2020" max="2100" value="<?= $year ?>" aria-label="Year" style="width:100px">
          <?php else: ?><input class="hr-input" type="month" name="month" value="<?= hr_e($month) ?>" aria-label="Month"><?php endif; ?>
          <button class="ui-button ui-button-secondary" type="submit">Show</button></form></div>
      <dl class="hr-kv">
        <dt>Employer</dt><dd><?= hr_e($employer['employer_name']) ?><?= $employer['employer_address'] ? ' · ' . hr_e($employer['employer_address']) : '' ?></dd>
        <?php if (in_array($tab, ['sss', 'sss_loans'], true)): ?><dt>SSS employer no.</dt><dd><?= $missing($employer['employer_sss_no']) ?></dd><?php endif; ?>
        <?php if ($tab === 'philhealth'): ?><dt>PhilHealth employer no.</dt><dd><?= $missing($employer['employer_philhealth_no']) ?></dd><?php endif; ?>
        <?php if (in_array($tab, ['pagibig', 'pagibig_loans'], true)): ?><dt>Pag-IBIG employer ID</dt><dd><?= $missing($employer['employer_pagibig_no']) ?></dd><?php endif; ?>
        <?php if (in_array($tab, ['bir', 'alphalist'], true)): ?><dt>TIN · RDO</dt><dd><?= $missing($employer['employer_tin']) ?> · <?= $missing($employer['employer_rdo']) ?></dd><?php endif; ?>
        <dt>Filing</dt><dd><?= hr_e($due) ?></dd>
      </dl>
      <?php if ($unreleased): ?>
        <div class="hr-alert hr-alert-warning" style="margin-top:12px">Not included because they are not released yet: <?= hr_e(implode(', ', array_map(static fn ($p) => $p['name'] . ' (' . $p['status'] . ')', $unreleased))) ?>.</div>
      <?php endif; ?>
      <?php if (!rem_full_ids()): ?><p class="hr-muted" style="margin:10px 0 0">Government ID numbers are masked: only people allowed to see them get the full numbers.</p><?php endif; ?>
    </section>

    <?php if ($tab === 'bir'): ?>
    <section class="hr-card">
      <div class="hr-card-title">BIR Form 1601-C · <?= hr_e($period) ?> <small>Monthly remittance return of income taxes withheld on compensation</small></div>
      <div class="ui-table-scroll"><table class="ui-table" data-no-datatable data-export-title="BIR 1601-C <?= hr_e($period) ?>"><thead><tr><th>Line</th><th>Item</th><th class="hr-num">Amount</th></tr></thead><tbody>
      <?php foreach ($bir['lines'] as [$line, $label, $amount]): ?>
        <tr><td data-label="Line"><?= hr_e($line) ?></td><td data-label="Item"><?= hr_e($label) ?></td><td data-label="Amount" class="hr-num"><?= in_array($line, ['22', '27'], true) ? '<strong>' . hr_money($amount) . '</strong>' : hr_money($amount) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <section class="hr-card">
      <div class="hr-card-title"><?= $tab === 'bir' ? 'Schedule per employee' : ($isYear ? 'Alphalist of employees' : 'List') ?> <small><?= count($rows) ?> employee(s)</small></div>
      <div class="ui-table-scroll"><table class="ui-table" data-export-title="<?= hr_e($tabs[$tab][0] . ' ' . $period) ?>">
      <?php if ($tab === 'sss'): ?>
        <thead><tr><th>SS number</th><th>Employee name</th><th class="hr-num">MSC</th><th class="hr-num">SS EE</th><th class="hr-num">SS ER</th><th class="hr-num">EC ER</th><th class="hr-num">MPF EE</th><th class="hr-num">MPF ER</th><th class="hr-num">Total</th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?><tr><td data-label="SS number"><?= $missing($r['sss_no']) ?></td><td data-label="Name"><?= hr_e($name($r)) ?></td><td data-label="MSC" class="hr-num"><?= hr_money($r['msc']) ?></td>
          <td data-label="SS EE" class="hr-num"><?= hr_money($r['ss_ee']) ?></td><td data-label="SS ER" class="hr-num"><?= hr_money($r['ss_er']) ?></td><td data-label="EC" class="hr-num"><?= hr_money($r['ec']) ?></td>
          <td data-label="MPF EE" class="hr-num"><?= hr_money($r['mpf_ee']) ?></td><td data-label="MPF ER" class="hr-num"><?= hr_money($r['mpf_er']) ?></td><td data-label="Total" class="hr-num"><strong><?= hr_money($r['total']) ?></strong></td></tr><?php endforeach; ?>
        </tbody><tfoot><tr><th colspan="3">Total</th><th class="hr-num"><?= $total('ss_ee') ?></th><th class="hr-num"><?= $total('ss_er') ?></th><th class="hr-num"><?= $total('ec') ?></th><th class="hr-num"><?= $total('mpf_ee') ?></th><th class="hr-num"><?= $total('mpf_er') ?></th><th class="hr-num"><?= $total('total') ?></th></tr></tfoot>
      <?php elseif ($tab === 'philhealth'): ?>
        <thead><tr><th>PhilHealth no. (PIN)</th><th>Last name</th><th>First name</th><th>M.I.</th><th class="hr-num">Monthly basic salary</th><th class="hr-num">Personal share</th><th class="hr-num">Employer share</th><th class="hr-num">Total</th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?><tr><td data-label="PIN"><?= $missing($r['philhealth_no']) ?></td><td data-label="Last name"><?= hr_e($r['last_name']) ?></td><td data-label="First name"><?= hr_e($r['first_name']) ?></td><td data-label="M.I."><?= hr_e($r['middle_initial']) ?></td>
          <td data-label="Salary" class="hr-num"><?= hr_money($r['monthly_salary']) ?></td><td data-label="PS" class="hr-num"><?= hr_money($r['ee']) ?></td><td data-label="ES" class="hr-num"><?= hr_money($r['er']) ?></td><td data-label="Total" class="hr-num"><strong><?= hr_money($r['total']) ?></strong></td></tr><?php endforeach; ?>
        </tbody><tfoot><tr><th colspan="5">Total</th><th class="hr-num"><?= $total('ee') ?></th><th class="hr-num"><?= $total('er') ?></th><th class="hr-num"><?= $total('total') ?></th></tr></tfoot>
      <?php elseif ($tab === 'pagibig'): ?>
        <thead><tr><th>Pag-IBIG MID no.</th><th>Last name</th><th>First name</th><th>M.I.</th><th class="hr-num">Monthly compensation</th><th class="hr-num">Employee share</th><th class="hr-num">Employer share</th><th class="hr-num">Total</th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?><tr><td data-label="MID"><?= $missing($r['pagibig_no']) ?></td><td data-label="Last name"><?= hr_e($r['last_name']) ?></td><td data-label="First name"><?= hr_e($r['first_name']) ?></td><td data-label="M.I."><?= hr_e($r['middle_initial']) ?></td>
          <td data-label="Compensation" class="hr-num"><?= hr_money($r['compensation']) ?></td><td data-label="EE" class="hr-num"><?= hr_money($r['ee']) ?></td><td data-label="ER" class="hr-num"><?= hr_money($r['er']) ?></td><td data-label="Total" class="hr-num"><strong><?= hr_money($r['total']) ?></strong></td></tr><?php endforeach; ?>
        </tbody><tfoot><tr><th colspan="5">Total</th><th class="hr-num"><?= $total('ee') ?></th><th class="hr-num"><?= $total('er') ?></th><th class="hr-num"><?= $total('total') ?></th></tr></tfoot>
      <?php elseif (in_array($tab, ['sss_loans', 'pagibig_loans', 'other_loans'], true)): ?>
        <?php $loanIdLabel = $tab === 'sss_loans' ? 'SS number' : ($tab === 'pagibig_loans' ? 'Pag-IBIG MID no.' : 'Employee code'); ?>
        <thead><tr><th><?= hr_e($loanIdLabel) ?></th><th>Employee name</th><th>Loan type</th><?php if ($tab === 'other_loans'): ?><th>Agency</th><?php endif; ?><th>Loan number</th><th class="hr-num">Amount deducted</th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?><tr><td data-label="Number"><?= $missing((string) ($tab === 'sss_loans' ? $r['sss_no'] : ($tab === 'pagibig_loans' ? $r['pagibig_no'] : $r['employee_code']))) ?></td><td data-label="Name"><?= hr_e($name($r)) ?></td><td data-label="Type"><?= hr_e($r['loan_type']) ?></td>
          <?php if ($tab === 'other_loans'): ?><td data-label="Agency"><?= hr_e($r['agency']) ?></td><?php endif; ?>
          <td data-label="Loan number"><?= hr_e($r['reference_no'] ?: $r['loan_no']) ?></td><td data-label="Amount" class="hr-num"><strong><?= hr_money($r['amount']) ?></strong></td></tr><?php endforeach; ?>
        </tbody><tfoot><tr><th colspan="<?= $tab === 'other_loans' ? 5 : 4 ?>">Total</th><th class="hr-num"><?= $total('amount') ?></th></tr></tfoot>
      <?php elseif ($tab === 'bir'): ?>
        <thead><tr><th>TIN</th><th>Employee name</th><th class="hr-num">Compensation</th><th class="hr-num">13th month (exempt)</th><th class="hr-num">SSS/PHIC/HDMF</th><th class="hr-num">Taxable</th><th class="hr-num">Tax withheld</th><th class="hr-num">Adjustment</th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?><tr><td data-label="TIN"><?= $missing($r['tin']) ?></td><td data-label="Name"><?= hr_e($name($r)) ?></td><td data-label="Compensation" class="hr-num"><?= hr_money($r['gross']) ?></td>
          <td data-label="13th month" class="hr-num"><?= hr_money($r['thirteenth_exempt']) ?></td><td data-label="Statutory" class="hr-num"><?= hr_money($r['statutory']) ?></td><td data-label="Taxable" class="hr-num"><?= hr_money($r['taxable']) ?></td>
          <td data-label="Tax" class="hr-num"><?= hr_money($r['tax']) ?></td><td data-label="Adjustment" class="hr-num"><?= hr_money($r['adjustment']) ?></td></tr><?php endforeach; ?>
        </tbody><tfoot><tr><th colspan="2">Total</th><th class="hr-num"><?= $total('gross') ?></th><th class="hr-num"><?= $total('thirteenth_exempt') ?></th><th class="hr-num"><?= $total('statutory') ?></th><th class="hr-num"><?= $total('taxable') ?></th><th class="hr-num"><?= $total('tax') ?></th><th class="hr-num"><?= $total('adjustment') ?></th></tr></tfoot>
      <?php else: ?>
        <thead><tr><th>TIN</th><th>Employee name</th><th>Employed</th><th class="hr-num">Gross compensation</th><th class="hr-num">13th month (exempt)</th><th class="hr-num">SSS/PHIC/HDMF</th><th class="hr-num">Taxable</th><th class="hr-num">Tax due</th><th class="hr-num">Withheld</th><th class="hr-num">Year-end adj.</th><th class="hr-num">Difference</th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?><tr><td data-label="TIN"><?= $missing($r['tin']) ?></td><td data-label="Name"><?= hr_e($name($r)) ?></td><td data-label="Employed"><small><?= hr_date($r['from']) ?> – <?= hr_date($r['to']) ?></small></td>
          <td data-label="Gross" class="hr-num"><?= hr_money($r['gross']) ?></td><td data-label="13th" class="hr-num"><?= hr_money($r['nontaxable_13th']) ?></td><td data-label="Statutory" class="hr-num"><?= hr_money($r['statutory']) ?></td>
          <td data-label="Taxable" class="hr-num"><?= hr_money($r['taxable']) ?></td><td data-label="Tax due" class="hr-num"><?= hr_money($r['tax_due']) ?></td><td data-label="Withheld" class="hr-num"><?= hr_money($r['withheld']) ?></td>
          <td data-label="Adjustment" class="hr-num"><?= hr_money($r['adjustment']) ?></td><td data-label="Difference" class="hr-num"><?= abs($r['difference']) < 0.01 ? hr_money(0) : '<strong>' . hr_money($r['difference']) . '</strong>' ?></td></tr><?php endforeach; ?>
        </tbody><tfoot><tr><th colspan="3">Total</th><th class="hr-num"><?= $total('gross') ?></th><th class="hr-num"><?= $total('nontaxable_13th') ?></th><th class="hr-num"><?= $total('statutory') ?></th><th class="hr-num"><?= $total('taxable') ?></th><th class="hr-num"><?= $total('tax_due') ?></th><th class="hr-num"><?= $total('withheld') ?></th><th class="hr-num"><?= $total('adjustment') ?></th><th class="hr-num"><?= $total('difference') ?></th></tr></tfoot>
      <?php endif; ?>
      <?php if (!$rows): ?><tbody><?= hr_empty(11, 'Nothing for ' . $period . ': no released payroll in that ' . ($isYear ? 'year' : 'month') . '.') ?></tbody><?php endif; ?>
      </table></div>
      <?php if ($tab === 'alphalist'): ?><p class="hr-muted" style="margin:10px 0 0">Difference = tax due − withheld − year-end adjustment. It is zero for everyone the last December payroll adjusted; employees who left during the year are settled in their final pay.</p><?php endif; ?>
    </section>
  </div>

  <aside class="hr-card">
    <div class="hr-card-title">Employer details</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="employer">
      <?php foreach (['employer_name' => 'Registered name', 'employer_address' => 'Registered address', 'employer_tin' => 'TIN', 'employer_rdo' => 'RDO code',
                      'employer_sss_no' => 'SSS employer number', 'employer_philhealth_no' => 'PhilHealth employer number', 'employer_pagibig_no' => 'Pag-IBIG employer ID'] as $key => $label): ?>
        <label class="hr-field"><span><?= hr_e($label) ?></span><input name="<?= hr_e($key) ?>" maxlength="255" value="<?= hr_e($employer[$key]) ?>" <?= $canEdit ? '' : 'readonly' ?>></label>
      <?php endforeach; ?>
      <?php if ($canEdit): ?><button class="ui-button ui-button-primary" type="submit">Save employer details</button><?php else: ?><p class="hr-muted" style="margin:0">Only the HR head (payroll approver) changes these.</p><?php endif; ?>
    </form>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
