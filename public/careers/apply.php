<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/careers.php';

$applicant = careers_require_login();
$postingId = hr_in('posting');
$posting = null;
foreach (careers_open_postings() as $open) {
    if ($open['posting_id'] === $postingId) {
        $posting = $open;
    }
}
if (!$posting) {
    hr_flash('warning', 'That job is no longer open.');
    hr_redirect(hr3_url('/careers/index.php'));
}
if (hr_val('SELECT 1 FROM applications WHERE posting_id = ? AND applicant_id = ?', [$postingId, $applicant['applicant_id']])) {
    hr_flash('info', 'You already applied for this job.');
    hr_redirect(hr3_url('/careers/my-applications.php'));
}

// [{"q": "...", "type": "yesno"|"text", "knockout": "Yes"|"No"|null}, ...]
$questions = json_decode((string) $posting['screening_questions'], true) ?: [];

if (hr_is_post()) {
    hr_csrf_check();
    if (careers_rate_limited('apply', 10, 3600)) {
        hr_flash('danger', 'Too many applications in a short time. Please try again later.');
        hr_redirect(hr_self(['posting' => $postingId]));
    }
    $answers = [];
    $flags = [];
    foreach ($questions as $i => $question) {
        $answer = trim((string) ($_POST['answer'][$i] ?? ''));
        if ($answer === '') {
            hr_flash('danger', 'Please answer every screening question.');
            hr_redirect(hr_self(['posting' => $postingId]));
        }
        $answers[$question['q']] = mb_substr($answer, 0, 1000);
        if (!empty($question['knockout']) && strcasecmp($answer, $question['knockout']) !== 0) {
            $flags[] = $question['q'];
        }
    }
    try {
        $resume = hr_store_upload($_FILES['resume'] ?? null, 'resumes', ['pdf', 'doc', 'docx']);
    } catch (RuntimeException $error) {
        hr_flash('danger', 'Resume: ' . $error->getMessage());
        hr_redirect(hr_self(['posting' => $postingId]));
    }
    $applicationId = hr_uuid();
    $reference = hr_tx(function () use ($applicationId, $postingId, $applicant, $resume, $answers, $flags) {
        $reference = careers_next_reference();
        hr_exec('UPDATE applicants SET dob = ?, gender = ?, address = ?, phone = COALESCE(NULLIF(?, \'\'), phone) WHERE applicant_id = ?',
            [hr_date_in('dob'), hr_in('gender') ?: null, hr_in('address') ?: null, hr_in('phone'), $applicant['applicant_id']]);
        hr_exec(
            'INSERT INTO applications (application_id, reference_no, posting_id, applicant_id, resume_path, cover_letter, answers)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$applicationId, $reference, $postingId, $applicant['applicant_id'], $resume, mb_substr(hr_in('cover_letter'), 0, 5000) ?: null,
             json_encode(['answers' => $answers, 'knockout_flags' => $flags], JSON_UNESCAPED_UNICODE)]
        );
        hr_exec('INSERT INTO application_stage_history (id, application_id, from_stage, to_stage, note) VALUES (?, ?, NULL, ?, ?)',
            [hr_uuid(), $applicationId, 'New', $flags ? 'Knock-out answer on: ' . implode('; ', $flags) : 'Applied online']);
        return $reference;
    });
    hr_notify_permission('recruitment.application.move', $posting['department_id'], 'applications', $applicationId, 'New job application',
        $applicant['first_name'] . ' ' . $applicant['last_name'] . ' applied for ' . $posting['title'] . " ($reference).");
    hr_flash('success', "Application sent. Your reference number is $reference.");
    hr_redirect(hr3_url('/careers/my-applications.php?id=' . rawurlencode($applicationId)));
}
?>
<!DOCTYPE html>
<html lang="en">
<head><?php careers_head('Apply: ' . $posting['title']); ?></head>
<body class="careers-body">
<?php careers_open(); ?>
<p><a class="hr-link" href="<?= hr_e(hr3_url('/careers/index.php?id=' . rawurlencode($postingId))) ?>">← Back to the job</a></p>
<div class="cj-apply-layout">
  <section class="hr-card">
    <h1 class="hr-card-title">Apply for <?= hr_e($posting['title']) ?></h1>
    <ol class="cj-form-steps" aria-label="Application sections">
      <li>Your details</li><li>Resume</li><?php if ($questions): ?><li>Questions</li><?php endif; ?><li>Submit</li>
    </ol>
    <form method="post" enctype="multipart/form-data" class="hr-form" data-native-navigation>
      <?= hr_csrf_field() ?><input type="hidden" name="posting" value="<?= hr_e($postingId) ?>">
      <p class="careers-required-note">Fields marked <b>*</b> are required. The others are optional.</p>
      <fieldset class="cj-fieldset">
        <legend>Your details</legend>
        <div class="hr-form-row">
          <label class="hr-field"><span>Name</span><input value="<?= hr_e($applicant['first_name'] . ' ' . $applicant['last_name']) ?>" disabled></label>
          <label class="hr-field"><span>Email</span><input value="<?= hr_e($applicant['email']) ?>" disabled></label>
        </div>
        <div class="hr-form-row">
          <label class="hr-field"><span>Mobile number</span><input name="phone" value="<?= hr_e($applicant['phone']) ?>" maxlength="32" inputmode="tel" autocomplete="tel" placeholder="09XX XXX XXXX"></label>
          <label class="hr-field"><span>Date of birth</span><input type="date" name="dob" value="<?= hr_e($applicant['dob']) ?>" autocomplete="bday"></label>
          <label class="hr-field"><span>Gender</span><select name="gender"><?= hr_options(['Male', 'Female', 'Prefer not to say'], $applicant['gender'], true) ?></select></label>
        </div>
        <label class="hr-field"><span>Home address</span><textarea name="address" rows="2" autocomplete="street-address"><?= hr_e($applicant['address']) ?></textarea></label>
      </fieldset>
      <fieldset class="cj-fieldset">
        <legend>Resume and cover letter</legend>
        <label class="hr-field"><span>Resume</span><input type="file" name="resume" accept=".pdf,.doc,.docx" required><small class="hr-muted">PDF or Word, up to 5 MB.</small></label>
        <label class="hr-field"><span>Cover letter (optional)</span><textarea name="cover_letter" rows="5" maxlength="5000" placeholder="Tell us why you'd like this job and what experience you bring."></textarea></label>
      </fieldset>
      <?php if ($questions): ?>
        <fieldset class="cj-fieldset">
          <legend>Screening questions</legend>
          <?php foreach ($questions as $i => $question): ?>
            <label class="hr-field"><span><?= hr_e($question['q']) ?></span>
              <?php if (($question['type'] ?? 'text') === 'yesno'): ?>
                <select name="answer[<?= $i ?>]" required><?= hr_options(['Yes', 'No'], null, true) ?></select>
              <?php else: ?>
                <input name="answer[<?= $i ?>]" required maxlength="1000">
              <?php endif; ?>
            </label>
          <?php endforeach; ?>
        </fieldset>
      <?php endif; ?>
      <fieldset class="cj-fieldset">
        <legend>Submit</legend>
        <p class="hr-muted" style="margin:0">By applying you agree that ATIERA may use your details to process this application, under the Data Privacy Act of 2012.</p>
        <div><button class="ui-button ui-button-primary" type="submit"><i data-lucide="send"></i>Submit application</button></div>
      </fieldset>
    </form>
  </section>
  <aside class="hr-card cj-summary" aria-label="Job summary">
    <div class="cj-card-head" style="grid-template-columns:auto minmax(0,1fr)">
      <img src="<?= hr_e(hr3_url('/picture/logo2.png')) ?>" alt="" width="40" height="40" class="cj-logo">
      <div><h2><?= hr_e($posting['title']) ?></h2><p class="cj-company">ATIERA Hotel &amp; Restaurant</p></div>
    </div>
    <ul class="cj-facts">
      <li><i data-lucide="building-2"></i><?= hr_e($posting['department_name']) ?></li>
      <li><i data-lucide="map-pin"></i><?= hr_e($posting['location'] ?: 'Manila') ?></li>
      <li><i data-lucide="briefcase"></i><?= hr_e($posting['contract_name'] ?: 'Full time') ?></li>
      <?php if ($posting['show_salary'] && $posting['salary_min']): ?><li><i data-lucide="banknote"></i><?= hr_money($posting['salary_min']) ?> – <?= hr_money($posting['salary_max']) ?> a month</li><?php endif; ?>
    </ul>
    <?php if ($posting['closes_at']): ?><p class="cj-meta"><?= hr_e(careers_closing($posting['closes_at'])) ?> (<?= hr_date($posting['closes_at']) ?>)</p><?php endif; ?>
    <h3 class="hr-section-title">After you apply</h3>
    <ol class="cj-steps">
      <?php foreach (array_slice(CAREERS_STEPS, 1, 3) as $i => [$step, $text]): ?><li><span class="cj-step-no"><?= $i + 2 ?></span><div><strong><?= hr_e($step) ?></strong><p><?= hr_e($text) ?></p></div></li><?php endforeach; ?>
    </ol>
  </aside>
</div>
<?php careers_close(); ?>
<script>if (window.lucide) { lucide.createIcons(); }</script>
</body>
</html>
