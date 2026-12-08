<?php

/**
 * FIN Financials helpers, shared with LOG1 and the HR modules.
 *
 *   erp_setting(), erp_next_no(), erp_tx()   settings, document numbers, nested-safe transactions
 *   fin_post()                               the ONE place a journal entry is written; every module that
 *                                            moves money calls it, so the books always match the modules
 *   fin_budget_*()                           budget check, commitments and actual spending
 *   fin_sync_hr_vouchers()                   approved payroll, claims, final pay and company loans become payment vouchers
 *   fin_release_voucher()                    paying a voucher updates HR / LOG1 and posts the entry
 *
 * Tables: database/migrations/20261127_logistics1_financials.sql (employee database).
 */
require_once dirname(__DIR__) . '/Support/system/hr.php';
require_once dirname(__DIR__) . '/Support/hr4/loans.php';

const FIN_ACCOUNT_TYPES = ['Asset', 'Liability', 'Equity', 'Revenue', 'Expense'];
const FIN_PAY_METHODS = ['Bank transfer', 'Check', 'Cash', 'E-wallet'];

/* ======================================================================
 * Settings, numbering, transactions
 * ==================================================================== */

function erp_setting(string $key, string $default = ''): string
{
    static $settings = null;
    if ($settings === null) {
        $settings = array_column(hr_all('SELECT setting_key, value FROM erp_settings'), 'value', 'setting_key');
    }
    return (string) ($settings[$key] ?? $default);
}

function erp_amount_setting(string $key, float $default): float
{
    $value = erp_setting($key, (string) $default);
    return is_numeric($value) ? (float) $value : $default;
}

/** Next document number for this year, e.g. PR-2026-0001 (JE uses six digits). Safe under concurrent use. */
function erp_next_no(string $prefix): string
{
    $year = (int) date('Y');
    hr_exec('INSERT INTO erp_sequences (prefix, year, last_no) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)', [$prefix, $year]);
    $number = (int) hr_db()->insert_id; // 0 when the row was just created with 1
    return sprintf('%s-%d-%0' . ($prefix === 'JE' ? 6 : 4) . 'd', $prefix, $year, $number > 0 ? $number : 1);
}

/** Like hr_tx(), but an inner call joins the outer transaction instead of committing it early. */
function erp_tx(callable $fn)
{
    static $depth = 0;
    if ($depth > 0) {
        return $fn();
    }
    $db = hr_db();
    $depth++;
    $db->begin_transaction();
    try {
        $result = $fn();
        $db->commit();
        return $result;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    } finally {
        $depth--;
    }
}

/** Round to centavos. */
function fin_round($value): float
{
    return round((float) $value + 0.0, 2);
}

/** VAT on a net amount for a VAT-registered party. */
function fin_vat(float $net, bool $vatRegistered = true): float
{
    return $vatRegistered ? fin_round($net * erp_amount_setting('vat_rate', 0.12)) : 0.0;
}

/** [net, VAT] of a VAT-inclusive amount (guest prices: rooms, menu, transfers, banquets). */
function fin_vat_split(float $inclusive): array
{
    $net = fin_round($inclusive / (1 + erp_amount_setting('vat_rate', 0.12)));
    return [$net, fin_round($inclusive - $net)];
}

/* ======================================================================
 * Chart of accounts
 * ==================================================================== */

function fin_accounts(array $types = [], bool $activeOnly = true): array
{
    $where = $activeOnly ? ['is_active = 1'] : ['1 = 1'];
    $params = [];
    if ($types) {
        $where[] = 'type IN (' . implode(', ', array_fill(0, count($types), '?')) . ')';
        $params = $types;
    }
    return hr_all('SELECT * FROM fin_accounts WHERE ' . implode(' AND ', $where) . ' ORDER BY account_code', $params);
}

function fin_account_options($selected = null, array $types = [], bool $blank = true, string $blankLabel = 'Select account…'): string
{
    $map = [];
    foreach (fin_accounts($types) as $account) {
        $map[$account['account_code']] = $account['account_code'] . ' · ' . $account['name'];
    }
    return hr_options_map($map, $selected, $blank, $blankLabel);
}

function fin_cash_account_options($selected = '1010'): string
{
    $map = [];
    foreach (hr_all('SELECT account_code, name FROM fin_accounts WHERE is_cash = 1 AND is_active = 1 ORDER BY account_code') as $account) {
        $map[$account['account_code']] = $account['account_code'] . ' · ' . $account['name'];
    }
    return hr_options_map($map, $selected);
}

function fin_account_name(string $code): string
{
    static $names = null;
    if ($names === null) {
        $names = array_column(hr_all('SELECT account_code, name FROM fin_accounts'), 'name', 'account_code');
    }
    return $names[$code] ?? $code;
}

function fin_is_cash_account(string $code): bool
{
    return (bool) hr_val('SELECT 1 FROM fin_accounts WHERE account_code = ? AND is_cash = 1 AND is_active = 1', [$code]);
}

/* ======================================================================
 * Journal
 * ==================================================================== */

/** One debit line for fin_post(). */
function fin_dr(string $account, $amount, ?string $departmentId = null, ?string $memo = null): array
{
    return ['account' => $account, 'debit' => fin_round($amount), 'credit' => 0.0, 'department_id' => $departmentId, 'memo' => $memo];
}

/** One credit line for fin_post(). */
function fin_cr(string $account, $amount, ?string $departmentId = null, ?string $memo = null): array
{
    return ['account' => $account, 'debit' => 0.0, 'credit' => fin_round($amount), 'department_id' => $departmentId, 'memo' => $memo];
}

/**
 * Write one balanced journal entry and return its id.
 * $lines: fin_dr()/fin_cr() rows. A negative debit is turned into a credit (and the other way round),
 * and zero lines are dropped. System entries ($sourceId given) are written once per event: posting
 * the same event again returns the existing entry instead of doubling the books.
 * $status 'Draft' is for manual entries waiting for a second person (see fin/financials/ledger.php).
 */
