<?php

/**
 * HR1 Onboarding templates (/hr1/onboarding/templates.php through public/router.php, which signs the user in first): the tasks every new
 * hire gets. The rules are in app/Hr1/Onboarding/TemplateService.php; the page is
 * resources/views/hr1/onboarding/templates.php. A refused save shows the form again with what was typed.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr1\Onboarding\TemplateService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('onboarding.template.manage');

const ONBOARDING_AREAS = TemplateService::AREAS;

$templateService = new TemplateService();
$formError = '';
$formValues = [];
$formTemplateId = '';
if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $templateId = hr_in('template_id');
    if ($action === 'save') {
        $formTemplateId = $templateId;
        foreach (['title', 'owner_area', 'days_after_hire', 'department_id', 'action_url', 'sort_order'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
        $formValues['is_active'] = isset($_POST['is_active']);
        try {
            $templateService->save($templateId, [
                'title' => hr_in('title'),
                'owner_area' => hr_in('owner_area'),
                'days_after_hire' => hr_in('days_after_hire'),
                'department_id' => hr_in('department_id'),
                'action_url' => hr_in('action_url'),
                'sort_order' => hr_in('sort_order'),
                'is_active' => isset($_POST['is_active']),
            ]);
            hr_flash('success', 'Template saved. New hires get this task from now on.');
            hr_redirect(hr_self());
        } catch (ValidationException $e) {
            $formError = $e->getMessage();
        }
    }
    if ($action === 'delete') {
        $templateService->delete($templateId);
        hr_flash('info', 'Template deleted. Existing tasks are kept.');
    }
    if ($action !== 'save' || $formError === '') {
        hr_redirect(hr_self());
    }
}

$templates = $templateService->all();
$editing = $formTemplateId !== '' ? $templateService->find($formTemplateId) : null;
$templateForm = $formValues ?: ($editing ?? []);
$departments = $templateService->departmentOptions();
// Values for the edit modal (hr_edit_attrs): Add and Edit fill the same form.
$templateValues = static fn (array $t): array => ['template_id' => $t['template_id'] ?? '', 'title' => $t['title'] ?? '', 'owner_area' => $t['owner_area'] ?? 'HR1',
    'days_after_hire' => (string) ($t['days_after_hire'] ?? 1), 'sort_order' => (string) ($t['sort_order'] ?? 200), 'department_id' => $t['department_id'] ?? '',
    'action_url' => $t['action_url'] ?? '', 'is_active' => (int) ($t['is_active'] ?? 1)];

require APP_ROOT . '/resources/views/hr1/onboarding/templates.php';
