<?php
/**
 * hr1/recruitment/postings.php, drawn by app/Http/Controllers/Hr1/Recruitment/PostingsController.php.
 *
 * Values from the controller: $approved, $editing, $postings, $prefill, $requisitionId.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Job postings'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Recruitment', 'recruitment'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Job postings <small>Step 2: published postings appear on the public careers page</small></div>
    <div class="ui-table-scroll"><table class="ui-table">
      <thead><tr><th>Job</th><th>Open dates</th><th>Applicants</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($postings as $p): ?>
        <tr>
          <td data-label="Job"><strong><?= hr_e($p['title']) ?></strong><br><small class="hr-muted"><?= hr_e($p['department_name']) ?> · <?= (int) $p['slots'] ?> slot(s)</small></td>
          <td data-label="Open"><?= hr_date($p['opens_at']) ?> – <?= $p['closes_at'] ? hr_date($p['closes_at']) : 'no end' ?></td>
          <td data-label="Applicants"><a class="hr-link" href="<?= hr_e(app_url('/hr1/applicants/pipeline.php?posting=' . rawurlencode($p['posting_id']))) ?>"><?= (int) $p['applicants'] ?> applied</a><?= $p['hired'] ? ' · ' . (int) $p['hired'] . ' hired' : '' ?></td>
          <td data-label="Status"><?= hr_badge($p['status']) ?></td>
          <td data-label="Actions"><div class="hr-actions">
            <a class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" aria-label="Edit" title="Edit" href="<?= hr_e(hr_self(['edit' => $p['posting_id']])) ?>"></a>
            <?php if ($p['status'] === 'Published'): ?>
              <a class="ui-action" href="<?= hr_e(app_url('/careers/index.php?id=' . rawurlencode($p['posting_id']))) ?>" target="_blank" rel="noopener">View</a>
            <?php endif; ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="posting_id" value="<?= hr_e($p['posting_id']) ?>">
              <?php if (in_array($p['status'], ['Draft', 'Closed'], true)): ?><button class="ui-action ui-action-approve" name="action" value="publish">Publish</button><?php endif; ?>
              <?php if ($p['status'] === 'Published'): ?><button class="ui-action ui-action-reject" name="action" value="close">Close</button><?php endif; ?>
            </form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$postings) {
          echo hr_empty(5, 'No job postings yet. Create one from an approved manpower request.');
      } ?>
      </tbody>
    </table></div>
  </section>

  <section class="hr-card">
    <div class="hr-card-title"><?= $editing ? 'Edit job posting' : 'New job posting' ?></div>
    <?php if (!$approved): ?>
      <p class="hr-muted">No approved manpower requests yet. <a class="hr-link" href="<?= hr_e(app_url('/hr1/recruitment/requisitions.php')) ?>">Requisitions</a></p>
    <?php else: ?>
    <form method="post" class="hr-form">
      <?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="posting_id" value="<?= hr_e($editing['posting_id'] ?? '') ?>">
      <label class="hr-field"><span>Approved manpower request</span>
        <select name="requisition_id" required <?= $editing ? 'disabled' : '' ?>>
          <option value="">Select…</option>
          <?php foreach ($approved as $row): ?>
            <option value="<?= hr_e($row['requisition_id']) ?>" <?= $row['requisition_id'] === $requisitionId ? 'selected' : '' ?>>
              <?= hr_e($row['title'] . ' · ' . $row['department_name'] . ' · ' . $row['slots'] . ' slot(s)' . ($row['posting_count'] ? ' · already posted' : '')) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if ($editing): ?><input type="hidden" name="requisition_id" value="<?= hr_e($editing['requisition_id']) ?>"><?php endif; ?>
      </label>
      <label class="hr-field"><span>Job title</span><input name="title" required maxlength="128" value="<?= hr_e($editing['title'] ?? $prefill['title'] ?? '') ?>"></label>
      <label class="hr-field"><span>Description</span><textarea name="description" rows="4" required><?= hr_e($editing['description'] ?? '') ?></textarea></label>
      <label class="hr-field"><span>Qualifications</span><textarea name="qualifications" rows="4" required placeholder="- One per line"><?= hr_e($editing['qualifications'] ?? '') ?></textarea></label>
      <label class="hr-field"><span>Screening questions</span>
        <textarea name="screening_questions" rows="4" placeholder="Do you have a health card? | yes/no | Yes&#10;Expected salary"><?= hr_e(postings_questions_text($editing['screening_questions'] ?? null)) ?></textarea>
        <small>One per line. Add <code>| yes/no</code> for a Yes/No question, and <code>| Yes</code> (or <code>| No</code>) to flag applicants who answer differently.</small></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Opens</span><input type="date" name="opens_at" value="<?= hr_e($editing['opens_at'] ?? date('Y-m-d')) ?>" required></label>
        <label class="hr-field"><span>Closes</span><input type="date" name="closes_at" value="<?= hr_e($editing['closes_at'] ?? date('Y-m-d', strtotime('+30 days'))) ?>"></label>
      </div>
      <label class="hr-field"><span>Work location</span><input name="location" maxlength="128" value="<?= hr_e($editing['location'] ?? '') ?>"></label>
      <label class="hr-check"><input type="checkbox" name="show_salary" value="1" <?= !empty($editing['show_salary']) ? 'checked' : '' ?>> Show the salary range on the careers page</label>
      <div class="hr-actions">
        <?php if ($editing): ?>
          <button class="ui-button ui-button-primary" type="submit">Save changes</button>
          <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>">Cancel</a>
        <?php else: ?>
          <button class="ui-button ui-button-primary" type="submit" name="publish" value="1">Publish now</button>
          <button class="ui-button ui-button-secondary" type="submit" name="publish" value="0">Save as draft</button>
        <?php endif; ?>
      </div>
    </form>
    <?php endif; ?>
  </section>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
