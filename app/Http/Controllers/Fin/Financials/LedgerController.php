<?php

/**
 * FIN General ledger.
 *   ledger.view:     journal, entry details, chart of accounts with balances, account ledger.
 *   ledger.post:     prepare manual journal entries (saved as Draft).
 *   ledger.approve:  post a Draft prepared by someone else, reverse a posted manual entry,
 *                    and manage the chart of accounts.
 * System entries (payroll, claims, receiving, bills, payments, invoices, collections, stock) are written by
 * fin_post() from the module that caused them; correct those in their module, not here.
 * (/fin/financials/ledger.php through public/router.php, which signs the user in first.)
 * The rules are in app/Fin/Financials/LedgerService.php; the page is resources/views/fin/financials/ledger.php.
 */

use Atiera\Fin\Financials\LedgerService;

require_once APP_ROOT . '/app/Support/fin/fin.php';
hr_require_any('ledger.view', 'ledger.post');

$me = hr_me();

/** Where the event behind a system entry can be seen (used by the view). */
function je_source_link(array $entry): ?string
{
    return LedgerService::sourceUrl($entry);
}

$ledger = new LedgerService();
if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'journal'];
    try {
        if ($action === 'je_create') {
            hr_require('ledger.post');
            $id = $ledger->draft(hr_date_in('entry_date'), hr_in('description'), erp_rows('lines', ['account', 'department_id', 'debit', 'credit', 'memo']), $me);
            hr_flash('success', 'Journal entry saved as Draft. Another person with posting rights must post it.');
            $back = ['id' => $id];
        }

        if (in_array($action, ['je_post', 'je_delete', 'je_reverse'], true)) {
            $back = ['id' => hr_in('entry_id')];
            $entry = $ledger->find(hr_in('entry_id'));
            if ($action === 'je_post') {
                hr_require('ledger.approve');
                hr_step_up_require('post a journal entry');
                $ledger->post($entry, $me['user_id']);
                hr_flash('success', $entry['entry_no'] . ' posted.');
            }
            if ($action === 'je_delete') {
                $ledger->deleteDraft($entry, $me['user_id'], hr_can('ledger.approve'));
                hr_flash('info', 'Draft deleted.');
                $back = ['tab' => 'journal'];
            }
            if ($action === 'je_reverse') {
                hr_require('ledger.approve');
                hr_step_up_require('reverse a journal entry');
                $reversal = $ledger->reverse($entry, hr_in('reason'));
                hr_flash('success', 'Reversing entry posted.');
                $back = ['id' => $reversal];
            }
        }

        if ($action === 'account_save') {
            hr_require('ledger.approve');
            $back = ['tab' => 'accounts'];
            $code = $ledger->saveAccount(['account_code' => hr_in('account_code'), 'name' => hr_in('name'), 'type' => hr_in('type'), 'is_cash' => hr_in('is_cash'),
                'is_active' => hr_in('is_active'), 'description' => hr_in('description')]);
            hr_flash('success', "Account $code saved.");
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$tabs = [];
if (hr_can('ledger.view')) {
    $tabs['journal'] = ['Journal', $ledger->draftCount() ?: null];
}
if (hr_can('ledger.post')) {
    $tabs['new'] = ['New journal entry', null];
}
if (hr_can('ledger.view')) {
    $tabs['accounts'] = ['Chart of accounts', null];
    $tabs['gl'] = ['Account ledger', null];
}
$tab = erp_current_tab($tabs);
$view = hr_get('id') !== '' && hr_can('ledger.view') ? $ledger->entry(hr_get('id')) : null;
$from = hr_date_in('from') ?: date('Y-m-01');
$to = hr_date_in('to') ?: date('Y-m-d');
$departments = hr_department_options(null, true);

/* Journal entries: the filters below, and one page at a time for the table (server-side DataTables, app/Support/system/datatables.php). */
$journalSource = hr_get('source');
$journalQ = mb_substr(hr_get('q'), 0, 80);
$journalWhere = ['(j.status = "Draft" OR j.entry_date BETWEEN ? AND ?)'];
$journalParams = [$from, $to];
if ($journalSource !== '') {
    $journalWhere[] = 'j.source = ?';
    $journalParams[] = $journalSource;
}
if ($journalQ !== '') {
    $journalWhere[] = '(j.entry_no LIKE ? OR j.description LIKE ?)';
    array_push($journalParams, "%$journalQ%", "%$journalQ%");
}
require_once APP_ROOT . '/app/Support/system/datatables.php';
if (hr_dt_requested() && hr_can('ledger.view')) {
    hr_dt_send(hr_dt_query(
        'j.entry_id, j.entry_no, j.entry_date, j.source, j.description, j.status, (SELECT SUM(debit) FROM fin_journal_lines l WHERE l.entry_id = j.entry_id) AS amount',
        'fin_journal j',
        implode(' AND ', $journalWhere),
        $journalParams,
        [
            ['order' => 'j.entry_no', 'search' => 'j.entry_no'],
            ['order' => 'j.entry_date', 'search' => null],
            ['order' => 'j.source', 'search' => 'j.source'],
            ['order' => 'j.description', 'search' => 'j.description'],
            ['order' => 'amount', 'search' => null],
            ['order' => 'j.status', 'search' => 'j.status'],
        ],
        'j.status = "Draft" DESC, j.entry_date DESC, j.entry_no DESC',
        static fn (array $e): array => [
            '<a class="hr-link" href="' . hr_e(hr_self(['id' => $e['entry_id']])) . '"><strong>' . hr_e($e['entry_no']) . '</strong></a>',
            hr_date($e['entry_date']),
            hr_e($e['source']),
            hr_e($e['description']),
            hr_money($e['amount']),
            hr_badge($e['status']),
        ]
    ));
}

require APP_ROOT . '/resources/views/fin/financials/ledger.php';
