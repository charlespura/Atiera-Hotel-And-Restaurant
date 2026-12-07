<?php

/**
 * FIN Financial reports, all computed from the posted journal (fin_journal / fin_journal_lines):
 * summary, trial balance, income statement (optionally per department), balance sheet,
 * receivables and payables aging, and VAT / expanded withholding (BIR 2307) per supplier.
 *   fin.reports.view
 * (/fin/financials/reports.php through public/router.php, which signs the user in first.)
 * The ledger queries are in app/Fin/Financials/ReportService.php; the page is resources/views/fin/financials/reports.php.
 */

use Atiera\Fin\Financials\ReportService;

require_once APP_ROOT . '/app/Support/fin/fin.php';
hr_require('fin.reports.view');

fin_sync_hr_vouchers();
$tabs = ['summary' => ['Summary', null], 'trial' => ['Trial balance', null], 'income' => ['Income statement', null], 'balance' => ['Balance sheet', null],
    'aging' => ['Aging', null], 'tax' => ['VAT and withholding', null]];
$tab = erp_current_tab($tabs);
$from = hr_date_in('from') ?: date('Y-01-01');
$to = hr_date_in('to') ?: date('Y-m-d');
$departmentId = hr_get('department');

/** Debit − credit per account for posted entries in a date range (from may be null = since the start); used by the view. */
function report_balances(?string $from, string $to, ?string $departmentId = null): array
{
    return ReportService::balances($from, $to, $departmentId);
}

/** Sign so the normal balance is positive (assets and expenses: debit; others: credit); used by the view. */
function report_natural(array $row): float
{
    return ReportService::natural($row);
}

require APP_ROOT . '/resources/views/fin/financials/reports.php';