function fin_post(string $source, ?string $sourceId, string $date, string $description, array $lines, string $status = 'Posted', ?string $createdBy = null): string
{
    if ($sourceId !== null) {
        $existing = hr_val('SELECT entry_id FROM fin_journal WHERE source = ? AND source_id = ?', [$source, $sourceId]);
        if ($existing) {
            return (string) $existing;
        }
    }
    $clean = [];
    $debits = 0.0;
    $credits = 0.0;
    foreach ($lines as $line) {
        $debit = fin_round($line['debit'] ?? 0) - fin_round(($line['credit'] ?? 0));
        if (abs($debit) < 0.005) {
            continue;
        }
        $row = [
            'account' => (string) $line['account'],
            'debit' => $debit > 0 ? $debit : 0.0,
            'credit' => $debit < 0 ? -$debit : 0.0,
            'department_id' => ($line['department_id'] ?? null) ?: null,
            'memo' => isset($line['memo']) && $line['memo'] !== null ? mb_substr((string) $line['memo'], 0, 255) : null,
        ];
        $debits += $row['debit'];
        $credits += $row['credit'];
        $clean[] = $row;
    }
    if (!$clean) {
        throw new RuntimeException('The journal entry has no amounts.');
    }
    if (abs($debits - $credits) >= 0.005) {
        throw new RuntimeException(sprintf('The journal entry does not balance: debits %s, credits %s.', hr_money($debits), hr_money($credits)));
    }
    $codes = array_values(array_unique(array_column($clean, 'account')));
    $known = array_column(hr_all('SELECT account_code FROM fin_accounts WHERE is_active = 1 AND account_code IN (' . implode(', ', array_fill(0, count($codes), '?')) . ')', $codes), 'account_code');
    if ($missing = array_diff($codes, $known)) {
        throw new RuntimeException('Unknown or inactive account: ' . implode(', ', $missing) . '. Check the chart of accounts.');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        throw new RuntimeException('Enter a valid journal date.');
    }

    return erp_tx(static function () use ($source, $sourceId, $date, $description, $clean, $status, $createdBy) {
        $id = hr_uuid();
        $posted = $status === 'Posted';
        hr_exec(
            'INSERT INTO fin_journal (entry_id, entry_no, entry_date, description, source, source_id, status, created_by, approved_by, posted_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, erp_next_no('JE'), $date, mb_substr($description, 0, 255), $source, $sourceId, $status, $createdBy,
             $posted && $source === 'Manual' ? ($_SESSION['user_id'] ?? null) : null, $posted ? date('Y-m-d H:i:s') : null]
        );
        foreach ($clean as $row) {
            hr_exec(
                'INSERT INTO fin_journal_lines (line_id, entry_id, account_code, department_id, debit, credit, memo) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [hr_uuid(), $id, $row['account'], $row['department_id'], $row['debit'], $row['credit'], $row['memo']]
            );
        }
        return $id;
    });
}

/** A posted reversing entry for $entryId (used to void invoices and correct manual entries). */
function fin_reverse(string $entryId, string $date, string $description): string
{
    $lines = hr_all('SELECT account_code, department_id, debit, credit, memo FROM fin_journal_lines WHERE entry_id = ?', [$entryId]);
    $reversed = [];
    foreach ($lines as $line) {
        $reversed[] = ['account' => $line['account_code'], 'debit' => (float) $line['credit'], 'credit' => (float) $line['debit'],
            'department_id' => $line['department_id'], 'memo' => $line['memo']];
    }
    return fin_post('Reversal', $entryId, $date, $description, $reversed, 'Posted', $_SESSION['user_id'] ?? null);
}

/** Debit minus credit of posted lines, optionally up to a date, for one account (and department). */
function fin_account_balance(string $account, ?string $asOf = null, ?string $departmentId = null): float
{
    $sql = "SELECT COALESCE(SUM(l.debit - l.credit), 0) FROM fin_journal_lines l JOIN fin_journal j ON j.entry_id = l.entry_id
             WHERE j.status = 'Posted' AND l.account_code = ?";
    $params = [$account];
    if ($asOf) {
        $sql .= ' AND j.entry_date <= ?';
        $params[] = $asOf;
    }
    if ($departmentId) {
        $sql .= ' AND l.department_id = ?';
        $params[] = $departmentId;
    }
    return (float) hr_val($sql, $params);
}

/* ======================================================================
 * Budgets. Usage = Committed (approved PRs, open POs) + Actual (bills, payroll, claims).
 * ==================================================================== */

/** Budget, committed, actual and available for one department and account in a year. */
function fin_budget_status(int $year, string $departmentId, string $account, ?array $excludeSource = null): array
{
    $budget = (float) hr_val(
        'SELECT COALESCE(SUM(amount), 0) FROM fin_budgets WHERE fiscal_year = ? AND department_id = ? AND account_code = ?',
        [$year, $departmentId, $account]
    );
    $sql = 'SELECT kind, COALESCE(SUM(amount), 0) AS total FROM fin_budget_usage WHERE fiscal_year = ? AND department_id = ? AND account_code = ?';
    $params = [$year, $departmentId, $account];
    if ($excludeSource) {
        $sql .= ' AND NOT (source = ? AND source_id = ?)';
        array_push($params, $excludeSource[0], $excludeSource[1]);
    }
    $usage = array_column(hr_all($sql . ' GROUP BY kind', $params), 'total', 'kind');
    $committed = (float) ($usage['Committed'] ?? 0);
    $actual = (float) ($usage['Actual'] ?? 0);
    return ['budget' => $budget, 'committed' => $committed, 'actual' => $actual, 'available' => fin_round($budget - $committed - $actual)];
}

/**
 * Check what a department needs per account against its budget for $year.
 * Returns ['ok' => bool, 'lines' => [['account', 'name', 'need', 'budget', 'available', 'ok'], ...]].
 * $excludeSource [source, id]: don't count this record's own earlier commitment (re-checks).
 */
function fin_budget_check(int $year, string $departmentId, array $needByAccount, ?array $excludeSource = null): array
{
    $lines = [];
    $ok = true;
    foreach ($needByAccount as $account => $need) {
        $need = fin_round($need);
        if ($need <= 0) {
            continue;
        }
        $status = fin_budget_status($year, $departmentId, (string) $account, $excludeSource);
        $lineOk = $need <= $status['available'] + 0.004;
        $ok = $ok && $lineOk;
        $lines[] = ['account' => (string) $account, 'name' => fin_account_name((string) $account), 'need' => $need,
            'budget' => $status['budget'], 'available' => $status['available'], 'ok' => $lineOk];
    }
    return ['ok' => $ok, 'lines' => $lines];
}

