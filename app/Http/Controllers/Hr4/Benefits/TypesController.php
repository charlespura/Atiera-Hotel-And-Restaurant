<?php

/**
 * HR4 Benefit types (/hr4/benefits/types.php through public/router.php, which signs the user in first): company-wide benefits
 * managers add, rename, deactivate and delete benefit types. The rules are in app/Hr4/Benefits/PlanService.php;
 * the page is resources/views/hr4/benefits/types.php.
 */

use Atiera\Hr4\Benefits\PlanService;
use Atiera\Exceptions\ValidationException;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('benefits.manage');
if (hr_scope('benefits.manage') !== 'all') {
    hr_forbidden('Only company-wide benefits managers can configure benefit types.');
}
$benefitPlans = new PlanService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('benefit_type_id');
    try {
        if ($action === 'save') {
            hr_flash('success', $benefitPlans->saveType($id, hr_in('name'), isset($_POST['is_active'])));
        } elseif ($action === 'delete') {
            [$type, $message] = $benefitPlans->deleteType($id);
            hr_flash($type, $message);
        }
    } catch (ValidationException $e) {
        hr_flash('danger', $e->getMessage());
    }
    hr_redirect(hr_self());
}

$types = $benefitPlans->types();
$edit = hr_get('edit');
$editing = $edit !== '' ? ($edit === 'new' ? [] : $benefitPlans->findType($edit)) : null;

require APP_ROOT . '/resources/views/hr4/benefits/types.php';
