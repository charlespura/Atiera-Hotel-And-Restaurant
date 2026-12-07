<?php

/**
 * HR4 Loan types (/hr4/loans/types.php through public/router.php, which signs the user in first): company-wide payroll managers add
 * and change loan types and their accounts. The rules are in app/Hr4/Loans/LoanTypeService.php; the page is
 * resources/views/hr4/loans/types.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr4\Loans\LoanTypeService;

require_once APP_ROOT . '/app/Support/hr4/loans.php';
hr_require('loan.manage');
if (hr_scope('loan.manage') !== 'all') {
    hr_forbidden('Only company-wide payroll managers can configure loan types.');
}
$loanTypes = new LoanTypeService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('loan_type_id');
    try {
        if ($action === 'save') {
            hr_flash('success', $loanTypes->save($id, ['name' => hr_in('name'), 'category' => hr_in('category'), 'agency' => hr_in('agency'), 'account_code' => hr_in('account_code')], isset($_POST['is_active'])));
        } elseif ($action === 'delete') {
            [$type, $message] = $loanTypes->delete($id);
            hr_flash($type, $message);
        }
    } catch (ValidationException $e) {
        hr_flash('danger', $e->getMessage());
    }
    hr_redirect(hr_self());
}

$types = $loanTypes->all();
$edit = hr_get('edit');
$editing = $edit !== '' ? ($edit === 'new' ? [] : $loanTypes->find($edit)) : null;
$editingUsed = $editing ? $loanTypes->usage($editing['name']) : 0;
$accounts = $loanTypes->accounts($editing ? $editing['account_code'] : null);
// Values for the edit modal (hr_edit_attrs): a used type keeps its name, workflow and account.
$loanTypeDefaults = ['category' => 'Company', 'agency' => 'None', 'account_code' => '1120', 'is_active' => 1];
$loanTypeValues = static function (array $t): array {
    $used = (int) ($t['used'] ?? 0) > 0;
    return ['loan_type_id' => $t['loan_type_id'] ?? '', 'name' => $t['name'] ?? '', 'category' => $t['category'],
        'agency' => $t['agency'] === 'None' ? '' : $t['agency'], 'account_code' => $t['account_code'], 'is_active' => (int) $t['is_active'],
        '__lock' => $used ? ['name', 'category', 'agency', 'account_code'] : [], '__show' => $used ? ['used'] : [],
        '__labels' => ['account_code' => $t['account_code'] . (isset($t['account_name']) ? ' · ' . $t['account_name'] : '')]];
};

require APP_ROOT . '/resources/views/hr4/loans/types.php';
