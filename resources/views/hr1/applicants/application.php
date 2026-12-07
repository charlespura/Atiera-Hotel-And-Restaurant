<?php
/**
 * hr1/applicants/application.php, drawn by app/Http/Controllers/Hr1/Applicants/ApplicationController.php.
 *
 * Values from the controller: $activeOffer, $answers, $app, $appId, $closed, $contracts, $docs, $docsDone, $employeeName, $history, $interviews, $isPanelOnly, $me, $offerAccepted, $offers, $panelByInterview, $target.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($app['first_name'] . ' ' . $app['last_name']); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Applicants', 'applicants'); ?>

<p><a class="hr-link" href="<?= hr_e(app_url('/hr1/applicants/pipeline.php?posting=' . rawurlencode($app['posting_id']))) ?>">← Pipeline</a></p>

<div class="hr-split">
<div>
  <section class="hr-card">
    <div class="hr-card-title"><span><?= hr_e($app['first_name'] . ' ' . ($app['middle_name'] ? $app['middle_name'] . ' ' : '') . $app['last_name']) ?> <?= hr_badge($app['stage']) ?></span>
      <a class="ui-action" href="<?= hr_e(app_url('/hr1/applicants/file.php?application=' . rawurlencode($appId))) ?>" target="_blank" rel="noopener" data-native-navigation>Open resume</a><?php if (!empty($app['cover_letter_path'])): ?>
      <a class="ui-action" href="<?= hr_e(app_url('/hr1/applicants/file.php?application=' . rawurlencode($appId) . '&file=cover')) ?>" target="_blank" rel="noopener" data-native-navigation>Open cover letter</a><?php endif; ?></div>
    <dl class="hr-kv">
      <dt>Reference</dt><dd><?= hr_e($app['reference_no']) ?></dd>
      <dt>Job</dt><dd><?= hr_e($app['posting_title']) ?> · <?= hr_e($app['department_name']) ?></dd>
      <dt>Applied</dt><dd><?= hr_datetime($app['created_at']) ?></dd>
      <?php if (!$isPanelOnly): ?>
        <dt>Email</dt><dd><?= hr_e($app['email']) ?></dd>
        <dt>Mobile</dt><dd><?= hr_e($app['phone'] ?: '—') ?></dd>
        <dt>Birth date</dt><dd><?= hr_date($app['dob']) ?> · <?= hr_e($app['gender'] ?: '—') ?></dd>
        <dt>Address</dt><dd><?= hr_e($app['address'] ?: '—') ?></dd>
      <?php endif; ?>
      <?php if ($app['assessment_score'] !== null): ?><dt>Assessment</dt><dd><?= hr_e($app['assessment_score']) ?></dd><?php endif; ?>
      <?php if ($employeeName): ?><dt>Employee</dt><dd><strong><?= hr_e($employeeName) ?></strong></dd><?php endif; ?>
    </dl>
    <?php if (!empty($answers['answers'])): ?>
      <h3 class="hr-section-title">Screening answers</h3>
      <dl class="hr-kv">
        <?php foreach ($answers['answers'] as $question => $answer): $flag = in_array($question, $answers['knockout_flags'] ?? [], true); ?>
          <dt><?= hr_e($question) ?></dt><dd><?= hr_e($answer) ?> <?= $flag ? hr_badge('Reject') . ' <small class="hr-muted">knock-out answer</small>' : '' ?></dd>
        <?php endforeach; ?>
      </dl>
    <?php endif; ?>
    <?php if ($app['cover_letter']): ?>
      <h3 class="hr-section-title">Cover letter</h3><div class="careers-prose"><?= hr_e($app['cover_letter']) ?></div>
    <?php endif; ?>
  </section>

  <section class="hr-card">
    <div class="hr-card-title">Interviews <a class="hr-link" href="<?= hr_e(app_url('/hr1/applicants/interviews.php')) ?>" style="font-size:13px">Scorecards →</a></div>
    <div class="ui-table-scroll"><table class="ui-table">
      <thead><tr><th>Round</th><th>When</th><th>Panel and scores</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($interviews as $interview): ?>
        <tr>
          <td data-label="Round"><?= hr_e($interview['round']) ?><br><small class="hr-muted"><?= hr_e($interview['mode']) ?><?= $interview['location_or_link'] ? ' · ' . hr_e($interview['location_or_link']) : '' ?></small></td>
          <td data-label="When"><?= hr_datetime($interview['scheduled_at']) ?></td>
          <td data-label="Panel"><?php foreach ($panelByInterview[$interview['interview_id']] ?? [] as $member): ?>
              <div><?= hr_e($member['name']) ?>: <?= $member['submitted_at'] ? hr_e($member['score']) . '/5 ' . hr_badge($member['recommendation']) : '<span class="hr-muted">no score yet</span>' ?>
              <?php if ($member['comments'] && !$isPanelOnly): ?><br><small class="hr-muted"><?= hr_e($member['comments']) ?></small><?php endif; ?></div>
            <?php endforeach; ?></td>
          <td data-label="Status"><?= hr_badge($interview['status']) ?>
            <?php if (!$closed && hr_can('recruitment.interview.schedule', $target)): ?>
              <form method="post" class="hr-inline-form" style="margin-top:6px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="interview_status"><input type="hidden" name="id" value="<?= hr_e($appId) ?>"><input type="hidden" name="interview_id" value="<?= hr_e($interview['interview_id']) ?>">
                <select class="hr-input" name="status"><?= hr_options(['Scheduled', 'Done', 'No-show', 'Cancelled'], $interview['status']) ?></select><button class="ui-action">Save</button></form>
            <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$interviews) {
          echo hr_empty(4, 'No interviews yet.');
      } ?>
      </tbody></table></div>

    <?php if (!$closed && hr_can('recruitment.interview.schedule', $target)): ?>
      <h3 class="hr-section-title">Schedule an interview</h3>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="schedule_interview"><input type="hidden" name="id" value="<?= hr_e($appId) ?>">
        <div class="hr-form-row">
          <label class="hr-field"><span>Round</span><select name="round"><?= hr_options(['Initial', 'Technical', 'Final']) ?></select></label>
          <label class="hr-field"><span>Date and time</span><input type="datetime-local" name="scheduled_at" required min="<?= date('Y-m-d\TH:i') ?>"></label>
          <label class="hr-field"><span>Mode</span><select name="mode"><?= hr_options(['Onsite', 'Online', 'Phone']) ?></select></label>
        </div>
        <label class="hr-field"><span>Location or meeting link</span><input name="location" maxlength="255" placeholder="HR office, 2nd floor"></label>
        <label class="hr-field"><span>Panel (hold Ctrl/Cmd to pick several)</span>
          <select name="panel[]" multiple size="6" required><?= str_replace('<option value="">Select employee…</option>', '', hr_employee_options()) ?></select></label>
        <button class="ui-button ui-button-primary" type="submit">Schedule</button>
      </form>
    <?php endif; ?>
  </section>

  <section class="hr-card">
    <div class="hr-card-title">Job offer</div>
    <?php foreach ($offers as $offer): ?>
      <div class="hr-card" style="padding:14px;margin-bottom:10px">
        <div class="hr-actions" style="justify-content:space-between"><strong><?= hr_e($offer['position_title']) ?> · <?= hr_money($offer['salary_amount']) ?>/month</strong><?= hr_badge($offer['status']) ?></div>
        <small class="hr-muted"><?= hr_e($offer['contract_name']) ?> · start <?= hr_date($offer['start_date']) ?> · answer by <?= hr_date($offer['expires_at']) ?> · prepared <?= hr_date($offer['created_at']) ?></small>
        <?php if ($offer['notes']): ?><p class="hr-muted" style="margin:6px 0 0"><?= hr_e($offer['notes']) ?></p><?php endif; ?>
        <?php if (!$closed && $offer['status'] === 'Pending Approval'): ?>
          <div class="hr-actions" style="margin-top:10px">
            <?php if (hr_can('recruitment.offer.approve', $target) && $offer['created_by'] !== $me['user_id']): ?>
              <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($appId) ?>"><input type="hidden" name="offer_id" value="<?= hr_e($offer['offer_id']) ?>">
                <input class="hr-input" name="note" placeholder="Reason if rejecting" maxlength="300">
                <button class="ui-action ui-action-approve" name="action" value="approve_offer">Approve and send</button>
                <button class="ui-action ui-action-reject" name="action" value="reject_offer">Reject</button></form>
            <?php else: ?><span class="hr-muted">Waiting for approval by a manager or HR admin other than the person who prepared it.</span><?php endif; ?>
          </div>
        <?php endif; ?>
        <?php if (!$closed && in_array($offer['status'], ['Pending Approval', 'Sent'], true) && hr_can('recruitment.offer.create', $target)): ?>
          <form method="post" class="hr-inline-form" style="margin-top:8px"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($appId) ?>"><input type="hidden" name="offer_id" value="<?= hr_e($offer['offer_id']) ?>">
            <button data-ui-confirm="Withdraw this offer?" data-ui-confirm-message="The applicant will no longer see or be able to accept this offer." data-ui-confirm-accept="Withdraw offer" class="ui-action" name="action" value="withdraw_offer">Withdraw offer</button></form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php if (!$offers): ?><p class="hr-muted">No offer yet.</p><?php endif; ?>

    <?php if (!$closed && !$activeOffer && hr_can('recruitment.offer.create', $target)): ?>
      <h3 class="hr-section-title">Prepare an offer</h3>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create_offer"><input type="hidden" name="id" value="<?= hr_e($appId) ?>">
        <div class="hr-form-row">
          <label class="hr-field"><span>Position</span><select name="position_id" required><?= hr_position_options($app['requisition_position_id']) ?></select></label>
          <label class="hr-field"><span>Employment type<?php if (hr_scope('employee.edit') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/employee/contract-type.php')) ?>">Manage types</a><?php endif; ?></span><select name="contract_type_id" required><?= hr_options_map(array_column($contracts, 'name', 'contract_type_id'), $app['requisition_contract_type_id'] ?: hr_probationary_contract_type_id(), true) ?></select></label>
        </div>
        <div class="hr-form-row">
          <label class="hr-field"><span>Monthly salary (PHP)</span><input type="number" name="salary_amount" min="1" step="0.01" required value="<?= hr_e($app['salary_min']) ?>">
            <?php if ($app['salary_min']): ?><small>Approved range <?= hr_money($app['salary_min']) ?> – <?= hr_money($app['salary_max']) ?></small><?php endif; ?></label>
          <label class="hr-field"><span>Start date</span><input type="date" name="start_date" required value="<?= date('Y-m-d', strtotime('+14 days')) ?>"></label>
          <label class="hr-field"><span>Answer by</span><input type="date" name="expires_at" required value="<?= date('Y-m-d', strtotime('+7 days')) ?>"></label>
        </div>
        <label class="hr-field"><span>Notes for the applicant</span><textarea name="notes" rows="2" maxlength="1000"></textarea></label>
        <button class="ui-button ui-button-primary" type="submit">Create offer (needs approval)</button>
      </form>
    <?php endif; ?>
  </section>

  <?php if ($docs): ?>
  <section class="hr-card">
    <div class="hr-card-title">Pre-employment requirements <small>Step 8</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Requirement</th><th>ID number</th><th>File</th><th>Status</th><th>Review</th></tr></thead><tbody>
    <?php foreach (CAREERS_REQUIRED_DOCS as $type => $label): $doc = $docs[$type] ?? null;
        if (!$doc) {
            continue;
        } ?>
      <tr>
        <td data-label="Requirement"><?= hr_e($label) ?></td>
        <td data-label="ID number"><?= hr_e(hr_decrypt($doc['id_number']) ?: '—') ?></td>
        <td data-label="File"><?= $doc['file_path'] && hr_can('onboarding.document.verify') ? '<a class="hr-link" target="_blank" rel="noopener" data-native-navigation href="' . hr_e(app_url('/hr1/applicants/file.php?document=' . rawurlencode($doc['document_id']))) . '">Open</a>' : '—' ?></td>
        <td data-label="Status"><?= hr_badge($doc['status']) ?><?= $doc['remarks'] ? '<br><small class="hr-muted">' . hr_e($doc['remarks']) . '</small>' : '' ?></td>
        <td data-label="Review">
          <?php if (hr_can('onboarding.document.verify') && $app['stage'] !== 'Hired' && !in_array($doc['status'], ['Verified', 'Waived'], true)): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="review_doc"><input type="hidden" name="id" value="<?= hr_e($appId) ?>"><input type="hidden" name="document_id" value="<?= hr_e($doc['document_id']) ?>">
              <input class="hr-input" name="remarks" placeholder="Remarks" maxlength="255">
              <?php if ($doc['file_path']): ?><button class="ui-action ui-action-approve" name="decision" value="verify">Verify</button><button class="ui-action ui-action-reject" name="decision" value="reject">Reject</button><?php endif; ?>
              <button class="ui-action" name="decision" value="waive" title="Allow the hire without this document (submit later)">Waive</button>
            </form>
          <?php else: ?>—<?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </section>
  <?php endif; ?>
</div>

<aside>
  <?php if (!$closed && hr_can('recruitment.hire', $target)): ?>
  <section class="hr-card">
    <div class="hr-card-title">Hire <small>Step 9: hands off to HR3</small></div>
    <ul class="hr-timeline">
      <li><?= $offerAccepted ? '✅' : '⬜' ?> Offer accepted by the applicant</li>
      <li><?= $docsDone ? '✅' : '⬜' ?> Every requirement verified or waived</li>
    </ul>
    <p class="hr-muted">Creates the employee record, a staff login (Employee role), HR3 leave balances, government IDs, the 201 file, onboarding tasks and probation reviews, all in one step.</p>
    <form method="post"><?= hr_csrf_field() ?><input type="hidden" name="action" value="hire"><input type="hidden" name="id" value="<?= hr_e($appId) ?>">
      <button data-ui-confirm="Hire this applicant now?" data-ui-confirm-message="This creates the employee record, staff login, HR3 leave balances, onboarding tasks and probation reviews." data-ui-confirm-accept="Hire" data-ui-confirm-tone="primary" class="ui-button ui-button-primary" type="submit" <?= $offerAccepted && $docsDone ? '' : 'disabled' ?>>Hire applicant</button></form>
  </section>
  <?php endif; ?>

  <?php if (!$closed && hr_can('recruitment.application.move', $target)): ?>
  <section class="hr-card">
    <div class="hr-card-title">Move stage</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="move"><input type="hidden" name="id" value="<?= hr_e($appId) ?>">
      <label class="hr-field"><span>New stage</span><select name="stage"><?= hr_options(HR1_MOVABLE_STAGES, $app['stage']) ?></select></label>
      <label class="hr-field"><span>Assessment score (optional)</span><input type="number" name="assessment_score" min="0" max="100" step="0.01"></label>
      <label class="hr-field"><span>Note</span><textarea name="note" rows="2" maxlength="1000"></textarea></label>
      <button class="ui-button ui-button-secondary" type="submit">Save</button>
    </form>
  </section>
  <?php endif; ?>

  <section class="hr-card">
    <div class="hr-card-title">History</div>
    <ol class="hr-timeline">
      <?php foreach ($history as $step): ?>
        <li><strong><?= hr_e($step['to_stage']) ?></strong><?= $step['note'] ? ' · ' . hr_e($step['note']) : '' ?>
          <time><?= hr_datetime($step['changed_at']) ?> · <?= hr_e($step['username'] ?? 'applicant') ?></time></li>
      <?php endforeach; ?>
    </ol>
  </section>
</aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