/** One line per account, for flash messages: "5000 Cost of food sold: needs ₱12,000.00, ₱8,000.00 left". */
function fin_budget_summary(array $check): string
{
    $parts = [];
    foreach ($check['lines'] as $line) {
        if (!$line['ok']) {
            $parts[] = $line['account'] . ' ' . $line['name'] . ': needs ' . hr_money($line['need']) . ', ' . hr_money(max(0, $line['available'])) . ' left'
                . ($line['budget'] <= 0 ? ' (no budget set)' : '');
        }
    }
    return implode('; ', $parts);
}

/** Replace this record's usage rows of one kind with $amountByAccount ($replace false: add to them, for several departments). */
function fin_budget_record(string $source, string $sourceId, string $kind, int $year, string $departmentId, array $amountByAccount, bool $replace = true): void
{
    if ($replace) {
        hr_exec('DELETE FROM fin_budget_usage WHERE source = ? AND source_id = ? AND kind = ?', [$source, $sourceId, $kind]);
    }
    foreach ($amountByAccount as $account => $amount) {
        if (fin_round($amount) > 0) {
            hr_exec(
                'INSERT INTO fin_budget_usage (usage_id, fiscal_year, department_id, account_code, amount, kind, source, source_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [hr_uuid(), $year, $departmentId, (string) $account, fin_round($amount), $kind, $source, $sourceId]
            );
        }
    }
}

/** Release a record's open commitment (PR cancelled, PO closed). */
function fin_budget_release(string $source, string $sourceId): void
{
    hr_exec("DELETE FROM fin_budget_usage WHERE source = ? AND source_id = ? AND kind = 'Committed'", [$source, $sourceId]);
}

/** Log a Finance Manager's over-budget approval (also goes to the audit trail). */
function fin_budget_override(string $source, string $sourceId, string $departmentId, array $check, string $reason): void
{
    hr_step_up_require('override a budget');
    $requester = match ($source) {
        'purchase_requests' => hr_val('SELECT created_by FROM purchase_requests WHERE pr_id = ?', [$sourceId]),
        'job_requisitions' => hr_val('SELECT requested_by FROM job_requisitions WHERE requisition_id = ?', [$sourceId]),
        // Training sessions are not here: the Finance Manager who creates an over-budget session overrides it in the
        // same step (there is no separate request to approve), so this rule would block every such session.
        default => null,
    };
    if ($requester && (string) $requester === (string) ($_SESSION['user_id'] ?? '')) {
        throw new RuntimeException('The person who filed this request cannot approve its budget override.');
    }
    foreach ($check['lines'] as $line) {
        if (!$line['ok']) {
            hr_exec(
                'INSERT INTO fin_budget_overrides (override_id, source, source_id, department_id, account_code, amount, available, reason, approved_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [hr_uuid(), $source, $sourceId, $departmentId, $line['account'], $line['need'], $line['available'], mb_substr($reason, 0, 500), $_SESSION['user_id'] ?? '']
            );
        }
    }
    hr_audit('fin.budget.override', ['source' => $source, 'source_id' => $sourceId, 'department_id' => $departmentId, 'reason' => $reason,
        'over' => fin_budget_summary($check)]);
}

/**
 * Estimated salary cost of a manpower requisition for the rest of the year (with 13th-month share),
 * checked against the department's 5100 Salaries and wages budget. Used by HR1 requisitions.
 */
function fin_requisition_budget(array $requisition, ?int $year = null): array
{
    $year = $year ?? (int) date('Y');
    $monthly = (float) ($requisition['salary_max'] ?: $requisition['salary_min'] ?: 0);
    $start = $requisition['needed_by'] && substr($requisition['needed_by'], 0, 4) === (string) $year ? (int) substr($requisition['needed_by'], 5, 2) : (int) date('n');
    $months = max(1, 13 - max(1, min(12, $start)));
    $need = fin_round($monthly * (int) $requisition['slots'] * $months * 13 / 12);
    $check = fin_budget_check($year, (string) $requisition['department_id'], ['5100' => $need]);
    $check['monthly'] = $monthly;
    $check['months'] = $months;
    $check['need'] = $need;
    return $check;
}

/* ======================================================================
 * Payment vouchers (disbursement)
 * ==================================================================== */

/** Create or refresh a system voucher. A voucher Finance rejected ("not paid through FIN") is left alone. */
function fin_upsert_voucher(
    string $sourceType,
    string $sourceId,
    string $payeeType,
    string $payeeName,
    ?string $departmentId,
    string $description,
    float $gross,
    float $ewt,
    string $status = 'Approved'
): ?string {
    $voucher = hr_one('SELECT voucher_id, status FROM fin_vouchers WHERE source_type = ? AND source_id = ?', [$sourceType, $sourceId]);
    if ($voucher) {
        if (in_array($voucher['status'], ['Void', 'Approved', 'Pending approval', 'Pending 2nd approval'], true)) {
            hr_exec(
                "UPDATE fin_vouchers SET payee_name = ?, department_id = ?, description = ?, gross_amount = ?, ewt_amount = ?, net_amount = ?,
                            status = IF(status = 'Void', ?, status), note = IF(status = 'Void', NULL, note) WHERE voucher_id = ?",
                [mb_substr($payeeName, 0, 160), $departmentId, mb_substr($description, 0, 255), fin_round($gross), fin_round($ewt), fin_round($gross - $ewt), $status, $voucher['voucher_id']]
            );
        }
        return $voucher['voucher_id'];
    }
    $id = hr_uuid();
    hr_exec(
        'INSERT INTO fin_vouchers (voucher_id, voucher_no, payee_type, payee_name, source_type, source_id, department_id, description, gross_amount, ewt_amount, net_amount, status, prepared_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$id, erp_next_no('PV'), $payeeType, mb_substr($payeeName, 0, 160), $sourceType, $sourceId, $departmentId, mb_substr($description, 0, 255),
         fin_round($gross), fin_round($ewt), fin_round($gross - $ewt), $status, $sourceType === 'fin_bills' ? ($_SESSION['user_id'] ?? null) : null]
    );
    return $id;
}

/** A voucher whose HR record no longer needs paying (payroll sent back, claim cancelled). */
function fin_void_voucher(string $sourceType, string $sourceId, string $why): void
{
    hr_exec(
        "UPDATE fin_vouchers SET status = 'Void', note = ? WHERE source_type = ? AND source_id = ? AND status IN ('Approved', 'Pending approval', 'Pending 2nd approval')",
        [mb_substr($why, 0, 500), $sourceType, $sourceId]
    );
}

