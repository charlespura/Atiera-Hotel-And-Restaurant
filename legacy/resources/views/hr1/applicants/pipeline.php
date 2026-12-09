<?php
/**
 * hr1/applicants/pipeline.php, drawn by app/Http/Controllers/Hr1/Applicants/PipelineController.php.
 *
 * Values from the controller: $byStage, $postingId, $postings, $rows, $search, $showClosed.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Applicant pipeline'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Applicants', 'applicants'); ?>

<section class="hr-card">
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>Job posting</span><select name="posting">
      <option value="">All postings</option>
      <?php foreach ($postings as $p): ?><option value="<?= hr_e($p['posting_id']) ?>" <?= $p['posting_id'] === $postingId ? 'selected' : '' ?>><?= hr_e($p['title'] . ' (' . $p['status'] . ')') ?></option><?php endforeach; ?>
    </select></label>
    <label class="hr-field"><span>Search</span><input name="q" value="<?= hr_e($search) ?>" placeholder="Name, email or APP-…"></label>
    <label class="hr-check"><input type="checkbox" name="closed" value="1" <?= $showClosed ? 'checked' : '' ?>> Show hired / rejected / withdrawn</label>
    <button class="ui-button ui-button-primary" type="submit">Filter</button>
  </form>
  <?php if (hr_scope('recruitment.application.view') === 'own'): ?>
    <p class="hr-muted" style="margin-top:10px">You see the applicants whose interviews you are assigned to.</p>
  <?php endif; ?>
</section>

<section class="hr-card">
  <div class="hr-card-title">Pipeline <small><?= count($rows) ?> application(s) · steps 3–7: screen, interview, offer, hire</small></div>
  <div class="hr-board">
    <?php foreach ($byStage as $stage => $items): if (!$showClosed && in_array($stage, ['Hired', 'Rejected', 'Withdrawn'], true)) {
        continue;
    } ?>
      <div class="hr-column">
        <div class="hr-column-title"><span><?= hr_e($stage) ?></span><span><?= count($items) ?></span></div>
        <?php foreach ($items as $item): $flags = json_decode((string) $item['answers'], true)['knockout_flags'] ?? []; ?>
          <a class="hr-tile" href="<?= hr_e(app_url('/hr1/applicants/application.php?id=' . rawurlencode($item['application_id']))) ?>">
            <strong><?= hr_e($item['name']) ?></strong>
            <span><?= hr_e($item['title']) ?> · <?= hr_e($item['department_name']) ?></span>
            <span><?= hr_e($item['reference_no']) ?> · <?= hr_date($item['created_at']) ?><?= $flags ? ' · ⚠ knock-out answer' : '' ?></span>
          </a>
        <?php endforeach; ?>
        <?php if (!$items): ?><p class="hr-muted" style="margin:4px">Empty</p><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
