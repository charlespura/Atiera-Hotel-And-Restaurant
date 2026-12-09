<?php
/**
 * hr1/performance/my-appraisal.php, drawn by app/Http/Controllers/Hr1/Performance/MyAppraisalController.php.
 *
 * Values from the controller: $appraisal, $approved, $mine, $open.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('My appraisal'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('My Appraisal', 'performance'); ?>

<div class="hr-split">
<section class="hr-card">
<?php if (!$appraisal): ?>
  <div class="hr-card-title">My appraisal</div>
  <p class="hr-muted">You have no appraisal yet. HR opens appraisal cycles for regular employees; new hires get probation reviews instead.</p>
<?php else: ?>
  <div class="hr-card-title"><span><?= hr_e($appraisal['cycle_name']) ?> <?= hr_badge($appraisal['status']) ?></span></div>
  <dl class="hr-kv">
    <dt>Period</dt><dd><?= hr_date($appraisal['period_start']) ?> – <?= hr_date($appraisal['period_end']) ?> · due <?= hr_date($appraisal['due_date']) ?></dd>
    <?php if ($approved): ?><dt>Final score</dt><dd><strong><?= number_format((float) $appraisal['final_score'], 2) ?> / 5</strong> · <?= hr_e($appraisal['overall_rating']) ?></dd><?php endif; ?>
  </dl>
  <?php if ($appraisal['status'] === 'Goal setting'): ?>
    <div class="hr-alert hr-alert-info">Your manager is still setting your goals. You will get a notification when your self-review opens.</div>
  <?php elseif (in_array($appraisal['status'], ['Manager review', 'Returned', 'Submitted'], true)): ?>
    <div class="hr-alert hr-alert-info">Your self-review is done. Your manager and HR are finishing the evaluation; the result shows here once approved.</div>
  <?php endif; ?>

  <?php $selfOpen = $appraisal['status'] === 'Self-review' && $open; ?>
  <?php if ($selfOpen): ?><form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="a" value="<?= hr_e($appraisal['appraisal_id']) ?>"><input type="hidden" name="action" value="self_review"><?php endif; ?>
  <h3 class="hr-section-title">My goals</h3>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Goal / KPI</th><th>Weight</th><th>My rating</th><?= $approved ? '<th>Manager</th>' : '' ?></tr></thead><tbody>
  <?php foreach ($appraisal['goals'] as $g): ?>
    <tr>
      <td data-label="Goal"><?= hr_e($g['title']) ?><?php if ($g['measure']): ?><br><small class="hr-muted"><?= hr_e($g['measure']) ?></small><?php endif; ?></td>
      <td data-label="Weight"><?= (int) $g['weight'] ?>%</td>
      <td data-label="My rating">
        <?php if ($selfOpen): ?>
          <select name="score[<?= hr_e($g['goal_id']) ?>]" required aria-label="My rating for <?= hr_e($g['title']) ?>"><?= hr_options_map(HR1_APPRAISAL_SCORES, $g['self_score'], true) ?></select>
        <?php else: ?>
          <?= $g['self_score'] !== null ? (int) $g['self_score'] . '/5' : '—' ?>
        <?php endif; ?>
      </td>
      <?php if ($approved): ?><td data-label="Manager"><?= $g['manager_score'] !== null ? (int) $g['manager_score'] . '/5' : '—' ?></td><?php endif; ?>
    </tr>
  <?php endforeach; ?>
  <?php if (!$appraisal['goals']) {
      echo hr_empty(3, 'No goals yet.');
  } ?>
  </tbody></table></div>
  <?php if ($selfOpen): ?>
      <label class="hr-field" style="margin-top:12px"><span>My comments (achievements, challenges, support I need)</span><textarea name="self_comments" rows="4" required maxlength="3000"></textarea></label>
      <button class="ui-button ui-button-primary" type="submit">Send self-review to my manager</button>
    </form>
  <?php elseif ($appraisal['self_comments']): ?>
    <p style="margin-top:10px"><strong>My comments:</strong> <?= nl2br(hr_e($appraisal['self_comments'])) ?></p>
  <?php endif; ?>

  <?php if ($approved): ?>
    <h3 class="hr-section-title">Manager evaluation</h3>
    <dl class="hr-kv"><dt>Strengths</dt><dd><?= nl2br(hr_e($appraisal['strengths'])) ?></dd><dt>To improve</dt><dd><?= nl2br(hr_e($appraisal['improvements'])) ?></dd>
      <dt>Recommendation</dt><dd><?= hr_e($appraisal['recommendation']) ?></dd><dt>Approved</dt><dd><?= hr_datetime($appraisal['approved_at']) ?></dd></dl>
    <?php if ($appraisal['acknowledged_at']): ?>
      <p class="hr-muted">You acknowledged this on <?= hr_datetime($appraisal['acknowledged_at']) ?>.</p>
    <?php else: ?>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="a" value="<?= hr_e($appraisal['appraisal_id']) ?>"><input type="hidden" name="action" value="acknowledge">
        <label class="hr-field"><span>Remarks (optional)</span><input name="employee_remarks" maxlength="1000"></label>
        <button class="ui-button ui-button-primary" type="submit">I have read my appraisal</button>
      </form>
    <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>
</section>
<aside class="hr-card">
  <div class="hr-card-title">My appraisals</div>
  <?php foreach ($mine as $m): ?>
    <p><a class="hr-link" href="<?= hr_e(hr_self(['a' => $m['appraisal_id']])) ?>"><?= hr_e($m['cycle_name']) ?></a> <?= hr_badge($m['status']) ?>
      <?= $m['status'] === 'Approved' ? '<br><small class="hr-muted">' . number_format((float) $m['final_score'], 2) . ' · ' . hr_e($m['overall_rating']) . '</small>' : '' ?></p>
  <?php endforeach; ?>
  <?php if (!$mine): ?><p class="hr-muted">None yet.</p><?php endif; ?>
</aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
