<?php

/**
 * FIN Receivables (city ledger): customers, sales invoices and collections (official receipts).
 *   receivables.manage: everything on this page.
 *   invoice     Dr 1110 Accounts receivable (total)  Cr revenue accounts (by department)  Cr 2200 Output VAT
 *   collection  Dr cash/bank  Cr 1110 (against an invoice) or Cr 2300 Guest deposits (advance payment)
 *   void        reversing entry; only for unpaid invoices
 * Core 1 (front office folios) and Core 2 (banquets) will post their charges here when they are built.
 * (/fin/financials/receivables.php through public/router.php, which signs the user in first.)
 * The rules are in app/Fin/Financials/ReceivablesService.php; the page is resources/views/fin/financials/receivables.php.
 */

use Atiera\Fin\Financials\ReceivablesService;

require_once APP_ROOT . '/app/Support/fin/fin.php';
hr_require('receivables.manage');

const FIN_COLLECTION_METHODS = ReceivablesService::COLLECTION_METHODS;
$me = hr_me();
$formError = '';
$formValues = [];
$formCustomerId = '';

/** Open balance per customer (used by the view). */
function customer_balance(string $customerId): float
{
    return ReceivablesService::balance($customerId);
}

$receivables = new ReceivablesService();
if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'invoices'];
    if ($action === 'customer_save') {
        $formCustomerId = hr_in('customer_id');
        foreach (ReceivablesService::CUSTOMER_FIELDS as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
    }
    try {
        if ($action === 'customer_save') {
            $back = ['tab' => 'customers'];
            $in = [];
            foreach (ReceivablesService::CUSTOMER_FIELDS as $field) {
                $in[$field] = hr_in($field, $field === 'terms_days' ? '30' : '');
            }
            $id = $receivables->saveCustomer(hr_in('customer_id'), $in);
            hr_flash('success', 'Customer saved.');
            $back = ['tab' => 'customers', 'customer' => $id];
        }

        if ($action === 'invoice_create') {
            [$id, $no, $total, $due, $customer] = $receivables->createInvoice(
                hr_in('customer_id'),
                hr_date_in('invoice_date'),
                hr_date_in('due_date'),
                hr_in('description'),
                erp_rows('lines', ['description', 'account', 'department_id', 'amount']),
                hr_in('vat') !== '0',
                $me
            );
            hr_flash('success', "$no recorded: " . hr_money($total) . ' due ' . hr_date($due) . '.');
            if ((float) $customer['credit_limit'] > 0 && customer_balance($customer['customer_id']) > (float) $customer['credit_limit']) {
                hr_flash('warning', $customer['name'] . ' is now over its credit limit of ' . hr_money($customer['credit_limit']) . '. Ask for payment before extending more credit.');
            }
            $back = ['id' => $id];
        }

        if ($action === 'invoice_void') {
            $invoice = $receivables->invoice(hr_in('invoice_id'));
            $back = ['id' => hr_in('invoice_id')];
            $receivables->voidInvoice($invoice, hr_in('reason'));
            hr_flash('info', $invoice['invoice_no'] . ' voided and reversed in the ledger.');
        }

        if ($action === 'collect') {
            $invoice = hr_in('invoice_id') !== '' ? $receivables->invoice(hr_in('invoice_id')) : null;
            [$no, $amount, $customer] = $receivables->collect($invoice, ['customer_id' => hr_in('customer_id'), 'amount' => hr_in('amount'), 'received_date' => hr_date_in('received_date'),
                'method' => hr_in('method'), 'deposit_account' => hr_in('deposit_account'), 'reference_no' => hr_in('reference_no'), 'notes' => hr_in('notes')], $me);
            hr_flash('success', "Official receipt $no: " . hr_money($amount) . ' from ' . $customer['name'] . '.');
            $back = $invoice ? ['id' => $invoice['invoice_id']] : ['tab' => 'collections'];
        }
    } catch (RuntimeException $error) {
        if ($action === 'customer_save') {
            $formError = $error->getMessage();
        } else {
            hr_flash('danger', $error->getMessage());
        }
    }
    if ($action !== 'customer_save' || $formError === '') {
        hr_redirect(hr_self($back));
    }
}

$tabs = [
    'invoices' => ['Invoices', $receivables->openInvoiceCount()],
    'collections' => ['Collections', null],
    'customers' => ['Customers', null],
];
$tab = erp_current_tab($tabs);
$view = hr_get('id') !== '' ? $receivables->invoice(hr_get('id')) : null;
$customerOptions = hr_options_map($receivables->activeCustomers(), hr_get('customer'), true, 'Select customer…');
$editingCustomer = $formCustomerId !== '' ? $receivables->customer($formCustomerId) : (!hr_is_post() && hr_get('edit') !== '' ? $receivables->customer(hr_get('edit')) : null);
$customerForm = $formValues ?: ($editingCustomer ?? []);
$activeCustomerTypes = hr_configurable_type_values('customer_type');
$customerTypes = hr_configurable_type_values('customer_type', $customerForm['type'] ?? null);
$departments = hr_department_options(null, true);
// Values for the edit modal (hr_edit_attrs): Add and Edit fill the same form.
$customerValues = static fn (array $c): array => ['customer_id' => $c['customer_id'] ?? '', 'name' => $c['name'] ?? '',
    'type' => $c['type'] ?? (in_array('Corporate', $activeCustomerTypes, true) ? 'Corporate' : ($activeCustomerTypes[0] ?? '')),
    'contact_person' => $c['contact_person'] ?? '', 'email' => $c['email'] ?? '', 'phone' => $c['phone'] ?? '', 'address' => $c['address'] ?? '', 'tin' => $c['tin'] ?? '',
    'credit_limit' => (string) ($c['credit_limit'] ?? '0'), 'terms_days' => (string) ($c['terms_days'] ?? '30'), 'is_active' => (string) (int) ($c['is_active'] ?? 1)];

require APP_ROOT . '/resources/views/fin/financials/receivables.php';
