<?php
/**
 * HR1 Performance Management: appraisal cycles for regular employees.
 * HR opens a cycle -> manager sets KPI goals -> employee self-review (myAppraisal.php)
 * -> manager rates each goal -> HR approves (not the reviewer) -> employee acknowledges.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr1.php';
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

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    // ---- HR: open or close a cycle ----
    if ($action === 'create_cycle') {
        hr_require('performance.manage');
        $name = mb_substr(hr_in('name'), 0, 100);
        $type = hr_in('cycle_type');
        $start = hr_date_in('period_start');
        $end = hr_date_in('period_end');
        $due = hr_date_in('due_date');
        if ($name === '' || !hr_configurable_type_is_active('appraisal_cycle', $type) || !$start || !$end || !$due) {
            hr_flash('danger', 'Fill in the name, type, period and due date.');
        } elseif ($end < $start || $due < $start) {
            hr_flash('danger', 'The period end and due date must be after the period start.');
        } elseif (hr_val('SELECT 1 FROM appraisal_cycles WHERE name = ?', [$name])) {
            hr_flash('danger', 'A cycle with this name already exists.');
        } else {
            $cycleId = hr_uuid();
            $people = hr1_appraisal_population();
            hr_tx(function () use ($cycleId, $name, $type, $start, $end, $due, $me, $people) {
                hr_exec(
                    'INSERT INTO appraisal_cycles (cycle_id, name, cycle_type, period_start, period_end, due_date, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$cycleId, $name, $type, $start, $end, $due, $me['user_id']]
                );
                foreach ($people as $person) {
                    hr_exec('INSERT INTO appraisals (appraisal_id, cycle_id, employee_id) VALUES (?, ?, ?)', [hr_uuid(), $cycleId, $person['employee_id']]);
                }
            });
            hr_audit('appraisal_cycle_opened', ['cycle' => $name, 'employees' => count($people)]);
            hr_flash('success', "$name opened for " . count($people) . ' regular employee(s). Managers can now set KPI goals.');
            hr_redirect(hr_self(['cycle' => $cycleId]));
        }
        hr_redirect(hr_self());
    }
    if ($action === 'close_cycle') {
        hr_require('performance.manage');
        $cycle = hr_one('SELECT * FROM appraisal_cycles WHERE cycle_id = ?', [hr_in('cycle')]);
        if ($cycle && $cycle['status'] === 'Open') {
            hr_exec("UPDATE appraisal_cycles SET status = 'Closed', closed_at = NOW() WHERE cycle_id = ?", [$cycle['cycle_id']]);
            hr_audit('appraisal_cycle_closed', ['cycle' => $cycle['name']]);
            hr_flash('info', $cycle['name'] . ' closed. Unfinished appraisals are now locked.');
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
        $usedWeight = array_sum(array_column($appraisal['goals'], 'weight'));
        if ($action === 'add_goal') {
            $weight = (int) hr_in('weight');
            if (hr_in('title') === '' || $weight < 5 || $weight > 100) {
                hr_flash('danger', 'Give the goal a title and a weight from 5 to 100%.');
            } elseif ($usedWeight + $weight > 100) {
                hr_flash('danger', 'Weights cannot go over 100%. ' . (100 - $usedWeight) . '% is left.');
            } else {
                hr_exec(
                    'INSERT INTO appraisal_goals (goal_id, appraisal_id, title, measure, weight, sort_order) VALUES (?, ?, ?, ?, ?, ?)',
                    [hr_uuid(), $appraisal['appraisal_id'], mb_substr(hr_in('title'), 0, 150), mb_substr(hr_in('measure'), 0, 300) ?: null, $weight, count($appraisal['goals']) + 1]
                );
                hr_flash('success', 'Goal added.');
            }
        }
        if ($action === 'delete_goal') {
            hr_exec('DELETE FROM appraisal_goals WHERE goal_id = ? AND appraisal_id = ?', [hr_in('goal'), $appraisal['appraisal_id']]);
            hr_flash('info', 'Goal removed.');
        }
        if ($action === 'load_standard') {
            if ($appraisal['goals']) {
                hr_flash('warning', 'Remove the existing goals first.');
            } else {
                foreach (hr1_standard_kpis() as $i => [$title, $measure, $weight]) {
                    hr_exec(
                        'INSERT INTO appraisal_goals (goal_id, appraisal_id, title, measure, weight, sort_order) VALUES (?, ?, ?, ?, ?, ?)',
                        [hr_uuid(), $appraisal['appraisal_id'], $title, $measure, $weight, $i + 1]
                    );
                }
                hr_flash('success', 'Standard hotel KPIs loaded. Edit them if this job needs different goals.');
            }
        }
        if ($action === 'send_self') {
            if (!$appraisal['goals'] || $usedWeight !== 100) {
                hr_flash('danger', "Goal weights must add up to exactly 100% (now $usedWeight%).");
            } elseif ($employee['user_id']) {
                hr_exec("UPDATE appraisals SET status = 'Self-review' WHERE appraisal_id = ?", [$appraisal['appraisal_id']]);
                hr_notify(
                    'employee',
                    $employee['user_id'],
                    null,
                    'my_appraisal',
                    $appraisal['appraisal_id'],
                    'Your self-review is open',
                    $appraisal['cycle_name'] . ': rate yourself on your goals before ' . hr_date($appraisal['due_date']) . '.'
                );
                hr_flash('success', 'Sent to ' . $employee['full_name'] . ' for self-review.');
            } else {
                // No staff account, so no self-review: go straight to the manager's rating.
                hr_exec("UPDATE appraisals SET status = 'Manager review' WHERE appraisal_id = ?", [$appraisal['appraisal_id']]);
                hr_flash('info', $employee['full_name'] . ' has no staff account, so the self-review was skipped. You can rate now.');
            }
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
        $scores = is_array($_POST['score'] ?? null) ? $_POST['score'] : [];
        $goals = $appraisal['goals'];
        foreach ($goals as &$goal) {
            $value = (int) ($scores[$goal['goal_id']] ?? 0);
            $goal['manager_score'] = $value >= 1 && $value <= 5 ? $value : null;
        }
        unset($goal);
        $score = hr1_weighted_score($goals);
        $recommendation = hr_in('recommendation');
        if ($score === null || !in_array($recommendation, HR1_APPRAISAL_RECOMMENDATIONS, true) || hr_in('strengths') === '' || hr_in('improvements') === '') {
            hr_flash('danger', 'Rate every goal and fill in strengths, areas to improve and a recommendation.');
            hr_redirect($self);
        }
        $summary = hr1_attendance_summary($employee, $appraisal['period_start']);
        hr_tx(function () use ($goals, $appraisal, $score, $recommendation, $summary, $me) {
            foreach ($goals as $goal) {
                hr_exec('UPDATE appraisal_goals SET manager_score = ? WHERE goal_id = ?', [$goal['manager_score'], $goal['goal_id']]);
            }
            hr_exec(
                "UPDATE appraisals SET final_score = ?, overall_rating = ?, strengths = ?, improvements = ?, recommendation = ?, attendance_summary = ?,
                            reviewed_by = ?, submitted_at = NOW(), return_note = NULL, status = 'Submitted' WHERE appraisal_id = ?",
                [$score, hr1_rating_label($score), mb_substr(hr_in('strengths'), 0, 3000), mb_substr(hr_in('improvements'), 0, 3000), $recommendation,
                 json_encode($summary), $me['user_id'], $appraisal['appraisal_id']]
            );
        });
        hr_notify_permission(
            'performance.manage',
            $appraisal['department_id'],
            'appraisals',
            $appraisal['appraisal_id'],
            'Appraisal ready for approval',
            $employee['full_name'] . ' · ' . $appraisal['cycle_name'] . ' · score ' . number_format($score, 2)
        );
        hr_flash('success', 'Rating submitted to HR for approval. Score: ' . number_format($score, 2) . ' (' . hr1_rating_label($score) . ').');
        hr_redirect($self);
    }

    // ---- HR: approve or return ----
    if (in_array($action, ['approve', 'return'], true)) {
        hr_require('performance.manage', hr_target($appraisal));
        if ($appraisal['status'] !== 'Submitted') {
            hr_flash('warning', 'This appraisal is not waiting for approval.');
        } elseif ($appraisal['reviewed_by'] === $me['user_id'] || $appraisal['employee_id'] === $me['employee_id']) {
            hr_flash('danger', 'You rated this appraisal (or it is yours), so another HR approver must approve it.');
        } elseif ($action === 'return') {
            $note = mb_substr(hr_in('return_note'), 0, 500);
            if ($note === '') {
                hr_flash('danger', 'Tell the manager what to fix.');
            } else {
                hr_exec("UPDATE appraisals SET status = 'Returned', return_note = ? WHERE appraisal_id = ?", [$note, $appraisal['appraisal_id']]);
                if ($appraisal['reviewed_by']) {
                    hr_notify('employee', $appraisal['reviewed_by'], null, 'appraisals', $appraisal['appraisal_id'], 'Appraisal returned', $employee['full_name'] . ': ' . $note);
                }
                hr_flash('info', 'Returned to the manager.');
            }
        } else {
            hr_exec("UPDATE appraisals SET status = 'Approved', approved_by = ?, approved_at = NOW() WHERE appraisal_id = ?", [$me['user_id'], $appraisal['appraisal_id']]);
            hr_audit('appraisal_approved', ['employee' => $employee['employee_code'] ?? $employee['employee_id'], 'cycle' => $appraisal['cycle_name'], 'score' => $appraisal['final_score']], $employee['user_id'] ?: null);
            if ($employee['user_id']) {
                hr_notify(
                    'employee',
                    $employee['user_id'],
                    null,
                    'my_appraisal',
                    $appraisal['appraisal_id'],
                    'Your appraisal result is ready',
                    $appraisal['cycle_name'] . ': ' . $appraisal['overall_rating'] . '. Open it to read and acknowledge.'
                );
            }
            $next = [
                'Merit increase' => ['Next: file the salary increase in Compensation.', '/compensation/adjustments.php'],
                'Promotion' => ['Next: file the promotion in Compensation / 201 job history.', '/compensation/adjustments.php'],
                'Training' => ['Next: enroll the employee in a training session.', '/training/sessions.php'],
                'Performance improvement plan' => ['Next: set a follow-up with the manager and record competency gaps.', '/competency/assessments.php'],
            ][$appraisal['recommendation']] ?? null;
            hr_flash('success', 'Appraisal approved. ' . ($next[0] ?? ''), $next ? app_url($next[1]) : null);
        }
        hr_redirect($self);
    }
    hr_redirect($self);
}

// ---- List view data ----
$cycles = hr_all('SELECT * FROM appraisal_cycles ORDER BY period_start DESC, created_at DESC');
$cycleId = hr_get('cycle') ?: ($appraisal['cycle_id'] ?? '');
$cycle = null;
foreach ($cycles as $c) {
    if ($c['cycle_id'] === $cycleId || ($cycleId === '' && $c['status'] === 'Open' && !$cycle)) {
        $cycle = $c;
    }
}
$cycle ??= $cycles[0] ?? null;

$tabs = [
    'goals' => ['Needs goals', "a.status = 'Goal setting'"],
    'self' => ['With employee', "a.status = 'Self-review'"],
    'rate' => ['To rate', "a.status IN ('Manager review','Returned')"],
    'hr' => ['For HR approval', "a.status = 'Submitted'"],
    'done' => ['Approved', "a.status = 'Approved'"],
    'all' => ['All', '1 = 1'],
];
$tab = array_key_exists(hr_get('tab'), $tabs) ? hr_get('tab') : ($isHr && !hr_scope_at_least('performance.review', 'department') ? 'hr' : 'all');
[$scopeSql, $scopeParams] = hr_scope('performance.manage') === 'all' ? ['1 = 1', []] : hr_scope_filter('performance.review');
$rows = $counts = [];
$stats = ['total' => 0, 'approved' => 0, 'avg' => null, 'ratings' => []];
if ($cycle) {
    $base = "FROM appraisals a JOIN employees e ON e.employee_id = a.employee_id WHERE a.cycle_id = ? AND $scopeSql";
    $params = array_merge([$cycle['cycle_id']], $scopeParams);
    foreach (hr_all("SELECT a.status, COUNT(*) n $base GROUP BY a.status", $params) as $r) {
        $counts[$r['status']] = (int) $r['n'];
    }
    $stats['total'] = array_sum($counts);
    $stats['approved'] = $counts['Approved'] ?? 0;
    $stats['avg'] = hr_val("SELECT AVG(a.final_score) $base AND a.status = 'Approved'", $params);
    $stats['ratings'] = array_column(hr_all("SELECT a.overall_rating, COUNT(*) n $base AND a.status = 'Approved' GROUP BY a.overall_rating", $params), 'n', 'overall_rating');
    $rows = hr_all(
        "SELECT a.appraisal_id, a.status, a.final_score, a.overall_rating, a.acknowledged_at, a.employee_id,
                CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name, p.title AS position_title,
                (SELECT COUNT(*) FROM appraisal_goals g WHERE g.appraisal_id = a.appraisal_id) AS goal_count
           FROM appraisals a JOIN employees e ON e.employee_id = a.employee_id
           LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN positions p ON p.position_id = e.position_id
          WHERE a.cycle_id = ? AND {$tabs[$tab][1]} AND $scopeSql
          ORDER BY d.name, e.first_name, e.last_name",
        $params
    );
}
$tabCount = static fn (string $key): int => match ($key) {
    'goals' => $counts['Goal setting'] ?? 0,
    'self' => $counts['Self-review'] ?? 0,
    'rate' => ($counts['Manager review'] ?? 0) + ($counts['Returned'] ?? 0),
    'hr' => $counts['Submitted'] ?? 0,
    'done' => $counts['Approved'] ?? 0,
    default => array_sum($counts),
};
$attendance = $appraisal && $appraisal['attendance_summary'] ? json_decode((string) $appraisal['attendance_summary'], true) : null;
$weightUsed = $appraisal ? array_sum(array_column($appraisal['goals'], 'weight')) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Performance appraisals'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Performance Appraisals', 'performance'); ?>

<?php if ($appraisal): ?>
<div class="hr-split">
<section class="hr-card">
  <div class="hr-card-title"><span><?= hr_e($employee['full_name']) ?> · <?= hr_e($appraisal['cycle_name']) ?> <?= hr_badge($appraisal['status']) ?></span><a class="hr-link" style="font-size:13px" href="<?= hr_e(hr_self(['cycle' => $appraisal['cycle_id'], 'tab' => $tab])) ?>">← List</a></div>
  <dl class="hr-kv">
    <dt>Position</dt><dd><?= hr_e($employee['position_title']) ?> · <?= hr_e($employee['department_name']) ?></dd>
    <dt>Period</dt><dd><?= hr_date($appraisal['period_start']) ?> – <?= hr_date($appraisal['period_end']) ?> · due <?= hr_date($appraisal['due_date']) ?><?= $cycleOpen ? '' : ' · ' . hr_badge('Closed') ?></dd>
    <?php if ($appraisal['final_score'] !== null): ?><dt>Final score</dt><dd><strong><?= number_format((float) $appraisal['final_score'], 2) ?> / 5</strong> · <?= hr_e($appraisal['overall_rating']) ?></dd><?php endif; ?>
    <?php if ($appraisal['acknowledged_at']): ?><dt>Acknowledged</dt><dd><?= hr_datetime($appraisal['acknowledged_at']) ?><?= $appraisal['employee_remarks'] ? ' · “' . hr_e($appraisal['employee_remarks']) . '”' : '' ?></dd><?php endif; ?>
  </dl>
  <?php if ($appraisal['status'] === 'Returned' && $appraisal['return_note']): ?>
    <div class="hr-alert hr-alert-warning">Returned by HR: <?= hr_e($appraisal['return_note']) ?></div>
  <?php endif; ?>

  <h3 class="hr-section-title">KPI goals <small class="hr-muted">(weights: <?= $weightUsed ?>% of 100%)</small></h3>
  <?php $rating = in_array($appraisal['status'], ['Manager review', 'Returned'], true) && $canReview && $cycleOpen; ?>
  <?php if ($rating): ?><form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="a" value="<?= hr_e($appraisal['appraisal_id']) ?>"><input type="hidden" name="action" value="submit_review"><?php endif; ?>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Goal / KPI</th><th>Weight</th><th>Self</th><th>Manager</th><?= $appraisal['status'] === 'Goal setting' && $canReview && $cycleOpen ? '<th></th>' : '' ?></tr></thead><tbody>
  <?php foreach ($appraisal['goals'] as $g): ?>
    <tr>
      <td data-label="Goal"><?= hr_e($g['title']) ?><?php if ($g['measure']): ?><br><small class="hr-muted"><?= hr_e($g['measure']) ?></small><?php endif; ?></td>
      <td data-label="Weight"><?= (int) $g['weight'] ?>%</td>
      <td data-label="Self"><?= $g['self_score'] !== null ? (int) $g['self_score'] . '/5' : '—' ?></td>
      <td data-label="Manager">
        <?php if ($rating): ?>
          <select name="score[<?= hr_e($g['goal_id']) ?>]" required aria-label="Manager score for <?= hr_e($g['title']) ?>"><?= hr_options_map(HR1_APPRAISAL_SCORES, $g['manager_score'], true) ?></select>
        <?php else: ?>
          <?= $g['manager_score'] !== null ? (int) $g['manager_score'] . '/5' : '—' ?>
        <?php endif; ?>
      </td>
      <?php if ($appraisal['status'] === 'Goal setting' && $canReview && $cycleOpen): ?>
        <td data-label=""><button class="ui-action" data-ui-action="delete" form="del-<?= hr_e($g['goal_id']) ?>">Remove</button></td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  <?php if (!$appraisal['goals']) {
      echo hr_empty(4, 'No goals yet.');
  } ?>
  </tbody></table></div>
  <?php if ($appraisal['self_comments']): ?><p style="margin-top:10px"><strong>Employee's self-review:</strong> <?= nl2br(hr_e($appraisal['self_comments'])) ?></p><?php endif; ?>

  <?php if ($rating): ?>
      <h3 class="hr-section-title">Your evaluation</h3>
      <label class="hr-field"><span>Strengths</span><textarea name="strengths" rows="3" required maxlength="3000"><?= hr_e($appraisal['strengths']) ?></textarea></label>
      <label class="hr-field"><span>Areas to improve</span><textarea name="improvements" rows="3" required maxlength="3000"><?= hr_e($appraisal['improvements']) ?></textarea></label>
      <label class="hr-field"><span>Recommendation</span><select name="recommendation" required><?= hr_options(HR1_APPRAISAL_RECOMMENDATIONS, $appraisal['recommendation'], true) ?></select></label>
      <p class="hr-muted" style="font-size:13px">The score is the weighted average of your goal ratings. HR3 attendance for the period is attached automatically when you submit.</p>
      <button class="ui-button ui-button-primary" type="submit">Submit to HR for approval</button>
    </form>
  <?php elseif ($appraisal['strengths']): ?>
    <h3 class="hr-section-title">Manager evaluation</h3>
    <dl class="hr-kv"><dt>Strengths</dt><dd><?= nl2br(hr_e($appraisal['strengths'])) ?></dd><dt>To improve</dt><dd><?= nl2br(hr_e($appraisal['improvements'])) ?></dd>
      <dt>Recommendation</dt><dd><?= hr_e($appraisal['recommendation']) ?></dd><dt>Submitted</dt><dd><?= hr_datetime($appraisal['submitted_at']) ?></dd></dl>
  <?php endif; ?>

  <?php if ($appraisal['status'] === 'Goal setting' && $canReview && $cycleOpen): ?>
    <?php foreach ($appraisal['goals'] as $g): ?>
      <form id="del-<?= hr_e($g['goal_id']) ?>" method="post" hidden><?= hr_csrf_field() ?><input type="hidden" name="a" value="<?= hr_e($appraisal['appraisal_id']) ?>"><input type="hidden" name="action" value="delete_goal"><input type="hidden" name="goal" value="<?= hr_e($g['goal_id']) ?>"></form>
    <?php endforeach; ?>
    <h3 class="hr-section-title">Add a goal</h3>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="a" value="<?= hr_e($appraisal['appraisal_id']) ?>"><input type="hidden" name="action" value="add_goal">
      <div class="hr-form-row">
        <label class="hr-field"><span>Goal</span><input name="title" required maxlength="150" placeholder="e.g. Upsell room upgrades"></label>
        <label class="hr-field"><span>KPI / target</span><input name="measure" maxlength="300" placeholder="e.g. 15 upgrades per month"></label>
        <label class="hr-field"><span>Weight %</span><input name="weight" type="number" min="5" max="<?= max(5, 100 - $weightUsed) ?>" step="5" value="<?= max(5, min(20, 100 - $weightUsed)) ?>" required></label>
      </div>
      <button class="ui-button ui-button-secondary" type="submit">Add goal</button>
    </form>
    <div class="hr-actions" style="margin-top:14px">
      <?php if (!$appraisal['goals']): ?>
        <form method="post"><?= hr_csrf_field() ?><input type="hidden" name="a" value="<?= hr_e($appraisal['appraisal_id']) ?>"><button class="ui-button ui-button-secondary" name="action" value="load_standard">Load standard hotel KPIs</button></form>
      <?php endif; ?>
      <form method="post"><?= hr_csrf_field() ?><input type="hidden" name="a" value="<?= hr_e($appraisal['appraisal_id']) ?>">
        <button class="ui-button ui-button-primary" name="action" value="send_self" <?= $weightUsed === 100 ? '' : 'disabled title="Weights must add up to 100%"' ?>>Send to employee for self-review</button></form>
    </div>
  <?php elseif ($appraisal['status'] === 'Goal setting' && $appraisal['employee_id'] === $me['employee_id']): ?>
    <p class="hr-muted" style="margin-top:12px">This is your own appraisal. Your manager sets your goals.</p>
  <?php endif; ?>

  <?php if ($appraisal['status'] === 'Submitted' && hr_can('performance.manage', hr_target($appraisal)) && $cycleOpen): ?>
    <?php if ($appraisal['reviewed_by'] === $me['user_id'] || $appraisal['employee_id'] === $me['employee_id']): ?>
      <p class="hr-muted" style="margin-top:14px">You rated this appraisal (or it is yours), so another HR approver must approve it.</p>
    <?php else: ?>
      <h3 class="hr-section-title">HR approval</h3>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="a" value="<?= hr_e($appraisal['appraisal_id']) ?>">
        <label class="hr-field"><span>Note to the manager (needed only when returning)</span><input name="return_note" maxlength="500"></label>
        <div class="hr-actions"><button class="ui-button ui-button-primary" name="action" value="approve">Approve</button>
          <button class="ui-button ui-button-secondary" name="action" value="return">Return to manager</button></div>
      </form>
    <?php endif; ?>
  <?php endif; ?>
</section>
<aside class="hr-card">
  <div class="hr-card-title">HR3 attendance in the period <?= $attendance ? '' : '(saved when the manager submits)' ?></div>
  <?php $attendance ??= hr1_attendance_summary($employee, $appraisal['period_start']); ?>
  <dl class="hr-kv">
    <?php foreach (['scheduled_days' => 'Scheduled days', 'days_present' => 'Days present', 'late_minutes' => 'Late minutes', 'undertime_hours' => 'Undertime hours', 'absences' => 'Absences', 'leave_days' => 'Approved leave days', 'anomalies' => 'Attendance exceptions'] as $key => $label): ?>
      <dt><?= $label ?></dt><dd><?= hr_e($attendance[$key] ?? 0) ?></dd>
    <?php endforeach; ?>
  </dl>
  <div class="hr-card-title" style="margin-top:16px">Rating scale</div>
  <ol class="hr-timeline">
    <li>4.50–5.00 Outstanding</li><li>3.50–4.49 Exceeds expectations</li><li>2.50–3.49 Meets expectations</li><li>1.50–2.49 Needs improvement</li><li>below 1.50 Unsatisfactory</li>
  </ol>
</aside>
</div>

<?php else: ?>
<div class="hr-split">
<section class="hr-card">
  <div class="hr-card-title">
    <span>Appraisals <small>Regular employees. New hires use <a class="hr-link" href="<?= hr_e(app_url('/performance/probation.php')) ?>">probation reviews</a>.</small></span>
    <?php if ($cycles): ?>
      <form method="get" class="hr-inline-form"><select name="cycle" onchange="this.form.submit()" aria-label="Appraisal cycle">
        <?= hr_options_map(array_combine(array_column($cycles, 'cycle_id'), array_map(fn ($c) => $c['name'] . ($c['status'] === 'Closed' ? ' (closed)' : ''), $cycles)), $cycle['cycle_id'] ?? null) ?>
      </select></form>
    <?php endif; ?>
  </div>
  <?php if (!$cycle): ?>
    <p class="hr-muted"><?= $isHr ? 'No appraisal cycle yet. Open one on the right.' : 'HR has not opened an appraisal cycle yet.' ?></p>
  <?php else: ?>
    <div class="hr-grid hr-grid-4" style="margin-bottom:12px">
      <div class="hr-stat"><div class="hr-stat-label">Employees</div><div class="hr-stat-value"><?= $stats['total'] ?></div><div class="hr-stat-note"><?= hr_e($cycle['cycle_type']) ?> · due <?= hr_date($cycle['due_date']) ?></div></div>
      <div class="hr-stat"><div class="hr-stat-label">Approved</div><div class="hr-stat-value"><?= $stats['approved'] ?></div><div class="hr-stat-note"><?= $stats['total'] ? round($stats['approved'] * 100 / $stats['total']) : 0 ?>% complete</div></div>
      <div class="hr-stat"><div class="hr-stat-label">Average score</div><div class="hr-stat-value"><?= $stats['avg'] !== null ? number_format((float) $stats['avg'], 2) : '—' ?></div><div class="hr-stat-note"><?= hr_e(hr1_rating_label($stats['avg'] !== null ? (float) $stats['avg'] : null)) ?></div></div>
      <div class="hr-stat"><div class="hr-stat-label">For HR approval</div><div class="hr-stat-value"><?= $counts['Submitted'] ?? 0 ?></div><div class="hr-stat-note"><?= hr_badge($cycle['status']) ?></div></div>
    </div>
    <div class="hr-pills" style="margin-bottom:12px">
      <?php foreach ($tabs as $key => [$label]): ?>
        <a class="hr-pill<?= $tab === $key ? ' is-active' : '' ?>" href="<?= hr_e(hr_self(['cycle' => $cycle['cycle_id'], 'tab' => $key])) ?>"><?= $label ?> (<?= $tabCount($key) ?>)</a>
      <?php endforeach; ?>
    </div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Goals</th><th>Status</th><th>Score</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td data-label="Employee"><?= hr_e($r['name']) ?><?= $r['employee_id'] === $me['employee_id'] ? ' <small class="hr-muted">(you)</small>' : '' ?><br><small class="hr-muted"><?= hr_e($r['position_title']) ?> · <?= hr_e($r['department_name']) ?></small></td>
        <td data-label="Goals"><?= (int) $r['goal_count'] ?></td>
        <td data-label="Status"><?= hr_badge($r['status']) ?><?= $r['acknowledged_at'] ? ' ' . hr_badge('Acknowledged') : '' ?></td>
        <td data-label="Score"><?= $r['final_score'] !== null ? number_format((float) $r['final_score'], 2) . ' · ' . hr_e($r['overall_rating']) : '—' ?></td>
        <td data-label=""><a class="ui-action" href="<?= hr_e(hr_self(['a' => $r['appraisal_id'], 'tab' => $tab])) ?>">Open</a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows) {
        echo hr_empty(5, 'No appraisals in this list.');
    } ?>
    </tbody></table></div>
  <?php endif; ?>
</section>
<aside class="hr-card">
  <?php if ($isHr): ?>
    <div class="hr-card-title">Open a new cycle</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create_cycle">
      <label class="hr-field"><span>Name</span><input name="name" required maxlength="100" placeholder="<?= date('Y') ?> Annual Appraisal"></label>
      <label class="hr-field"><span>Type<?php if (hr_scope('performance.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=appraisal_cycle')) ?>">Manage types</a><?php endif; ?></span><select name="cycle_type"><?= hr_options(hr_configurable_type_values('appraisal_cycle'), 'Annual') ?></select></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Period start</span><input type="date" name="period_start" required value="<?= date('Y') ?>-01-01"></label>
        <label class="hr-field"><span>Period end</span><input type="date" name="period_end" required value="<?= date('Y') ?>-12-31"></label>
      </div>
      <label class="hr-field"><span>Due date</span><input type="date" name="due_date" required value="<?= date('Y-m-d', strtotime('+30 days')) ?>"></label>
      <p class="hr-muted" style="font-size:13px">Creates an appraisal for every active regular employee (not probationary).</p>
      <button class="ui-button ui-button-primary" type="submit">Open cycle</button>
    </form>
    <?php if ($cycle && $cycle['status'] === 'Open'): ?>
      <form method="post" style="margin-top:10px" onsubmit="return confirm('Close this cycle? Unfinished appraisals will be locked.')"><?= hr_csrf_field() ?><input type="hidden" name="action" value="close_cycle"><input type="hidden" name="cycle" value="<?= hr_e($cycle['cycle_id']) ?>">
        <button class="ui-button ui-button-secondary" type="submit">Close <?= hr_e($cycle['name']) ?></button></form>
    <?php endif; ?>
  <?php endif; ?>
  <?php if ($stats['ratings']): ?>
    <div class="hr-card-title" style="margin-top:16px">Rating distribution</div>
    <dl class="hr-kv">
      <?php foreach (['Outstanding', 'Exceeds expectations', 'Meets expectations', 'Needs improvement', 'Unsatisfactory'] as $label): ?>
        <dt><?= $label ?></dt><dd><?= (int) ($stats['ratings'][$label] ?? 0) ?></dd>
      <?php endforeach; ?>
    </dl>
  <?php endif; ?>
  <div class="hr-card-title" style="margin-top:16px">How appraisals work</div>
  <ol class="hr-timeline">
    <li>HR opens a cycle for all regular employees.</li>
    <li>The manager sets KPI goals (weights = 100%).</li>
    <li>The employee rates themself in Self-Service.</li>
    <li>The manager rates each goal. HR3 attendance is attached.</li>
    <li>HR approves (not the person who rated). The employee acknowledges the result.</li>
  </ol>
</aside>
</div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
