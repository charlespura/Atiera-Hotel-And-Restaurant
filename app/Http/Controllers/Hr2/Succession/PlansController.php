<?php

/**
 * HR2 Succession plans (/hr2/succession/plans.php through public/router.php, which signs the user in first): plans for key positions
 * and their candidates. The rules are in app/Hr2/Succession/PlanService.php; the page is
 * resources/views/hr2/succession/plans.php.
 */

use Atiera\Hr2\Succession\PlanService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('succession.plan.view');

$canManage = hr_can('succession.plan.manage');
$succession = new PlanService();

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('succession.plan.manage');
    $action = hr_in('action');
    $planId = hr_in('plan_id');
    try {
        if ($action === 'create') {
            $succession->create(hr_in('position_id'), hr_in('incumbent'), hr_in('risk'), hr_in('notes'));
            hr_flash('success', 'Succession plan created.');
        }
        if ($action === 'add_candidate') {
            $succession->saveCandidate($planId, hr_in('employee_id'), hr_in('readiness'), hr_in('development_plan'));
            hr_flash('success', 'Candidate saved.');
        }
        if ($action === 'remove_candidate') {
            $succession->removeCandidate($planId, hr_in('employee_id'));
        }
        if ($action === 'delete_plan') {
            $succession->delete($planId);
            hr_flash('info', 'Plan deleted.');
        }
    } catch (mysqli_sql_exception $error) {
        hr_flash('danger', 'That position already has a succession plan.');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self());
}

$plans = $succession->plans(hr_scope('succession.plan.view') === 'all', $_SESSION['department_id'] ?? '');
$candidates = $succession->candidates($plans);

require APP_ROOT . '/resources/views/hr2/succession/plans.php';
