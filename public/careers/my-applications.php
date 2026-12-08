<?php
require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
require_once dirname(__DIR__, 2) . '/app/Hr1/Recruitment/careers.php';

$applicant = careers_require_login();
$me = $applicant['applicant_id'];

/** Load one application only if it belongs to the signed-in applicant. */
function careers_own_application(string $applicationId, string $applicantId): ?array
{
    return hr_one(
        'SELECT a.*, jp.title, jr.department_id, d.name AS department_name
           FROM applications a
           JOIN job_postings jp ON jp.posting_id = a.posting_id
           JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
           LEFT JOIN departments d ON d.department_id = jr.department_id
          WHERE a.application_id = ? AND a.applicant_id = ?',
        [$applicationId, $applicantId]
    );
}

function careers_current_offer(string $applicationId): ?array
{
    return hr_one("SELECT o.*, p.title AS position_title, c.name AS contract_name
                     FROM job_offers o
                     LEFT JOIN positions p ON p.position_id = o.position_id
                     LEFT JOIN contract_types c ON c.contract_type_id = o.contract_type_id
                    WHERE o.application_id = ? AND o.status IN ('Sent','Accepted','Declined','Expired')
                    ORDER BY o.created_at DESC LIMIT 1", [$applicationId]);
}

if (hr_is_post()) {
    hr_csrf_check();
    $application = careers_own_application(hr_in('application_id'), $me);
    if (!$application) {
        hr_flash('danger', 'Application not found.');
        hr_redirect(hr_self());
    }
    $appId = $application['application_id'];
    $back = hr_self(['id' => $appId]);
    $action = hr_in('action');
    $closed = in_array($application['stage'], ['Hired', 'Rejected', 'Withdrawn'], true);

    if ($action === 'withdraw' && !$closed) {
        hr_tx(function () use ($appId, $application) {
            hr_exec("UPDATE applications SET stage = 'Withdrawn' WHERE application_id = ?", [$appId]);
            hr_exec(
                'INSERT INTO application_stage_history (id, application_id, from_stage, to_stage, note) VALUES (?, ?, ?, ?, ?)',
                [hr_uuid(), $appId, $application['stage'], 'Withdrawn', 'Withdrawn by applicant']
            );
            hr_exec("UPDATE job_offers SET status = 'Withdrawn' WHERE application_id = ? AND status IN ('Pending Approval','Approved','Sent')", [$appId]);
        });
        hr_flash('info', 'Your application was withdrawn.');
        hr_redirect($back);
    }

    $offer = careers_current_offer($appId);
    if (in_array($action, ['accept_offer', 'decline_offer'], true)) {
        if (!$offer || $offer['status'] !== 'Sent' || $closed) {
            hr_flash('warning', 'There is no offer waiting for your answer.');
            hr_redirect($back);
        }
        if ($offer['expires_at'] < date('Y-m-d')) {
            hr_exec("UPDATE job_offers SET status = 'Expired' WHERE offer_id = ?", [$offer['offer_id']]);
            hr_flash('warning', 'This offer has expired. Please contact the recruiter.');
            hr_redirect($back);
        }
        $accept = $action === 'accept_offer';
        hr_tx(function () use ($offer, $appId, $accept) {
            hr_exec('UPDATE job_offers SET status = ?, responded_at = NOW() WHERE offer_id = ?', [$accept ? 'Accepted' : 'Declined', $offer['offer_id']]);
            if ($accept) {
                foreach (array_keys(CAREERS_REQUIRED_DOCS) as $type) {
                    hr_exec('INSERT IGNORE INTO applicant_documents (document_id, application_id, doc_type) VALUES (?, ?, ?)', [hr_uuid(), $appId, $type]);
                }
                hr_exec(
                    'INSERT INTO application_stage_history (id, application_id, from_stage, to_stage, note) VALUES (?, ?, ?, ?, ?)',
                    [hr_uuid(), $appId, 'Offer', 'Offer', 'Offer accepted by applicant']
                );
            } else {
                hr_exec("UPDATE applications SET stage = 'Withdrawn' WHERE application_id = ?", [$appId]);
                hr_exec(
                    'INSERT INTO application_stage_history (id, application_id, from_stage, to_stage, note) VALUES (?, ?, ?, ?, ?)',
                    [hr_uuid(), $appId, 'Offer', 'Withdrawn', 'Offer declined by applicant']
                );
            }
        });
        hr_notify_permission(
            'recruitment.hire',
            $application['department_id'],
            'job_offers',
            $offer['offer_id'],
            $accept ? 'Offer accepted' : 'Offer declined',
            $applicant['first_name'] . ' ' . $applicant['last_name'] . ($accept ? ' accepted' : ' declined') . ' the offer for ' . $application['title'] . '.'
        );
        hr_flash('success', $accept ? 'Offer accepted. Please upload your pre-employment requirements below.' : 'You declined the offer.');
        hr_redirect($back);
    }

    if ($action === 'upload_doc') {
        $type = hr_in('doc_type');
        $doc = hr_one('SELECT * FROM applicant_documents WHERE application_id = ? AND doc_type = ?', [$appId, $type]);
        if (!$doc || in_array($doc['status'], ['Verified', 'Waived'], true) || $closed) {
            hr_flash('warning', 'This requirement cannot be changed.');
            hr_redirect($back . '#requirements');
        }
        try {
            $path = hr_store_upload($_FILES['file'] ?? null, 'requirements', ['pdf', 'jpg', 'jpeg', 'png']);
        } catch (RuntimeException $error) {
            hr_flash('danger', CAREERS_REQUIRED_DOCS[$type] . ': ' . $error->getMessage());
            hr_redirect($back . '#requirements');
        }
        $idNumber = isset(CAREERS_ID_DOCS[$type]) ? hr_encrypt(preg_replace('/[^0-9A-Za-z-]/', '', hr_in('id_number')) ?: null) : null;
        hr_exec(
            "UPDATE applicant_documents SET file_path = ?, id_number = ?, status = 'Submitted', remarks = NULL WHERE document_id = ?",
            [$path, $idNumber, $doc['document_id']]
        );
        hr_flash('success', CAREERS_REQUIRED_DOCS[$type] . ' uploaded. The recruiter will review it.');
        hr_redirect($back . '#requirements');
    }
    hr_redirect($back);
}

$applications = hr_all(
    "SELECT a.application_id, a.reference_no, a.stage, a.created_at, jp.title, d.name AS department_name,
            EXISTS(SELECT 1 FROM job_offers o WHERE o.application_id = a.application_id AND o.status = 'Accepted') AS offer_accepted,
            (SELECT GROUP_CONCAT(h.to_stage) FROM application_stage_history h WHERE h.application_id = a.application_id) AS reached
       FROM applications a
       JOIN job_postings jp ON jp.posting_id = a.posting_id
       JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
       LEFT JOIN departments d ON d.department_id = jr.department_id
      WHERE a.applicant_id = ? ORDER BY a.created_at DESC",
    [$me]
);
$selected = hr_get('id') !== '' ? careers_own_application(hr_get('id'), $me) : null;
if (!$selected && count($applications) === 1) {
    $selected = careers_own_application($applications[0]['application_id'], $me);
}
if ($selected) {
    $appId = $selected['application_id'];
    $history = hr_all('SELECT to_stage, changed_at FROM application_stage_history WHERE application_id = ? ORDER BY changed_at', [$appId]);
    $interviews = hr_all("SELECT * FROM interviews WHERE application_id = ? AND status <> 'Cancelled' ORDER BY scheduled_at", [$appId]);
    $offer = careers_current_offer($appId);
    $docs = hr_all('SELECT * FROM applicant_documents WHERE application_id = ?', [$appId]);
    $docsByType = array_column($docs, null, 'doc_type');
}
$publicStage = ['New' => 'Received', 'Screening' => 'Under review', 'Shortlisted' => 'Shortlisted', 'Assessment' => 'Assessment',
    'Interview' => 'Interview', 'Offer' => 'Offer', 'Hired' => 'Hired', 'Rejected' => 'Not selected', 'Withdrawn' => 'Withdrawn'];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php careers_head('My applications'); ?></head>
<body class="careers-body">
<?php careers_open(); ?>
<div class="<?= $selected ? 'hr-split' : 'careers-narrow' ?>">
  <div>
    <?php if ($selected): ?>
      <section class="hr-card">
        <h1 class="hr-card-title"><?= hr_e($selected['title']) ?> <?= hr_badge($publicStage[$selected['stage']] ?? $selected['stage']) ?></h1>
        <dl class="hr-kv">
          <dt>Reference</dt><dd><strong><?= hr_e($selected['reference_no']) ?></strong></dd>
          <dt>Department</dt><dd><?= hr_e($selected['department_name']) ?></dd>
          <dt>Applied</dt><dd><?= hr_datetime($selected['created_at']) ?></dd>
        </dl>
        <?= careers_progress_bar($selected['stage'], ($offer['status'] ?? '') === 'Accepted', array_column($history, 'to_stage')) ?>
        <?php if ($selected['stage'] === 'Hired'): ?>
          <div class="hr-alert hr-alert-success" style="margin-top:14px">Welcome to ATIERA! Check your email for the link to set your staff account password, then sign in at the staff portal.</div>
        <?php endif; ?>
      </section>

      <?php if ($interviews): ?>
        <section class="hr-card">
          <h2 class="hr-card-title">Interviews</h2>
          <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Round</th><th>When</th><th>How</th><th>Where / link</th><th>Status</th></tr></thead><tbody>
          <?php foreach ($interviews as $interview): ?>
            <tr><td><?= hr_e($interview['round']) ?></td><td><?= hr_datetime($interview['scheduled_at']) ?></td><td><?= hr_e($interview['mode']) ?></td>
                <td><?= hr_e($interview['location_or_link']) ?></td><td><?= hr_badge($interview['status']) ?></td></tr>
          <?php endforeach; ?>
          </tbody></table></div>
        </section>
      <?php endif; ?>

      <?php if ($offer): ?>
        <section class="hr-card">
          <h2 class="hr-card-title">Job offer <?= hr_badge($offer['status'] === 'Sent' && $offer['expires_at'] < date('Y-m-d') ? 'Expired' : $offer['status']) ?></h2>
          <dl class="hr-kv">
            <dt>Position</dt><dd><?= hr_e($offer['position_title']) ?></dd>
            <dt>Employment</dt><dd><?= hr_e($offer['contract_name']) ?></dd>
            <dt>Monthly salary</dt><dd><?= hr_money($offer['salary_amount']) ?></dd>
            <dt>Start date</dt><dd><?= hr_date($offer['start_date']) ?></dd>
            <dt>Answer by</dt><dd><?= hr_date($offer['expires_at']) ?></dd>
            <?php if ($offer['notes']): ?><dt>Notes</dt><dd class="careers-prose"><?= hr_e($offer['notes']) ?></dd><?php endif; ?>
          </dl>
          <?php if ($offer['status'] === 'Sent' && $offer['expires_at'] >= date('Y-m-d')): ?>
            <div class="hr-actions" style="margin-top:14px">
              <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="application_id" value="<?= hr_e($appId) ?>">
                <button class="ui-button ui-button-primary" name="action" value="accept_offer">Accept offer</button></form>
              <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="application_id" value="<?= hr_e($appId) ?>">
                <button data-ui-confirm="Decline this job offer?" data-ui-confirm-message="This cannot be undone. Contact the recruiter if you change your mind." data-ui-confirm-accept="Decline offer" class="ui-button ui-button-danger" name="action" value="decline_offer">Decline</button></form>
            </div>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <?php if ($docs): ?>
        <section class="hr-card" id="requirements">
          <h2 class="hr-card-title">Pre-employment requirements <small>PDF, JPG or PNG, up to 5 MB each</small></h2>
          <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Requirement</th><th>Status</th><th>Upload</th></tr></thead><tbody>
          <?php foreach (CAREERS_REQUIRED_DOCS as $type => $label): $doc = $docsByType[$type] ?? null;
              if (!$doc) {
                  continue;
              } ?>
            <tr>
              <td data-label="Requirement"><?= hr_e($label) ?><?php if ($doc['status'] === 'Rejected' && $doc['remarks']): ?><br><small class="hr-muted">Recruiter: <?= hr_e($doc['remarks']) ?></small><?php endif; ?></td>
              <td data-label="Status"><?= hr_badge($doc['status']) ?></td>
              <td data-label="Upload">
                <?php if (in_array($doc['status'], ['Pending', 'Submitted', 'Rejected'], true) && $selected['stage'] !== 'Hired'): ?>
                  <form method="post" enctype="multipart/form-data" class="hr-inline-form" data-native-navigation>
                    <?= hr_csrf_field() ?><input type="hidden" name="application_id" value="<?= hr_e($appId) ?>">
                    <input type="hidden" name="action" value="upload_doc"><input type="hidden" name="doc_type" value="<?= hr_e($type) ?>">
                    <?php if (isset(CAREERS_ID_DOCS[$type])): ?><input class="hr-input" name="id_number" placeholder="ID number" value="<?= hr_e(hr_decrypt($doc['id_number'])) ?>" maxlength="32" required><?php endif; ?>
                    <input class="hr-input" type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required>
                    <button class="ui-action" type="submit"><?= $doc['status'] === 'Pending' ? 'Upload' : 'Replace' ?></button>
                  </form>
                <?php else: ?>—<?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody></table></div>
        </section>
      <?php endif; ?>

      <?php if (!in_array($selected['stage'], ['Hired', 'Rejected', 'Withdrawn'], true)): ?>
        <form method="post" class="hr-actions" style="margin-top:16px">
          <?= hr_csrf_field() ?><input type="hidden" name="application_id" value="<?= hr_e($appId) ?>">
          <button data-ui-confirm="Withdraw this application?" data-ui-confirm-message="Your application will be closed and the recruiter notified." data-ui-confirm-accept="Withdraw" class="ui-action ui-action-delete" name="action" value="withdraw">Withdraw application</button>
        </form>
      <?php endif; ?>
    <?php else: ?>
      <h1 class="hr-card-title" style="font-size:22px">My applications</h1>
      <?php if (!$applications): ?>
        <div class="cj-empty">
          <i data-lucide="briefcase"></i>
          <h2>You have not applied yet</h2>
          <p>Find a job you like and apply in a few minutes.</p>
          <a class="ui-button ui-button-primary" href="<?= hr_e(app_url('/careers/index.php')) ?>">Browse open jobs</a>
        </div>
      <?php else: ?>
        <div class="cj-apps">
          <?php foreach ($applications as $row): $open = !in_array($row['stage'], ['Hired', 'Rejected', 'Withdrawn'], true); ?>
            <article class="cj-app<?= $open ? ' is-open' : '' ?>">
              <div class="cj-app-head">
                <div>
                  <h2><a href="<?= hr_e(hr_self(['id' => $row['application_id']])) ?>"><?= hr_e($row['title']) ?></a></h2>
                  <p class="cj-company"><?= hr_e($row['department_name']) ?> · <?= hr_e($row['reference_no']) ?> · applied <?= hr_date($row['created_at']) ?></p>
                </div>
                <?= hr_badge($publicStage[$row['stage']] ?? $row['stage']) ?>
              </div>
              <?= careers_progress_bar($row['stage'], (bool) $row['offer_accepted'], array_filter(explode(',', (string) $row['reached']))) ?>
              <p style="margin:12px 0 0"><a class="ui-action" href="<?= hr_e(hr_self(['id' => $row['application_id']])) ?>">View details</a></p>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <?php if ($selected): ?>
  <aside>
    <section class="hr-card">
      <h2 class="hr-card-title">All applications</h2>
      <?php foreach ($applications as $row): ?>
        <a class="hr-tile" href="<?= hr_e(hr_self(['id' => $row['application_id']])) ?>">
          <strong><?= hr_e($row['title']) ?></strong>
          <span><?= hr_e($row['reference_no']) ?> · <?= hr_date($row['created_at']) ?> · <?= hr_e($publicStage[$row['stage']] ?? $row['stage']) ?></span>
        </a>
      <?php endforeach; ?>
      <?php if (!$applications): ?><p class="hr-muted">None yet.</p><?php endif; ?>
    </section>
    <?php if ($selected && $history): ?>
      <section class="hr-card">
        <h2 class="hr-card-title">Progress</h2>
        <ol class="hr-timeline">
          <?php foreach ($history as $step): ?><li><?= hr_e($publicStage[$step['to_stage']] ?? $step['to_stage']) ?><time><?= hr_datetime($step['changed_at']) ?></time></li><?php endforeach; ?>
        </ol>
      </section>
    <?php endif; ?>
  </aside>
  <?php endif; ?>
</div>
<?php careers_close(); ?>
<script>if (window.lucide) { lucide.createIcons(); }</script>
</body>
</html>
