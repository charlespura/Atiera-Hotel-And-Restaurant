<?php

/**
 * LOG1 Suppliers: supplier list, accreditation and performance.
 *   supplier.manage:  add and edit suppliers; accredit (needs a TIN), blacklist (needs a reason) or deactivate.
 *                     Only accredited suppliers can receive purchase orders.
 *   purchase.order / payables.manage / logistics.documents.view: view suppliers.
 * Performance comes from receiving reports (on time, quality 1–5). Contracts and permits come from
 * ADM Legal (legal_matters.supplier_id), purchase orders from LOG1 and bills from FIN.
 * (/log1/logistics/suppliers.php through public/router.php, which signs the user in first.)
 * The rules are in app/Log1/Logistics/SupplierService.php; the page is resources/views/log1/logistics/suppliers.php.
 */

use Atiera\Log1\Logistics\SupplierService;

require_once APP_ROOT . '/app/Support/log1/log1.php';
hr_require_any('supplier.manage', 'purchase.order', 'payables.manage', 'logistics.documents.view');

const SUPPLIER_STATUSES = SupplierService::STATUSES;
const SUPPLIER_EWT = SupplierService::EWT;
$me = hr_me();
$canManage = hr_can('supplier.manage');

$supplierService = new SupplierService();
if (hr_is_post()) {
    hr_csrf_check();
    hr_require('supplier.manage');
    $action = hr_in('action');
    $id = hr_in('supplier_id');

    if ($action === 'save') {
        try {
            [$id, $isNew] = $supplierService->save($id, ['name' => hr_in('name'), 'email' => hr_in('email'), 'category' => hr_in('category'), 'tin' => hr_in('tin'),
                'contact_person' => hr_in('contact_person'), 'phone' => hr_in('phone'), 'address' => hr_in('address'), 'vat_registered' => hr_in('vat_registered'),
                'ewt_rate' => hr_in('ewt_rate'), 'payment_terms_days' => hr_in('payment_terms_days', '30')], $me['user_id']);
        } catch (RuntimeException $error) {
            hr_flash('danger', $error->getMessage());
            hr_redirect(hr_self(['edit' => $id ?: 'new']));
        }
        hr_flash('success', $isNew ? 'Supplier added. Accredit it before sending purchase orders.' : 'Supplier saved.');
        hr_redirect(hr_self(['id' => $id]));
    }

    if ($action === 'review') {
        try {
            $status = hr_in('status');
            [$name, $open] = $supplierService->review($id, $status, hr_in('status_note'), $me['user_id']);
            hr_flash('success', $name . ' is now ' . strtolower($status) . '.');
            if ($open && $status !== 'Accredited') {
                hr_flash('warning', "$open open purchase order(s) with this supplier are not affected. Cancel them in Purchase orders if needed.");
            }
        } catch (RuntimeException $error) {
            hr_flash('danger', $error->getMessage());
        }
        hr_redirect(hr_self(['id' => $id]));
    }
    hr_redirect(hr_self());
}

$ratings = log_supplier_ratings();
$view = hr_get('id') !== '' ? $supplierService->view(hr_get('id')) : null;
$editing = $canManage && hr_get('edit') !== '' ? (hr_get('edit') === 'new' ? [] : $supplierService->find(hr_get('edit'))) : null;

if ($view) {
    ['orders' => $orders, 'bills' => $bills, 'contracts' => $contracts, 'openBills' => $openBills] = $supplierService->history($view);
}

$status = in_array(hr_get('status'), SUPPLIER_STATUSES, true) ? hr_get('status') : '';
$q = mb_substr(hr_get('q'), 0, 80);
$suppliers = $supplierService->list($status, $q);
$counts = $supplierService->counts();

require APP_ROOT . '/resources/views/log1/logistics/suppliers.php';