/** Sync an HR-approved payment into FIN, carrying its preparer and first approver into the release controls. */
function fin_sync_generated_voucher(
    string $sourceType,
    string $sourceId,
    string $payeeType,
    string $payeeName,
    ?string $departmentId,
    string $description,
    float $gross,
    float $ewt,
    ?string $preparer,
    ?string $approver,
    ?string $approvedAt
): ?string {
    $existing = hr_one('SELECT voucher_id, status, net_amount, prepared_by, approved_by, approved_at, approved2_by, approved2_at FROM fin_vouchers WHERE source_type = ? AND source_id = ?', [$sourceType, $sourceId]);
    $voucherId = fin_upsert_voucher($sourceType, $sourceId, $payeeType, $payeeName, $departmentId, $description, $gross, $ewt);
    if (!$voucherId) {
        return null;
    }

    $net = fin_round($gross - $ewt);
    $threshold = erp_amount_setting('fin_dual_approval_amount', 100000.0);
    $amountChanged = !$existing || $existing['status'] === 'Void' || abs((float) $existing['net_amount'] - $net) >= 0.01;
    // No approver recorded in HR (older claims): Finance approves it in FIN. Keep that approval on later syncs
    // unless the amount changed, or every sync would send the voucher back to "Pending approval".
    if (!$approver && !$amountChanged && !empty($existing['approved_by'])) {
        $approver = (string) $existing['approved_by'];
        $approvedAt = $existing['approved_at'];
    }
    $changed = $amountChanged
        || (string) ($existing['prepared_by'] ?? '') !== (string) ($preparer ?? '')
        || (string) ($existing['approved_by'] ?? '') !== (string) ($approver ?? '');
    $secondApprover = !$changed && (float) $net >= $threshold ? ($existing['approved2_by'] ?? null) : null;
    $secondAt = $secondApprover ? ($existing['approved2_at'] ?? null) : null;
    $status = !$approver ? 'Pending approval' : ((float) $net >= $threshold && !$secondApprover ? 'Pending 2nd approval' : 'Approved');
    hr_exec(
        'UPDATE fin_vouchers SET status = ?, prepared_by = ?, approved_by = ?, approved_at = ?, approved2_by = ?, approved2_at = ?
              WHERE voucher_id = ? AND status IN (\'Approved\', \'Pending approval\', \'Pending 2nd approval\')',
        [$status, $preparer, $approver, $approvedAt, $secondApprover, $secondAt, $voucherId]
    );

    if ($status === 'Pending 2nd approval' && (!$existing || $existing['status'] !== 'Pending 2nd approval' || $changed)) {
        try {
            hr_notify_permission(
                'disbursement.approve',
                null,
                'fin_vouchers',
                $voucherId,
                'Second payment approval needed',
                $payeeName . ': ' . hr_money($net) . '. A different Finance approver must review this payment.'
            );
        } catch (Throwable $error) {
            error_log('FIN second-approval notification failed: ' . $error->getMessage());
        }
    }
    return $voucherId;
}

/** Explain why the current person cannot release this voucher, for the page as well as the central guard. */
function fin_voucher_release_block_reason(array $voucher, string $userId): ?string
{
    if (in_array($userId, array_filter([(string) ($voucher['prepared_by'] ?? ''), (string) ($voucher['approved_by'] ?? ''), (string) ($voucher['approved2_by'] ?? '')]), true)) {
        return 'You prepared or approved it. Another person must release it.';
    }
    if (($voucher['source_type'] ?? '') === 'payroll_periods') {
        $period = hr_one('SELECT computed_by, approved_by FROM payroll_periods WHERE period_id = ?', [$voucher['source_id']]);
        if ($period && in_array($userId, array_filter([(string) ($period['computed_by'] ?? ''), (string) ($period['approved_by'] ?? '')]), true)) {
            return 'You computed or approved the payroll. Another person must release it.';
        }
    }
    return null;
}

/**
 * HR → FIN: approved payroll, approved claims and completed final pay become payment vouchers;
 * vouchers whose HR record changed are voided; claims paid in the mobile app are recorded as released.
 * Runs on FIN page loads (a few small queries), so FIN never misses an HR payment.
 */
function fin_sync_hr_vouchers(): void
{
    try {
        erp_tx(static function () {
            // HR4 payroll: Approved periods wait for release in FIN.
            foreach (hr_all("SELECT pp.period_id, pp.name, pp.run_type, pp.computed_by, pp.approved_by, pp.approved_at, COUNT(ps.payslip_id) AS slips, COALESCE(SUM(ps.gross_pay), 0) AS gross, COALESCE(SUM(ps.net_pay), 0) AS net
                               FROM payroll_periods pp JOIN payslips ps ON ps.period_id = pp.period_id
                              WHERE pp.status = 'Approved' GROUP BY pp.period_id") as $p) {
                fin_sync_generated_voucher(
                    'payroll_periods',
                    $p['period_id'],
                    'Payroll',
                    'Employees (' . (int) $p['slips'] . ' payslips)',
                    null,
                    ($p['run_type'] === '13th Month' ? '13th-month pay: ' : 'Payroll: ') . $p['name'] . ' · net pay ' . hr_money($p['net']),
                    (float) $p['net'],
                    0.0,
                    $p['computed_by'],
                    $p['approved_by'],
                    $p['approved_at']
                );
            }
            foreach (hr_all("SELECT v.source_id FROM fin_vouchers v JOIN payroll_periods pp ON pp.period_id = v.source_id
                              WHERE v.source_type = 'payroll_periods' AND v.status IN ('Approved', 'Pending approval', 'Pending 2nd approval') AND pp.status <> 'Approved'") as $v) {
                fin_void_voucher('payroll_periods', $v['source_id'], 'Payroll was sent back in HR4 for corrections.');
            }

            // HR3 claims (PHP only): Approved claims wait for payment.
            foreach (hr_all("SELECT c.claim_id, c.reference_id, c.total_amount, approver.user_id AS approved_by, c.approved_at,
                                    e.department_id, e.user_id AS preparer, CONCAT(e.first_name, ' ', e.last_name) AS name
                               FROM claims c JOIN employees e ON e.employee_id = c.employee_id
                               LEFT JOIN employees finance_approver ON finance_approver.employee_id = c.approved_by
                               LEFT JOIN users approver ON approver.user_id = finance_approver.user_id
                              WHERE c.status = 'Approved' AND c.total_amount > 0 AND COALESCE(c.currency_code, 'PHP') = 'PHP'") as $c) {
                fin_sync_generated_voucher(
                    'claims',
                    $c['claim_id'],
                    'Employee claim',
                    $c['name'],
                    $c['department_id'],
                    'Claim ' . $c['reference_id'] . ' reimbursement',
                    (float) $c['total_amount'],
                    0.0,
                    $c['preparer'],
                    $c['approved_by'],
                    $c['approved_at']
                );
            }
            foreach (hr_all("SELECT v.source_id, c.status FROM fin_vouchers v JOIN claims c ON c.claim_id = v.source_id
                              WHERE v.source_type = 'claims' AND v.status IN ('Approved', 'Pending approval', 'Pending 2nd approval') AND c.status NOT IN ('Approved', 'Paid')") as $v) {
                fin_void_voucher('claims', $v['source_id'], 'The claim is now ' . $v['status'] . ' in HR3.');
            }
            // Claims marked Paid outside FIN (the mobile app) since FIN went live: record the payment so the
            // ledger is complete, even when no voucher was created while the claim was Approved.
            foreach (hr_all("SELECT c.claim_id, c.reference_id, c.total_amount, e.department_id, CONCAT(e.first_name, ' ', e.last_name) AS name
                               FROM claims c JOIN employees e ON e.employee_id = c.employee_id
                               LEFT JOIN fin_vouchers v ON v.source_type = 'claims' AND v.source_id = c.claim_id
                              WHERE c.status = 'Paid' AND v.voucher_id IS NULL AND c.paid_at >= ? AND c.total_amount > 0
                                AND COALESCE(c.currency_code, 'PHP') = 'PHP'", [erp_setting('fin_go_live', date('Y-m-d'))]) as $c) {
                fin_upsert_voucher('claims', $c['claim_id'], 'Employee claim', $c['name'], $c['department_id'], 'Claim ' . $c['reference_id'] . ' reimbursement', (float) $c['total_amount'], 0.0);
            }
            foreach (hr_all("SELECT v.* FROM fin_vouchers v JOIN claims c ON c.claim_id = v.source_id
                              WHERE v.source_type = 'claims' AND v.status IN ('Approved', 'Pending approval', 'Pending 2nd approval') AND c.status = 'Paid'") as $v) {
                fin_release_voucher($v, 'Bank transfer', 'Paid in the mobile app', '1010', true);
            }

            // HR4 company loans and cash advances: approved ones wait for the money to be paid out.
            foreach (hr_all("SELECT l.loan_id, l.loan_no, l.loan_type, l.principal, l.requested_by, l.reviewed_by, l.reviewed_at, e.department_id, CONCAT(e.first_name, ' ', e.last_name) AS name
                               FROM employee_loans l JOIN employees e ON e.employee_id = l.employee_id
                               " . LOAN_TYPE_JOIN . "
                              WHERE l.status = 'Approved' AND l.released_at IS NULL AND " . LOAN_CATEGORY_SQL . " = 'Company'") as $l) {
                fin_sync_generated_voucher(
                    'employee_loans',
                    $l['loan_id'],
                    'Employee loan',
                    $l['name'],
                    $l['department_id'],
                    $l['loan_type'] . ' ' . $l['loan_no'] . ' to ' . $l['name'],
                    (float) $l['principal'],
                    0.0,
                    $l['requested_by'],
                    $l['reviewed_by'],
                    $l['reviewed_at']
                );
            }
            foreach (hr_all("SELECT v.source_id, l.status FROM fin_vouchers v JOIN employee_loans l ON l.loan_id = v.source_id
                              WHERE v.source_type = 'employee_loans' AND v.status IN ('Approved', 'Pending approval', 'Pending 2nd approval') AND l.status <> 'Approved'") as $v) {
                fin_void_voucher('employee_loans', $v['source_id'], 'The loan is now ' . $v['status'] . ' in HR4.');
            }

            // HR4 final pay of completed separations.
            foreach (hr_all("SELECT s.separation_id, s.final_pay_amount, s.filed_by, s.approved_by, s.approved_at, e.department_id, CONCAT(e.first_name, ' ', e.last_name) AS name
                               FROM separations s JOIN employees e ON e.employee_id = s.employee_id
                              WHERE s.status = 'Completed' AND s.final_pay_amount > 0 AND s.final_pay_paid_at IS NULL") as $s) {
                fin_sync_generated_voucher(
                    'separations',
                    $s['separation_id'],
                    'Final pay',
                    $s['name'],
                    $s['department_id'],
                    'Final pay of ' . $s['name'],
                    (float) $s['final_pay_amount'],
                    0.0,
                    $s['filed_by'],
                    $s['approved_by'],
                    $s['approved_at']
                );
            }
        });
    } catch (Throwable $error) {
        error_log('FIN voucher sync failed: ' . $error->getMessage());
    }
}

/**
 * Pay one voucher: post the journal entry, record actual budget use, and update the source record
 * (payroll Released and payslips shown, claim Paid, final pay paid, supplier bill Paid).
 * $external: the payment already happened outside FIN (claims paid in the mobile app).
 */
function fin_release_voucher(array $voucher, string $method, string $reference, string $cashAccount, bool $external = false): void
{
    $userId = $_SESSION['user_id'] ?? null;
    $today = date('Y-m-d');
    erp_tx(static function () use ($voucher, $method, $reference, $cashAccount, $external, $userId, $today) {
        $v = hr_one('SELECT * FROM fin_vouchers WHERE voucher_id = ? FOR UPDATE', [$voucher['voucher_id']]);
        $allowedStatus = $external ? ['Pending approval', 'Pending 2nd approval', 'Approved'] : ['Approved'];
        if (!$v || !in_array($v['status'], $allowedStatus, true)) {
            throw new RuntimeException('Only an approved voucher can be released.');
        }
        if (!$external && $userId !== null) {
            $blocked = fin_voucher_release_block_reason($v, (string) $userId);
            if ($blocked !== null) {
                throw new RuntimeException($blocked);
            }
        }
        if (!fin_is_cash_account($cashAccount)) {
            throw new RuntimeException('Choose the cash or bank account the money is paid from.');
        }
        $year = (int) date('Y');
        switch ($v['source_type']) {
            case 'payroll_periods':
                $period = hr_one('SELECT * FROM payroll_periods WHERE period_id = ? FOR UPDATE', [$v['source_id']]);
                if (!$period || $period['status'] !== 'Approved') {
                    throw new RuntimeException('This payroll is no longer approved in HR4.');
                }
                $byDept = hr_all("SELECT e.department_id, SUM(ps.gross_pay) gross, SUM(ps.sss) sss, SUM(ps.philhealth) ph, SUM(ps.pagibig) pi,
                                         SUM(ps.withholding_tax + ps.tax_adjustment) tax, SUM(ps.total_deductions) ded, SUM(ps.net_pay) net,
                                         SUM(ps.sss_er + ps.sss_ec) sss_er, SUM(ps.philhealth_er) ph_er, SUM(ps.pagibig_er) pi_er, SUM(ps.service_charge) sc
                                    FROM payslips ps JOIN employees e ON e.employee_id = ps.employee_id
                                   WHERE ps.period_id = ? GROUP BY e.department_id", [$period['period_id']]);
                $expense = $period['run_type'] === '13th Month' ? '5105' : '5100';
                $lines = [];
                $totals = ['sss' => 0, 'ph' => 0, 'pi' => 0, 'tax' => 0, 'ded' => 0, 'net' => 0, 'gross' => 0, 'sss_er' => 0, 'ph_er' => 0, 'pi_er' => 0, 'sc' => 0];
                $usage = [];
                $employerUsage = [];
                foreach ($byDept as $row) {
                    // The service charge share is the staff's money collected by CORE2 (2170), not salary expense.
                    $lines[] = fin_dr($expense, (float) $row['gross'] - (float) $row['sc'], $row['department_id'], $period['name']);
                    // Employer share of SSS (with EC), PhilHealth and Pag-IBIG: an expense on top of gross pay.
                    $employer = fin_round((float) $row['sss_er'] + (float) $row['ph_er'] + (float) $row['pi_er']);
                    if ($employer > 0) {
                        $lines[] = fin_dr('5110', $employer, $row['department_id'], 'Employer contributions · ' . $period['name']);
                    }
                    foreach ($totals as $key => $_) {
                        $totals[$key] += (float) $row[$key];
                    }
                    if ($row['department_id']) {
                        $usage[$row['department_id']] = ($usage[$row['department_id']] ?? 0) + (float) $row['gross'] - (float) $row['sc'];
                        $employerUsage[$row['department_id']] = ($employerUsage[$row['department_id']] ?? 0) + $employer;
                    }
                }
                if ($totals['sc'] > 0) {
                    $lines[] = fin_dr('2170', $totals['sc'], null, 'Service charge shared with staff (RA 11360)');
                }
                // Credit each loan type's configured receivable or agency payable account.
                $loanLines = loan_period_by_account($period['period_id']);
                $other = $totals['ded'] - $totals['sss'] - $totals['ph'] - $totals['pi'] - $totals['tax'] - array_sum($loanLines);
                foreach ($loanLines as $account => $amount) {
                    $accountName = (string) hr_val('SELECT name FROM fin_accounts WHERE account_code = ?', [$account]);
                    $lines[] = fin_cr($account, $amount, null, 'Loan deductions · ' . ($accountName ?: $account));
                }
                $gap = fin_round($totals['gross'] - $totals['ded'] - $totals['net']);
                if (abs($gap) > 1) {
                    throw new RuntimeException('Payslip totals do not add up (gross − deductions ≠ net by ' . hr_money($gap) . '). Recompute the payroll in HR4.');
                }
                array_push(
                    $lines,
                    fin_cr('2110', $totals['sss'], null, 'SSS employee share'),
                    fin_cr('2120', $totals['ph'], null, 'PhilHealth employee share'),
                    fin_cr('2130', $totals['pi'], null, 'Pag-IBIG employee share'),
                    fin_cr('2140', $totals['tax'], null, 'Withholding tax on compensation'),
                    fin_cr('2160', $other + $gap, null, 'Other deductions'),
                    fin_cr($cashAccount, $totals['net'], null, 'Net pay')
                );
                foreach ([['2110', 'sss_er', 'SSS employer share and EC'], ['2120', 'ph_er', 'PhilHealth employer share'], ['2130', 'pi_er', 'Pag-IBIG employer share']] as [$account, $key, $memo]) {
                    if ($totals[$key] > 0) {
                        $lines[] = fin_cr($account, $totals[$key], null, $memo);
                    }
                }
                fin_post('Payroll', $period['period_id'], $today, 'Payroll released: ' . $period['name'], $lines, 'Posted', $userId);
                hr_exec("UPDATE payroll_periods SET status = 'Released', released_by = ?, released_at = NOW() WHERE period_id = ?", [$userId, $period['period_id']]);
                hr_exec("DELETE FROM fin_budget_usage WHERE source = 'fin_vouchers' AND source_id = ?", [$v['voucher_id']]);
                foreach ($usage as $departmentId => $amount) {
                    fin_budget_record(
                        'fin_vouchers',
                        $v['voucher_id'],
                        'Actual',
                        $year,
                        (string) $departmentId,
                        array_filter([$expense => $amount, '5110' => $employerUsage[$departmentId] ?? 0]),
                        false
                    );
                }
                foreach (hr_all('SELECT ps.payslip_id, ps.net_pay, e.user_id FROM payslips ps JOIN employees e ON e.employee_id = ps.employee_id WHERE ps.period_id = ? AND e.user_id IS NOT NULL', [$period['period_id']]) as $row) {
                    hr_notify(
                        'employee',
                        $row['user_id'],
                        null,
                        'payslips',
                        $row['payslip_id'],
                        'Your payslip is ready',
                        $period['name'] . ': net pay ' . hr_money($row['net_pay']) . '. Open Self-Service > My payslips.'
                    );
                }
                loan_close_paid_after_release($period['period_id']);
                hr_audit('hr4.payroll.release', ['period_id' => $period['period_id'], 'voucher_no' => $v['voucher_no']]);
                break;

            case 'employee_loans':
                $loan = hr_one("SELECT l.*, e.department_id, e.user_id FROM employee_loans l JOIN employees e ON e.employee_id = l.employee_id WHERE l.loan_id = ? FOR UPDATE", [$v['source_id']]);
                if (!$loan || $loan['status'] !== 'Approved' || $loan['released_at']) {
                    throw new RuntimeException('This loan is no longer approved in HR4.');
                }
                fin_post(
                    'Employee loan',
                    $loan['loan_id'],
                    $today,
                    $loan['loan_type'] . ' ' . $loan['loan_no'] . ' to ' . $v['payee_name'],
                    [fin_dr(loan_account($loan['loan_type']), $loan['principal'], $loan['department_id'], $loan['loan_type'] . ' ' . $loan['loan_no']), fin_cr($cashAccount, $loan['principal'])],
                    'Posted',
                    $userId
                );
                // Payrolls ending from today deduct the installments.
                hr_exec("UPDATE employee_loans SET status = 'Active', released_at = NOW(), start_date = ? WHERE loan_id = ?", [$today, $loan['loan_id']]);
                if ($loan['user_id']) {
                    hr_notify(
                        'employee',
                        $loan['user_id'],
                        null,
                        'employee_loans',
                        $loan['loan_id'],
                        'Loan released',
                        $loan['loan_type'] . ' ' . $loan['loan_no'] . ' of ' . hr_money($loan['principal']) . ' was paid to you by ' . strtolower($method)
                        . '. Each payroll from now on deducts ' . hr_money($loan['installment']) . ' until it is paid.'
                    );
                }
                break;

            case 'claims':
                $claim = hr_one("SELECT c.*, e.department_id, e.user_id FROM claims c JOIN employees e ON e.employee_id = c.employee_id WHERE c.claim_id = ? FOR UPDATE", [$v['source_id']]);
                if (!$claim || !in_array($claim['status'], $external ? ['Paid'] : ['Approved'], true)) {
                    throw new RuntimeException('This claim is no longer approved in HR3.');
                }
                fin_post(
                    'Claim',
                    $claim['claim_id'],
                    $today,
                    'Claim ' . $claim['reference_id'] . ' paid to ' . $v['payee_name'],
                    [fin_dr('5140', $claim['total_amount'], $claim['department_id'], 'Claim ' . $claim['reference_id']), fin_cr($cashAccount, $claim['total_amount'])],
                    'Posted',
                    $userId
                );
                if (!$external) {
                    hr_exec(
                        "UPDATE claims SET status = 'Paid', paid_by = ?, paid_at = NOW() WHERE claim_id = ? AND status = 'Approved'",
                        [mb_substr((string) ($_SESSION['user_name'] ?? 'Finance'), 0, 100), $claim['claim_id']]
                    );
                    if ($claim['user_id']) {
                        hr_notify(
                            'employee',
                            $claim['user_id'],
                            null,
                            'claims',
                            $claim['claim_id'],
                            'Claim paid',
                            'Claim ' . $claim['reference_id'] . ' (' . hr_money($claim['total_amount']) . ') was paid by ' . strtolower($method) . '.'
                        );
                    }
                }
                if ($claim['department_id']) {
                    fin_budget_record('fin_vouchers', $v['voucher_id'], 'Actual', $year, $claim['department_id'], ['5140' => (float) $claim['total_amount']]);
                }
                break;

            case 'separations':
                $separation = hr_one('SELECT s.*, e.department_id FROM separations s JOIN employees e ON e.employee_id = s.employee_id WHERE s.separation_id = ? FOR UPDATE', [$v['source_id']]);
                if (!$separation || $separation['status'] !== 'Completed' || $separation['final_pay_paid_at']) {
                    throw new RuntimeException('This final pay is not waiting for payment.');
                }
                // Loan deductions from final pay settle the receivable accounts configured for those loan types.
                $loanSettled = fin_round((float) (json_decode((string) $separation['final_pay_breakdown'], true)['loan_deduction'] ?? 0));
                $earned = fin_round((float) $separation['final_pay_amount'] + $loanSettled);
                $settlementLines = [];
                foreach (loan_final_pay_by_account($separation['separation_id']) as $account => $amount) {
                    $accountName = (string) hr_val('SELECT name FROM fin_accounts WHERE account_code = ?', [$account]);
                    $settlementLines[] = fin_cr($account, $amount, null, 'Loan settled from final pay · ' . ($accountName ?: $account));
                }
                fin_post(
                    'Final pay',
                    $separation['separation_id'],
                    $today,
                    'Final pay of ' . $v['payee_name'],
                    [fin_dr('5100', $earned, $separation['department_id'], 'Final pay'), ...$settlementLines,
                     fin_cr($cashAccount, $separation['final_pay_amount'])],
                    'Posted',
                    $userId
                );
                hr_exec('UPDATE separations SET final_pay_paid_at = NOW() WHERE separation_id = ?', [$separation['separation_id']]);
                fin_budget_record('fin_vouchers', $v['voucher_id'], 'Actual', $year, (string) $separation['department_id'], ['5100' => $earned]);
                break;

            case 'fin_bills':
                $bill = hr_one('SELECT * FROM fin_bills WHERE bill_id = ? FOR UPDATE', [$v['source_id']]);
                if (!$bill || $bill['status'] !== 'Open') {
                    throw new RuntimeException('This bill is not open.');
                }
                $lines = [fin_dr('2000', $bill['gross_amount'], null, 'Bill ' . $bill['bill_no']), fin_cr($cashAccount, $v['net_amount'], null, $v['payee_name'])];
                if ((float) $bill['ewt_amount'] > 0) {
                    $lines[] = fin_cr('2150', $bill['ewt_amount'], null, 'EWT withheld (BIR 2307)');
                }
                fin_post('Payment', $v['voucher_id'], $today, 'Payment ' . $v['voucher_no'] . ' to ' . $v['payee_name'], $lines, 'Posted', $userId);
                hr_exec("UPDATE fin_bills SET status = 'Paid' WHERE bill_id = ?", [$bill['bill_id']]);
                if ($bill['po_id']) {
                    log_close_po_if_done($bill['po_id']);
                }
                break;

            default:
                throw new RuntimeException('Unknown voucher source.');
        }
        hr_exec(
            "UPDATE fin_vouchers SET status = 'Released', method = ?, reference_no = ?, cash_account = ?, released_by = ?, released_at = NOW(),
                        note = IF(?, 'Paid outside FIN (mobile app); recorded automatically.', note) WHERE voucher_id = ?",
            [$method, mb_substr($reference, 0, 64) ?: null, $cashAccount, $userId, $external ? 1 : 0, $v['voucher_id']]
        );
        hr_audit('fin.voucher.release', ['voucher_no' => $v['voucher_no'], 'payee' => $v['payee_name'], 'amount' => $v['net_amount'], 'source' => $v['source_type'], 'external' => $external]);
    });
}

/** Close a fully received and fully paid PO and release whatever budget it still holds. */
function log_close_po_if_done(string $poId): void
{
    $po = hr_one('SELECT status FROM purchase_orders WHERE po_id = ?', [$poId]);
    $unbilled = (int) hr_val('SELECT COUNT(*) FROM receiving_reports WHERE po_id = ? AND bill_id IS NULL', [$poId]);
    $unpaid = (int) hr_val("SELECT COUNT(*) FROM fin_bills WHERE po_id = ? AND status = 'Open'", [$poId]);
    if ($po && $po['status'] === 'Received' && $unbilled === 0 && $unpaid === 0) {
        hr_exec("UPDATE purchase_orders SET status = 'Closed' WHERE po_id = ?", [$poId]);
        fin_budget_release('purchase_orders', $poId);
    }
}

/** Counts for the FIN tabs and dashboard. */
function fin_queue_counts(): array
{
    $counts = array_column(hr_all("SELECT status, COUNT(*) n FROM fin_vouchers WHERE status IN ('Pending approval', 'Pending 2nd approval', 'Approved') GROUP BY status"), 'n', 'status');
    return [
        'to_approve' => (int) ($counts['Pending approval'] ?? 0) + (int) ($counts['Pending 2nd approval'] ?? 0),
        'to_release' => (int) ($counts['Approved'] ?? 0),
        'budget_checks' => (int) hr_val("SELECT COUNT(*) FROM purchase_requests WHERE status = 'Budget check'"),
        'draft_entries' => (int) hr_val("SELECT COUNT(*) FROM fin_journal WHERE status = 'Draft'"),
    ];
}

/* ======================================================================
 * Page helpers shared by the LOG1 and FIN pages
 * ==================================================================== */

/** The ?tab= value when the user may see that tab, otherwise the first tab. $tabs: key => [label, count|null]. */
function erp_current_tab(array $tabs): string
{
    $tab = hr_get('tab');
    return isset($tabs[$tab]) ? $tab : (string) array_key_first($tabs);
}

/** Tab pills. $keep: other query values to keep on every tab link. */
function erp_tabs(array $tabs, string $current, array $keep = []): string
{
    if (count($tabs) < 2) {
        return '';
    }
    $html = '<nav class="hr-pills" style="margin-bottom:12px" aria-label="Sections">';
    foreach ($tabs as $key => [$label, $count]) {
        $active = $key === $current;
        $html .= '<a class="hr-pill' . ($active ? ' is-active' : '') . '" href="' . hr_e(hr_self(['tab' => $key] + $keep)) . '"' . ($active ? ' aria-current="page"' : '') . '>'
            . hr_e($label) . ($count !== null ? '<span class="hr-count">' . (int) $count . '</span>' : '') . '</a>';
    }
    return $html . '</nav>';
}

function erp_stat(string $label, string $value, string $note = ''): string
{
    return '<div class="hr-stat"><div class="hr-stat-label">' . hr_e($label) . '</div><div class="hr-stat-value">' . hr_e($value) . '</div>'
        . ($note !== '' ? '<div class="hr-stat-note">' . hr_e($note) . '</div>' : '') . '</div>';
}

/** Repeated form rows posted as name[i][field]. Returns trimmed rows that have at least one value. */
function erp_rows(string $name, array $fields): array
{
    $rows = [];
    foreach ((array) ($_POST[$name] ?? []) as $raw) {
        if (!is_array($raw)) {
            continue;
        }
        $row = [];
        foreach ($fields as $field) {
            $value = $raw[$field] ?? '';
            $row[$field] = is_string($value) ? trim($value) : '';
        }
        if (implode('', $row) !== '') {
            $rows[] = $row;
        }
    }
    return $rows;
}

/** Positive number from a form string, or 0. */
function erp_number(string $value): float
{
    return is_numeric($value) && (float) $value > 0 ? (float) $value : 0.0;
}

/** Link to a LOG1 or FIN document by table name and id. */
function erp_doc_url(string $type, string $id): string
{
    $path = match ($type) {
        'purchase_requests' => '/log1/logistics/requests.php?id=',
        'purchase_orders' => '/log1/logistics/orders.php?id=',
        'receiving_reports' => '/log1/logistics/orders.php?rr=',
        'stock_requests' => '/log1/logistics/inventory.php?tab=requests&id=',
        'maintenance_orders' => '/log1/logistics/assets.php?tab=maintenance&id=',
        'suppliers' => '/log1/logistics/suppliers.php?id=',
        'fin_bills' => '/fin/financials/payables.php?tab=bills&id=',
        'fin_vouchers' => '/fin/financials/payables.php?voucher=',
        'fin_invoices' => '/fin/financials/receivables.php?id=',
        'fin_journal' => '/fin/financials/ledger.php?id=',
        'hotel_reservations' => '/core1/hotel/reservations.php?id=',
        'rest_events' => '/core2/restaurant/banquets.php?id=',
        'rest_orders' => '/core2/restaurant/pos.php?order=',
        'fleet_trips' => '/log2/fleet/trips.php?id=',
        'fleet_fuel_logs' => '/log2/fleet/costs.php?tab=fuel&id=',
        default => '/log1/logistics/documents.php?q=',
    };
    return app_url($path . rawurlencode($id));
}

/**
 * Department for a new record under $permission: scope "all" may pick any department,
 * otherwise the user's own department. Returns [department_id or null, may choose].
 */
function erp_department_for(string $permission): array
{
    $all = hr_scope($permission) === 'all';
    $chosen = $all ? hr_in('department_id') : (string) ($_SESSION['department_id'] ?? '');
    if ($chosen !== '' && !hr_val('SELECT 1 FROM departments WHERE department_id = ?', [$chosen])) {
        $chosen = '';
    }
    return [$chosen !== '' ? $chosen : null, $all];
}

/** SQL condition for list pages: rows of my department (department scope), mine (own) or all. */
function erp_scope_where(string $permission, string $alias): array
{
    return match (hr_scope($permission)) {
        'all' => ['1 = 1', []],
        'department' => ["({$alias}.department_id = ? OR {$alias}.employee_id = ?)", [$_SESSION['department_id'] ?? '', $_SESSION['employee_id'] ?? '']],
        'own' => ["{$alias}.employee_id = ?", [$_SESSION['employee_id'] ?? '']],
        default => ['1 = 0', []],
    };
}
