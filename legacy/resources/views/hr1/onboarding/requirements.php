<?php
/**
 * hr1/onboarding/requirements.php, drawn by app/Http/Controllers/Hr1/Onboarding/RequirementsController.php.
 *
 * Values from the controller: $counts, $docs, $status.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Requirements'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Onboarding', 'onboarding'); ?>

<section class="hr-card">
  <div class="hr-card-title">Pre-employment requirements <small>Applicants upload these after accepting an offer</small></div>
  <div class="hr-pills" style="margin-bottom:12px">
    <?php foreach (['Submitted' => 'To review', 'Pending' => 'Not uploaded', 'Rejected' => 'Rejected', 'Verified' => 'Verified', 'Waived' => 'Waived'] as $value => $label): ?>
      <a class="hr-pill<?= $status === $value ? ' is-active' : '' ?>" href="<?= hr_e(hr_self(['status' => $value])) ?>"><?= $label ?><span class="hr-count"><?= (int) ($counts[$value] ?? 0) ?></span></a>
    <?php endforeach; ?>
  </div>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Applicant</th><th>Requirement</th><th>ID number</th><th>File</th><th>Updated</th><th>Review</th></tr></thead><tbody>
  <?php foreach ($docs as $doc): ?>
    <tr>
      <td data-label="Applicant"><a class="hr-link" href="<?= hr_e(app_url('/hr1/applicants/application.php?id=' . rawurlencode($doc['application_id']))) ?>"><?= hr_e($doc['applicant']) ?></a><br><small class="hr-muted"><?= hr_e($doc['title']) ?> · <?= hr_e($doc['reference_no']) ?></small></td>
      <td data-label="Requirement"><?= hr_e(CAREERS_REQUIRED_DOCS[$doc['doc_type']] ?? $doc['doc_type']) ?></td>
      <td data-label="ID number"><?= hr_e(hr_decrypt($doc['id_number']) ?: '—') ?></td>
      <td data-label="File"><?= $doc['file_path'] ? '<a class="hr-link" target="_blank" rel="noopener" data-native-navigation href="' . hr_e(app_url('/hr1/applicants/file.php?document=' . rawurlencode($doc['document_id']))) . '">Open</a>' : '—' ?></td>
      <td data-label="Updated"><?= hr_datetime($doc['updated_at']) ?></td>
      <td data-label="Review"><?php if (!in_array($doc['status'], ['Verified', 'Waived'], true) && $doc['stage'] !== 'Hired'): ?>
        <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="document_id" value="<?= hr_e($doc['document_id']) ?>">
          <input class="hr-input" name="remarks" placeholder="Remarks" maxlength="255">
          <?php if ($doc['file_path']): ?><button class="ui-action ui-action-approve" name="decision" value="verify">Verify</button><button class="ui-action ui-action-reject" name="decision" value="reject">Reject</button><?php endif; ?>
          <button class="ui-action" name="decision" value="waive">Waive</button></form>
      <?php else: ?><?= hr_badge($doc['status']) ?><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$docs) {
      echo hr_empty(6, 'Nothing here.');
  } ?>
  </tbody></table></div>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
