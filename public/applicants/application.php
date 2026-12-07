<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr1.php';
hr_require('recruitment.application.view');

$me = hr_me();
$app = hr1_application(hr_in('id'));
if (!$app) {
    hr_flash('warning', 'Application not found.');
    hr_redirect(app_url('/applicants/pipeline.php'));
}
$target = hr1_application_target($app);
hr_require('recruitment.application.view', $target);
$appId = $app['application_id'];
$self = hr_self(['id' => $appId]);
$closed = !in_array($app['stage'], HR1_OPEN_STAGES, true);

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    try {
        if ($closed && $action !== 'review_doc') {
            throw new RuntimeException('This application is closed (' . $app['stage'] . ').');
        }
        switch ($action) {
            case 'move':
                hr_require('recruitment.application.move', $target);
                $to = hr_in('stage');
                if (!in_array($to, HR1_MOVABLE_STAGES, true)) {
                    throw new RuntimeException('Offer and Hired are set by creating an offer and by hiring.');
                }
                hr_tx(function () use ($app, $to) {
                    if ($to === 'Assessment' && hr_in('assessment_score') !== '') {
                        hr_exec('UPDATE applications SET assessment_score = ? WHERE application_id = ?', [hr_num('assessment_score'), $app['application_id']]);
                    }
                    hr1_move_stage($app, $to, hr_in('note'));
                });
                hr_flash('success', "Moved to $to.");
                break;

            case 'schedule_interview':
                hr_require('recruitment.interview.schedule', $target);
                $when = DateTime::createFromFormat('Y-m-d\TH:i', hr_in('scheduled_at'));
                $panel = array_values(array_unique(array_filter((array) ($_POST['panel'] ?? []), 'is_string')));
                if (!$when) {
                    throw new RuntimeException('Choose the interview date and time.');
                }
                if (!$panel) {
                    throw new RuntimeException('Choose at least one interviewer.');
                }
                $interviewId = hr_uuid();
                hr_tx(function () use ($app, $interviewId, $when, $panel, $me) {
                    hr_exec(
                        'INSERT INTO interviews (interview_id, application_id, round, scheduled_at, mode, location_or_link, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
                        [$interviewId, $app['application_id'], in_array(hr_in('round'), ['Initial', 'Technical', 'Final'], true) ? hr_in('round') : 'Initial',
                         $when->format('Y-m-d H:i:00'), in_array(hr_in('mode'), ['Onsite', 'Online', 'Phone'], true) ? hr_in('mode') : 'Onsite',
                         hr_in('location') ?: null, $me['user_id']]
                    );
                    foreach ($panel as $employeeId) {
                        hr_exec('INSERT IGNORE INTO interview_panel (interview_id, employee_id) SELECT ?, employee_id FROM employees WHERE employee_id = ?', [$interviewId, $employeeId]);
                    }
                    if (in_array($app['stage'], ['New', 'Screening', 'Shortlisted', 'Assessment'], true)) {
                        hr1_move_stage($app, 'Interview', 'Interview scheduled for ' . $when->format('M j, Y g:i A'));
                    }
                    // ADM: an on-site interview pre-registers the applicant at the front desk (host = first panel member).
                    $mode = in_array(hr_in('mode'), ['Onsite', 'Online', 'Phone'], true) ? hr_in('mode') : 'Onsite';
                    $host = $mode === 'Onsite' ? hr_one("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id = ?", [$panel[0]]) : null;
                    if ($host && hr_val("SHOW TABLES LIKE 'visitors'")) {
                        hr_exec(
                            "INSERT INTO visitors (visit_id, visitor_name, company, phone, purpose, host_employee_id, host_name, expected_at, source, source_id, registered_by)
                                 VALUES (?, ?, 'Applicant', ?, ?, ?, ?, ?, 'Interview', ?, ?)",
                            [hr_uuid(), $app['first_name'] . ' ' . $app['last_name'], $app['phone'] ?? null, 'Job interview: ' . $app['posting_title'],
                             $host['employee_id'], $host['name'], $when->format('Y-m-d H:i:00'), $interviewId, $me['user_id']]
                        );
                    }
                });
                foreach (hr_all('SELECT e.user_id FROM interview_panel ip JOIN employees e ON e.employee_id = ip.employee_id WHERE ip.interview_id = ? AND e.user_id IS NOT NULL', [$interviewId]) as $row) {
                    hr_notify(
                        'employee',
                        $row['user_id'],
                        null,
                        'interviews',
                        $interviewId,
                        'You are on an interview panel',
                        $app['first_name'] . ' ' . $app['last_name'] . ' (' . $app['posting_title'] . ') on ' . $when->format('M j, g:i A') . '. Open Applicants > Interviews to score.'
                    );
                }
                hr_flash('success', 'Interview scheduled. The panel was notified, and the applicant sees it on the careers portal.');
                break;

            case 'interview_status':
                hr_require('recruitment.interview.schedule', $target);
                $status = hr_in('status');
                if (!in_array($status, ['Scheduled', 'Done', 'No-show', 'Cancelled'], true)) {
                    throw new RuntimeException('Unknown status.');
                }
                hr_exec('UPDATE interviews SET status = ? WHERE interview_id = ? AND application_id = ?', [$status, hr_in('interview_id'), $appId]);
                if ($status === 'Cancelled' && hr_val("SHOW TABLES LIKE 'visitors'")) {
                    // ADM: the applicant is no longer expected at the front desk.
                    hr_exec("UPDATE visitors v JOIN interviews i ON i.interview_id = v.source_id SET v.status = 'Cancelled'
                              WHERE v.source = 'Interview' AND v.source_id = ? AND i.application_id = ? AND v.status = 'Expected'", [hr_in('interview_id'), $appId]);
                }
                hr_flash('success', "Interview marked $status.");
                break;

            case 'create_offer':
                hr_require('recruitment.offer.create', $target);
                if (hr_val("SELECT 1 FROM job_offers WHERE application_id = ? AND status IN ('Pending Approval','Approved','Sent','Accepted')", [$appId])) {
                    throw new RuntimeException('There is already an active offer. Withdraw it first.');
                }
                $start = hr_date_in('start_date');
                $expires = hr_date_in('expires_at');
                $salary = hr_num('salary_amount');
                $contractTypeId = hr_in('contract_type_id');
                if (!$start || !$expires || $salary <= 0 || hr_in('position_id') === '' || $contractTypeId === '') {
                    throw new RuntimeException('Position, employment type, salary, start date and answer-by date are required.');
                }
                if (!hr_val('SELECT 1 FROM contract_types WHERE contract_type_id = ? AND is_active = 1', [$contractTypeId])) {
                    throw new RuntimeException('Choose an active employment type.');
                }
                if ($expires < date('Y-m-d')) {
                    throw new RuntimeException('The answer-by date is in the past.');
                }
                $offerId = hr_uuid();
                hr_tx(function () use ($app, $offerId, $start, $expires, $salary, $me) {
                    hr_exec(
                        'INSERT INTO job_offers (offer_id, application_id, position_id, contract_type_id, salary_amount, start_date, expires_at, notes, created_by)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [$offerId, $app['application_id'], hr_in('position_id'), hr_in('contract_type_id'), $salary, $start, $expires, hr_in('notes') ?: null, $me['user_id']]
                    );
                    hr1_move_stage($app, 'Offer', 'Offer prepared: ' . hr_money($salary) . ' / month, start ' . hr_date($start));
                });
                hr_notify_permission('recruitment.offer.approve', $app['department_id'], 'job_offers', $offerId, 'Job offer needs approval', 'Offer for ' . $app['first_name'] . ' ' . $app['last_name'] . ' (' . $app['posting_title'] . ').');
                hr_audit('hr1.offer.create', ['offer_id' => $offerId, 'application_id' => $appId]);
                hr_flash('success', 'Offer created. A manager or HR admin (not you) must approve it before the applicant sees it.');
                break;

            case 'approve_offer':
            case 'reject_offer':
                hr_require('recruitment.offer.approve', $target);
                $offer = hr_one("SELECT * FROM job_offers WHERE offer_id = ? AND application_id = ? AND status = 'Pending Approval'", [hr_in('offer_id'), $appId]);
                if (!$offer) {
                    throw new RuntimeException('This offer is not waiting for approval.');
                }
                if ($offer['created_by'] === $me['user_id']) {
                    throw new RuntimeException('You prepared this offer, so someone else must approve it.');
                }
                if ($action === 'approve_offer') {
                    hr_exec("UPDATE job_offers SET status = 'Sent', approved_by = ?, approved_at = NOW() WHERE offer_id = ?", [$me['user_id'], $offer['offer_id']]);
                    hr1_log_stage($appId, 'Offer', 'Offer', 'Offer approved and sent to the applicant');
                    hr_send_link_email(
                        $app['email'],
                        'You have a job offer from ATIERA',
                        'Congratulations! We would like to offer you the ' . $app['posting_title'] . ' position. Review and answer the offer on the careers portal.',
                        'View my offer',
                        hr_absolute_url('/careers/my-applications.php?id=' . $appId)
                    );
                    hr_flash('success', 'Offer approved and sent to the applicant.');
                } else {
                    hr_exec("UPDATE job_offers SET status = 'Rejected', approved_by = ?, approved_at = NOW() WHERE offer_id = ?", [$me['user_id'], $offer['offer_id']]);
                    hr1_log_stage($appId, 'Offer', 'Offer', 'Offer approval rejected: ' . (hr_in('note') ?: 'no reason given'));
                    hr_flash('info', 'Offer rejected. The recruiter can prepare a new one.');
                }
                hr_audit('hr1.offer.' . ($action === 'approve_offer' ? 'approve' : 'reject'), ['offer_id' => $offer['offer_id']]);
                break;

            case 'withdraw_offer':
                hr_require('recruitment.offer.create', $target);
                hr_exec("UPDATE job_offers SET status = 'Withdrawn' WHERE offer_id = ? AND application_id = ? AND status IN ('Pending Approval','Approved','Sent')", [hr_in('offer_id'), $appId]);
                hr1_log_stage($appId, 'Offer', 'Offer', 'Offer withdrawn');
                hr_flash('info', 'Offer withdrawn.');
                break;

            case 'review_doc':
                hr_require('onboarding.document.verify');
                if (!hr_val('SELECT 1 FROM applicant_documents WHERE document_id = ? AND application_id = ?', [hr_in('document_id'), $appId])) {
                    throw new RuntimeException('Document not found.');
                }
                $status = hr1_review_document(hr_in('document_id'), hr_in('decision'), hr_in('remarks'));
                hr_flash('success', "Document marked $status.");
                break;

            case 'hire':
                hr_require('recruitment.hire', $target);
                $result = hr1_hire($appId);
                if ($result['already']) {
                    hr_flash('info', 'This applicant was already hired.');
                } else {
                    hr_flash('success', 'Hired! ' . $result['employee_code'] . ' now appears in HR3 (Employee list, shifts, leave) with onboarding tasks and probation reviews.');
                }
                hr_redirect(app_url('/onboarding/tasks.php?employee=' . rawurlencode($result['employee_id'])));
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect($self);
}

$answers = json_decode((string) $app['answers'], true) ?: [];
$interviews = hr_all('SELECT * FROM interviews WHERE application_id = ? ORDER BY scheduled_at', [$appId]);
$panelRows = hr_all("SELECT ip.*, CONCAT(e.first_name, ' ', e.last_name) AS name FROM interview_panel ip JOIN interviews i ON i.interview_id = ip.interview_id
                      JOIN employees e ON e.employee_id = ip.employee_id WHERE i.application_id = ?", [$appId]);
$panelByInterview = [];
foreach ($panelRows as $row) {
    $panelByInterview[$row['interview_id']][] = $row;
}
$offers = hr_all("SELECT o.*, p.title AS position_title, c.name AS contract_name FROM job_offers o
                   LEFT JOIN positions p ON p.position_id = o.position_id LEFT JOIN contract_types c ON c.contract_type_id = o.contract_type_id
                  WHERE o.application_id = ? ORDER BY o.created_at DESC", [$appId]);
$activeOffer = null;
foreach ($offers as $offer) {
    if (in_array($offer['status'], ['Pending Approval', 'Approved', 'Sent', 'Accepted'], true)) {
        $activeOffer = $offer;
        break;
    }
}
$docs = array_column(hr_all('SELECT * FROM applicant_documents WHERE application_id = ?', [$appId]), null, 'doc_type');
$history = hr_all("SELECT h.*, u.username FROM application_stage_history h LEFT JOIN users u ON u.user_id = h.changed_by
                    WHERE h.application_id = ? ORDER BY h.changed_at DESC", [$appId]);
$docsDone = $docs && !array_filter(array_keys(CAREERS_REQUIRED_DOCS), static fn ($t) => !in_array($docs[$t]['status'] ?? 'Pending', ['Verified', 'Waived'], true));
$offerAccepted = $activeOffer && $activeOffer['status'] === 'Accepted';
$isPanelOnly = hr_scope('recruitment.application.view') === 'own';
$contracts = hr_all("SELECT contract_type_id, name FROM contract_types WHERE is_active = 1 AND name <> '' ORDER BY name");
$employeeName = $app['employee_id'] ? hr_val("SELECT CONCAT(first_name, ' ', last_name, ' · ', employee_code) FROM employees WHERE employee_id = ?", [$app['employee_id']]) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($app['first_name'] . ' ' . $app['last_name']); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Applicants', 'applicants'); ?>

<p><a class="hr-link" href="<?= hr_e(app_url('/applicants/pipeline.php?posting=' . rawurlencode($app['posting_id']))) ?>">← Pipeline</a></p>

<div class="hr-split">
<div>
  <section class="hr-card">
    <div class="hr-card-title"><span><?= hr_e($app['first_name'] . ' ' . ($app['middle_name'] ? $app['middle_name'] . ' ' : '') . $app['last_name']) ?> <?= hr_badge($app['stage']) ?></span>
      <a class="ui-action" href="<?= hr_e(app_url('/applicants/file.php?application=' . rawurlencode($appId))) ?>" target="_blank" rel="noopener" data-native-navigation>Open resume</a><?php if (!empty($app['cover_letter_path'])): ?>
      <a class="ui-action" href="<?= hr_e(app_url('/applicants/file.php?application=' . rawurlencode($appId) . '&file=cover')) ?>" target="_blank" rel="noopener" data-native-navigation>Open cover letter</a><?php endif; ?></div>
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
    <div class="hr-card-title">Interviews <a class="hr-link" href="<?= hr_e(app_url('/applicants/interviews.php')) ?>" style="font-size:13px">Scorecards →</a></div>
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
          <label class="hr-field"><span>Employment type<?php if (hr_scope('employee.edit') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/employee/contractType.php')) ?>">Manage types</a><?php endif; ?></span><select name="contract_type_id" required><?= hr_options_map(array_column($contracts, 'name', 'contract_type_id'), $app['requisition_contract_type_id'] ?: hr_probationary_contract_type_id(), true) ?></select></label>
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
        <td data-label="File"><?= $doc['file_path'] && hr_can('onboarding.document.verify') ? '<a class="hr-link" target="_blank" rel="noopener" data-native-navigation href="' . hr_e(app_url('/applicants/file.php?document=' . rawurlencode($doc['document_id']))) . '">Open</a>' : '—' ?></td>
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
