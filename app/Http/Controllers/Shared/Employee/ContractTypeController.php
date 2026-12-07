<?php

/**
 * Employee → Employment types (/shared/employee/contract-type.php through public/router.php, which signs the user in first; employee.edit for
 * all departments): add, change, deactivate or delete the types of employment contract. Rules:
 * app/Shared/Employee/ContractTypeService.php; page: resources/views/shared/employee/contract-type.php.
 */

use Atiera\Shared\Employee\ContractTypeService;
use Atiera\Exceptions\ValidationException;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('employee.edit');
if (hr_scope('employee.edit') !== 'all') {
    hr_forbidden('Only company-wide employee editors can configure employment types.');
}

$contractTypes = new ContractTypeService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('contract_type_id');
    try {
        if ($action === 'save') {
            hr_flash('success', $contractTypes->save(
                $id,
                trim(mb_substr(hr_in('name'), 0, 64)),
                trim(mb_substr(hr_in('description'), 0, 2000)),
                (string) ($_POST['is_probationary'] ?? '0') === '1',
                isset($_POST['is_active'])
            ));
        } elseif ($action === 'delete') {
            [$type, $message] = $contractTypes->delete($id);
            hr_flash($type, $message);
        }
    } catch (ValidationException $refused) {
        hr_flash('danger', $refused->getMessage());
    }
    hr_redirect(hr_self());
}

$types = $contractTypes->all();
$edit = hr_get('edit');
$editing = $edit !== '' ? ($edit === 'new' ? [] : $contractTypes->find($edit)) : null;
$used = $editing && !empty($editing['contract_type_id']) ? $contractTypes->usage($editing['contract_type_id']) : 0;
$systemType = $editing && !empty($editing['system_key']);

require APP_ROOT . '/resources/views/shared/employee/contract-type.php';
