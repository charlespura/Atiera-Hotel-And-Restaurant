<?php

/**
 * HR4 Benefit plans (/hr4/benefits/plans.php through public/router.php, which signs the user in first): add and edit plans, decide
 * enrolment requests and enrol employees. The rules are in app/Hr4/Benefits/PlanService.php and
 * EnrollmentService.php; the page is resources/views/hr4/benefits/plans.php.
 */

use Atiera\Hr4\Benefits\EnrollmentService;
use Atiera\Hr4\Benefits\PlanService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('benefits.manage');

$me = hr_me();
$benefitPlans = new PlanService();
$benefitEnrollments = new EnrollmentService();

$formError = '';
$formValues = [];
$formPlanId = '';
if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'save_plan') {
        $formPlanId = hr_in('plan_id');
        foreach (['name', 'provider', 'type', 'coverage', 'employee_share', 'employer_share'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
        $formValues['is_active'] = isset($_POST['is_active']);
    }
    try {
        if ($action === 'save_plan') {
            $benefitPlans->save(hr_in('plan_id'), ['name' => hr_in('name'), 'provider' => hr_in('provider'), 'type' => hr_in('type'), 'coverage' => hr_in('coverage'),
                'employee_share' => hr_num('employee_share'), 'employer_share' => hr_num('employer_share')], isset($_POST['is_active']));
            hr_flash('success', 'Plan saved.');
        }
        if (in_array($action, ['approve', 'reject', 'cancel'], true)) {
            $status = $benefitEnrollments->decide(hr_in('enrollment_id'), $action, $me['user_id']);
            if ($status !== null) {
                hr_flash('success', 'Enrollment ' . strtolower($status) . ($status === 'Active' ? '. The employee share is deducted from the next payroll.' : '.'));
            }
        }
        if ($action === 'enroll') {
            $benefitEnrollments->enroll(hr_in('employee_id'), hr_in('plan_id'), (int) hr_in('dependents'), $me['user_id']);
            hr_flash('success', 'Employee enrolled.');
        }
    } catch (mysqli_sql_exception $error) {
        if ($action === 'save_plan') {
            $formError = 'A plan with that name already exists.';
        } else {
            hr_flash('danger', 'A plan with that name already exists.');
        }
    } catch (RuntimeException $error) {
        if ($action === 'save_plan') {
            $formError = $error->getMessage();
        } else {
            hr_flash('danger', $error->getMessage());
        }
    }
    if ($action !== 'save_plan' || $formError === '') {
        hr_redirect(hr_self());
    }
}

$plans = $benefitPlans->all();
$benefitTypes = $benefitPlans->activeTypes();
$enrollments = $benefitEnrollments->all();
$editing = $formPlanId !== '' ? $benefitPlans->find($formPlanId) : (!hr_is_post() && hr_get('edit') !== '' ? $benefitPlans->find(hr_get('edit')) : null);
$planForm = $formValues ?: ($editing ?? []);
$planTypes = $benefitTypes;
if (!empty($planForm['type']) && !in_array($planForm['type'], $planTypes, true)) {
    $planTypes[] = $planForm['type'];
}
// Values for the edit modal (hr_edit_attrs): Add and Edit fill the same form.
$planValues = static fn (array $p): array => ['plan_id' => $p['plan_id'] ?? '', 'name' => $p['name'] ?? '', 'provider' => $p['provider'] ?? '',
    'type' => $p['type'] ?? ($benefitTypes[0] ?? ''), 'coverage' => $p['coverage'] ?? '', 'employee_share' => (string) ($p['employee_share'] ?? '0'),
    'employer_share' => (string) ($p['employer_share'] ?? '0'), 'is_active' => (int) ($p['is_active'] ?? 1)];

require APP_ROOT . '/resources/views/hr4/benefits/plans.php';
