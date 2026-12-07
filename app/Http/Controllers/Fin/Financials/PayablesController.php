<?php

/**
 * FIN Payables and disbursement.
 *   payables.manage:      record supplier bills. PO bills need a 3-way match: the invoice amount must equal
 *                         the received deliveries at PO prices (within "invoice_tolerance"). Direct bills
 *                         (utilities, services) are checked against the department budget.
 *                           bill:    Dr 2010 GRNI (or the expense) + Dr 1300 Input VAT   Cr 2000 Accounts payable
 *   disbursement.approve: approve supplier payment vouchers (not the person who prepared them).
 *   disbursement.release: pay approved vouchers. HR payments arrive here already approved in HR:
 *                         HR4 payroll (releases the payslips), HR3 claims (marks them Paid), HR4 final pay.
 *                           payment: Dr 2000 / salaries / reimbursements   Cr cash or bank   Cr 2150 EWT
 * (/fin/financials/payables.php through public/router.php, which signs the user in first.)
 * The rules are in app/Fin/Financials/PayablesService.php; the page is resources/views/fin/financials/payables.php.
 */

use Atiera\Fin\Financials\PayablesService;

require_once APP_ROOT . '/app/Support/log1/log1.php';
hr_require_any('payables.manage', 'disbursement.approve', 'disbursement.release');

$me = hr_me();
$tolerance = erp_amount_setting('invoice_tolerance', 1.0);
fin_sync_hr_vouchers();

/** Where the thing being paid can be seen (used by the view). */
function voucher_source_url(array $v): string
{
    return PayablesService::sourceUrl($v);
}

$payables = new PayablesService();
if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'vouchers'];
    try {
        if ($action === 'bill_po') {
            hr_require('payables.manage');
            $back = ['tab' => 'bills'];
            [$no, $poNo] = $payables->billPurchaseOrder(hr_in('po_id'), hr_in('supplier_invoice_no'), hr_date_in('invoice_date'), hr_in('net_amount'), $tolerance, $me);
            hr_flash('success', "$no recorded and matched to " . $poNo . '. The payment voucher waits for the Finance Manager.');
        }

        if ($action === 'bill_direct') {
            hr_require('payables.manage');
            $back = ['tab' => 'bills'];
            $no = $payables->billDirect(
                ['supplier_id' => hr_in('supplier_id'), 'department_id' => hr_in('department_id'), 'account_code' => hr_in('account_code'),
                'supplier_invoice_no' => hr_in('supplier_invoice_no'), 'invoice_date' => hr_date_in('invoice_date'), 'net_amount' => hr_in('net_amount'),
                'description' => hr_in('description'), 'training_session_id' => hr_in('training_session_id'), 'override_reason' => hr_in('override_reason'), 'vat' => hr_in('vat')],
                hr_can('budget.override'),
                $me
            );
            hr_flash('success', "$no recorded. The payment voucher waits for the Finance Manager.");
        }

        if ($action === 'bill_void') {
            hr_require('payables.manage');
            $bill = $payables->bill(hr_in('bill_id'));
            $back = ['tab' => 'bills', 'id' => hr_in('bill_id')];
            $payables->voidBill($bill, hr_in('reason'));
            hr_flash('info', $bill['bill_no'] . ' voided and reversed. Deliveries on its PO are waiting for an invoice again.');
        }

        if (in_array($action, ['approve', 'reject', 'release', 'resubmit'], true)) {
            $voucher = $payables->voucher(hr_in('voucher_id'));
            if ($action === 'approve') {
                hr_require('disbursement.approve');
                hr_step_up_require('approve this payment');
                [$result, $threshold] = $payables->approve($voucher, $me['user_id']);
                hr_flash('success', $voucher['voucher_no'] . match ($result) {
                    'second' => ' received its second approval. The cashier can release it.',
                    'first' => ' is waiting for a second approver because it is at least ' . hr_money($threshold) . '.',
                    default => ' approved. The cashier can release it.',
                });
            }
            if ($action === 'reject') {
                hr_require('disbursement.approve');
                hr_step_up_require('reject this payment');
                $payables->reject($voucher, hr_in('note'));
                hr_flash('info', $voucher['voucher_no'] . ($voucher['source_type'] === 'fin_bills' ? ' rejected. The bill stays open until it is corrected or voided.' : ' rejected: it will not be paid through FIN.'));
            }
            if ($action === 'resubmit') {
                hr_require('payables.manage');
                $payables->resubmit($voucher, hr_in('note'), $me['user_id']);
                hr_flash('success', $voucher['voucher_no'] . ' sent for approval again.');
            }
            if ($action === 'release') {
                hr_require('disbursement.release');
                hr_step_up_require('release this payment');
                $payables->release($voucher, hr_in('method'), hr_in('reference_no'), hr_in('cash_account'));
                hr_flash('success', $voucher['voucher_no'] . ' released: ' . hr_money($voucher['net_amount']) . ' to ' . $voucher['payee_name'] . '.'
                    . ($voucher['source_type'] === 'payroll_periods' ? ' Employees can now see their payslips.' : ''));
            }
            $back = ['voucher' => $voucher['voucher_id']];
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$tabs = [];
if (hr_can('disbursement.approve') || hr_can('disbursement.release') || hr_can('payables.manage')) {
    $q = fin_queue_counts();
    $tabs['vouchers'] = ['Payments', $q['to_approve'] + $q['to_release']];
}
if (hr_can('payables.manage')) {
    $tabs['bills'] = ['Supplier bills', $payables->unbilledPoCount()];
}
$tab = erp_current_tab($tabs);
$voucherView = hr_get('voucher') !== '' ? $payables->voucherDetail(hr_get('voucher')) : null;
$billView = $tab === 'bills' && hr_get('id') !== '' ? $payables->bill(hr_get('id')) : null;
$releaseForm = static function (array $v): string {
    $blocked = fin_voucher_release_block_reason($v, (string) ($_SESSION['user_id'] ?? ''));
    return '<form method="post" class="hr-inline-form" style="flex-wrap:wrap" data-step-up="release payment">' . hr_csrf_field() . '<input type="hidden" name="voucher_id" value="' . hr_e($v['voucher_id']) . '">'
        . '<select class="hr-input" name="method" aria-label="Payment method">' . hr_options(FIN_PAY_METHODS, 'Bank transfer') . '</select>'
        . '<select class="hr-input" name="cash_account" aria-label="Paid from">' . fin_cash_account_options('1010') . '</select>'
        . '<input class="hr-input" name="reference_no" maxlength="64" placeholder="Check / transfer ref." aria-label="Reference" style="width:150px">'
        . '<button class="ui-action ui-action-approve" name="action" value="release"' . ($blocked ? ' disabled title="' . hr_e($blocked) . '"' : '') . ' data-ui-confirm="Release ' . hr_e(hr_money($v['net_amount'])) . ' to ' . hr_e($v['payee_name']) . '?" data-ui-confirm-accept="Release payment" data-ui-confirm-tone="primary">Release</button>'
        . ($blocked ? '<small class="hr-muted">' . hr_e($blocked) . '</small>' : '') . '</form>';
};

require APP_ROOT . '/resources/views/fin/financials/payables.php';
