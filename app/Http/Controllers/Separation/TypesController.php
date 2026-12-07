<?php

/**
 * HR4 Separation types (public/separation/types.php, which signs the user in first): company-wide separation
 * approvers add, rename, deactivate and delete types. The rules are in app/Separation/TypeService.php; the page
 * is resources/views/separation/types.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Separation\TypeService;

require_once APP_ROOT . '/app/Support/hr.php';
hr_require('separation.approve');
if (hr_scope('separation.approve') !== 'all') {
    hr_forbidden('Only company-wide separation approvers can configure separation types.');
}
$separationTypes = new TypeService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('separation_type_id');
    try {
        if ($action === 'save') {
            hr_flash('success', $separationTypes->save($id, hr_in('name'), isset($_POST['is_active'])));
        } elseif ($action === 'delete') {
            [$type, $message] = $separationTypes->delete($id);
            hr_flash($type, $message);
        }
    } catch (ValidationException $e) {
        hr_flash('danger', $e->getMessage());
    }
    hr_redirect(hr_self());
}

$types = $separationTypes->all();
$edit = hr_get('edit');
$editing = $edit !== '' ? ($edit === 'new' ? [] : $separationTypes->find($edit)) : null;

require APP_ROOT . '/resources/views/separation/types.php';
