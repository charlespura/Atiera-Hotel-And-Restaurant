<?php

/**
 * HR1 Performance appraisals (/hr1/performance/appraisals.php through public/router.php, which signs the user in first): appraisal cycles
 * for regular employees. HR opens a cycle -> manager sets KPI goals -> employee self-review (my-appraisal.php)
 * -> manager rates each goal -> HR approves (not the reviewer) -> employee acknowledges.
 * The rules are in app/Hr1/Performance/AppraisalService.php; the page is resources/views/hr1/performance/appraisals.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr1\Performance\AppraisalService;

require_once APP_ROOT . '/app/Support/hr1/hr1.php';
hr_require_any('performance.review', 'performance.manage');

$me = hr_me();
$isHr = hr_can('performance.manage');
$appraisal = hr_get('a') !== '' || (hr_is_post() && hr_in('a') !== '') ? hr1_appraisal(hr_in('a')) : null;
if ($appraisal && !hr_can('performance.review', hr_target($appraisal)) && !hr_can('performance.manage', hr_target($appraisal))) {
    hr_forbidden();
}
$employee = $appraisal ? hr_employee($appraisal['employee_id']) : null;
// Reviewer = has review scope over this person and is not the person themself.
$canReview = $appraisal && hr_can('performance.review', hr_target($appraisal)) && $appraisal['employee_id'] !== $me['employee_id'];
$cycleOpen = $appraisal && $appraisal['cycle_status'] === 'Open';
$appraisals = new AppraisalService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    // ---- HR: open or close a cycle ----
    if ($action === 'create_cycle') {
        hr_require('performance.manage');
        try {
            [$cycleId, $message] = $appraisals->createCycle($me, mb_substr(hr_in('name'), 0, 100), hr_in('cycle_type'), hr_date_in('period_start'), hr_date_in('period_end'), hr_date_in('due_date'));
            hr_flash('success', $message);
            hr_redirect(hr_self(['cycle' => $cycleId]));
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
        }
        hr_redirect(hr_self());
    }
    if ($action === 'close_cycle') {
        hr_require('performance.manage');
        $closed = $appraisals->closeCycle(hr_in('cycle'));
        if ($closed !== null) {
            hr_flash('info', $closed . ' closed. Unfinished appraisals are now locked.');
        }
        hr_redirect(hr_self(['cycle' => hr_in('cycle')]));
    }

    if (!$appraisal) {
        hr_redirect(hr_self());
    }
    $self = hr_self(['a' => $appraisal['appraisal_id']]);
    if (!$cycleOpen) {
        hr_flash('warning', 'This cycle is closed.');
        hr_redirect($self);
    }

    // ---- Manager: KPI goals ----
    if (in_array($action, ['add_goal', 'delete_goal', 'load_standard', 'send_self'], true)) {
        if (!$canReview) {
            hr_forbidden('Only the employee\'s manager (not the employee) can set goals.');
        }
        if ($appraisal['status'] !== 'Goal setting') {
            hr_flash('warning', 'Goals are locked after they are sent to the employee.');
            hr_redirect($self);
        }
        try {
            if ($action === 'add_goal') {
                $appraisals->addGoal($appraisal, hr_in('title'), hr_in('measure'), (int) hr_in('weight'));
                hr_flash('success', 'Goal added.');
            }
            if ($action === 'delete_goal') {
                $appraisals->deleteGoal($appraisal['appraisal_id'], hr_in('goal'));
                hr_flash('info', 'Goal removed.');
            }
            if ($action === 'load_standard') {
                $appraisals->loadStandard($appraisal);
                hr_flash('success', 'Standard hotel KPIs loaded. Edit them if this job needs different goals.');
            }
            if ($action === 'send_self') {
                [$type, $message] = $appraisals->sendToEmployee($appraisal, $employee);
                hr_flash($type, $message);
            }
        } catch (ValidationException $e) {
            hr_flash($e->getCode() === 1 ? 'warning' : 'danger', $e->getMessage());
        }
        hr_redirect($self);
    }

    // ---- Manager: rate the goals ----
    if ($action === 'submit_review') {
        if (!$canReview) {
            hr_forbidden('Only the employee\'s manager (not the employee) can rate this appraisal.');
        }
        if (!in_array($appraisal['status'], ['Manager review', 'Returned'], true)) {
            hr_flash('warning', 'This appraisal is not waiting for your rating.');
            hr_redirect($self);
        }
        try {
            $scores = is_array($_POST['score'] ?? null) ? $_POST['score'] : [];
            hr_flash('success', $appraisals->submitReview($appraisal, $employee, $me, $scores, hr_in('recommendation'), hr_in('strengths'), hr_in('improvements')));
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
        }
        hr_redirect($self);
    }

    // ---- HR: approve or return ----
    if (in_array($action, ['approve', 'return'], true)) {
        hr_require('performance.manage', hr_target($appraisal));
        if ($appraisal['status'] !== 'Submitted') {
            hr_flash('warning', 'This appraisal is not waiting for approval.');
        } elseif (AppraisalService::isOwnDecision($appraisal, $me)) {
            hr_flash('danger', 'You rated this appraisal (or it is yours), so another HR approver must approve it.');
        } elseif ($action === 'return') {
            try {
                $appraisals->returnToManager($appraisal, $employee, hr_in('return_note'));
                hr_flash('info', 'Returned to the manager.');
            } catch (ValidationException $e) {
                hr_flash('danger', $e->getMessage());
            }
        } else {
            [$message, $link] = $appraisals->approve($appraisal, $employee, $me);
            hr_flash('success', $message, $link);
        }
        hr_redirect($self);
    }
    hr_redirect($self);
}

// ---- List view data ----
$cycles = $appraisals->cycles();
$cycle = AppraisalService::pickCycle($cycles, hr_get('cycle') ?: ($appraisal['cycle_id'] ?? ''));
$tabs = AppraisalService::TABS;
$tab = array_key_exists(hr_get('tab'), $tabs) ? hr_get('tab') : ($isHr && !hr_scope_at_least('performance.review', 'department') ? 'hr' : 'all');
$rows = $counts = [];
$stats = ['total' => 0, 'approved' => 0, 'avg' => null, 'ratings' => []];
if ($cycle) {
    [$counts, $stats, $rows] = $appraisals->cycleData($cycle, $tab);
}
$tabCount = static fn (string $key): int => AppraisalService::tabCount($counts, $key);
$attendance = $appraisal && $appraisal['attendance_summary'] ? json_decode((string) $appraisal['attendance_summary'], true) : null;
$weightUsed = $appraisal ? array_sum(array_column($appraisal['goals'], 'weight')) : 0;

require APP_ROOT . '/resources/views/hr1/performance/appraisals.php';
