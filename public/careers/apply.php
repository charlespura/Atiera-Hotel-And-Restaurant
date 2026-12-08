<?php
require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
require_once dirname(__DIR__, 2) . '/app/Hr1/Recruitment/careers.php';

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
    hr_redirect(app_url('/careers/index.php'));
}
if (hr_val('SELECT 1 FROM applications WHERE posting_id = ? AND applicant_id = ?', [$postingId, $applicant['applicant_id']])) {
    hr_flash('info', 'You already applied for this job.');
    hr_redirect(app_url('/careers/my-applications.php'));
}

// [{"q": "...", "type": "yesno"|"text", "knockout": "Yes"|"No"|null}, ...]
$questions = json_decode((string) $posting['screening_questions'], true) ?: [];
$savedAnswers = careers_saved_answers($applicant);
$hasSavedResume = careers_is_private_path($applicant['resume_path']);
$hasSavedCover = careers_is_private_path($applicant['cover_letter_path']);
$quickStatus = careers_quick_apply_status($applicant, $questions);

if (hr_is_post()) {
    hr_csrf_check();
    $back = hr_self(['posting' => $postingId]);
    if (careers_rate_limited('apply', 10, 3600)) {
        hr_flash('danger', 'Too many applications in a short time. Please try again later.');
        hr_redirect($back);
    }

    // Quick apply sends the saved profile as is; the full form sends what is on screen.
    $quick = hr_in('quick') === '1';
    if ($quick) {
        if (!$quickStatus['ready']) {
            hr_flash('warning', 'Quick apply needs ' . implode(' and ', $quickStatus['missing']) . '. Please finish this form instead.');
            hr_redirect($back);
        }
        $rawAnswers = array_values($quickStatus['answers']);
        $resumeSource = 'saved';
        $coverText = (string) $applicant['cover_letter_text'];
        $coverSource = $hasSavedCover ? 'saved' : 'none';
        $remember = false;
    } else {
        $rawAnswers = is_array($_POST['answer'] ?? null) ? $_POST['answer'] : [];
        $resumeSource = hr_in('resume_source') === 'saved' ? 'saved' : 'new';
        $coverText = hr_in('cover_letter');
        $coverSource = in_array(hr_in('cover_source'), ['saved', 'new'], true) ? hr_in('cover_source') : 'none';
        $remember = !empty($_POST['remember']);
    }

    $answers = [];
    $flags = [];
    foreach ($questions as $i => $question) {
        $answer = trim((string) ($rawAnswers[$i] ?? ''));
        if ($answer === '') {
            hr_flash('danger', 'Please answer every screening question.');
            hr_redirect($back);
        }
        $answers[$question['q']] = mb_substr($answer, 0, 1000);
        if (!empty($question['knockout']) && strcasecmp($answer, $question['knockout']) !== 0) {
            $flags[] = $question['q'];
        }
    }

    // Files for this application. Saved profile files are copied, never shared.
    $newFiles = [];
    $uploadedResume = $uploadedCover = null; // [path, name] of a fresh upload, to save to the profile
    try {
        if ($resumeSource === 'saved' && $hasSavedResume) {
            $resume = careers_copy_document($applicant['resume_path'], 'resumes');
        } else {
            $uploadedResume = careers_store_document($_FILES['resume'] ?? null, 'resumes');
            $resume = $uploadedResume[0];
        }
        $newFiles[] = $resume;
        $coverPath = null;
        if ($coverSource === 'saved' && $hasSavedCover) {
            $coverPath = careers_copy_document($applicant['cover_letter_path'], 'coverletters');
        } elseif ($coverSource === 'new') {
            $uploadedCover = careers_store_document($_FILES['cover_file'] ?? null, 'coverletters');
            $coverPath = $uploadedCover[0];
        }
        if ($coverPath) {
            $newFiles[] = $coverPath;
        }
    } catch (RuntimeException $error) {
        array_map('careers_delete_document', $newFiles);
        $label = isset($resume) ? 'Cover letter' : 'Resume';
        hr_flash('danger', $label . ': ' . $error->getMessage());
        hr_redirect($back);
    }

    $applicationId = hr_uuid();
    $coverText = mb_substr($coverText, 0, 5000);
    try {
        $reference = hr_tx(function () use ($applicationId, $postingId, $applicant, $resume, $coverText, $coverPath, $answers, $flags, $quick) {
            $reference = careers_next_reference();
            if (!$quick) {
                hr_exec(
                    'UPDATE applicants SET dob = ?, gender = ?, address = ?, phone = COALESCE(NULLIF(?, \'\'), phone) WHERE applicant_id = ?',
                    [hr_date_in('dob'), hr_in('gender') ?: null, hr_in('address') ?: null, hr_in('phone'), $applicant['applicant_id']]
                );
            }
            hr_exec(
                'INSERT INTO applications (application_id, reference_no, posting_id, applicant_id, resume_path, cover_letter, cover_letter_path, answers)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$applicationId, $reference, $postingId, $applicant['applicant_id'], $resume, $coverText !== '' ? $coverText : null, $coverPath,
                 json_encode(['answers' => $answers, 'knockout_flags' => $flags], JSON_UNESCAPED_UNICODE)]
            );
            hr_exec(
                'INSERT INTO application_stage_history (id, application_id, from_stage, to_stage, note) VALUES (?, ?, NULL, ?, ?)',
                [hr_uuid(), $applicationId, 'New', ($flags ? 'Knock-out answer on: ' . implode('; ', $flags) : 'Applied online') . ($quick ? ' (Quick apply)' : '')]
            );
            return $reference;
        });
    } catch (Throwable $error) {
        array_map('careers_delete_document', $newFiles);
        throw $error;
    }

    // "Save to my profile": next time this is filled in, and Quick apply can be used.
    if ($remember) {
        try {
            careers_remember_answers($applicant, $answers);
            foreach (['resume' => $uploadedResume, 'cover_letter' => $uploadedCover] as $column => $upload) {
                if (!$upload) {
                    continue;
                }
                $copy = careers_copy_document($upload[0], 'applicantprofile');
                hr_exec(
                    "UPDATE applicants SET {$column}_path = ?, {$column}_name = ?" . ($column === 'resume' ? ', resume_updated_at = NOW()' : '') . ' WHERE applicant_id = ?',
                    [$copy, $upload[1], $applicant['applicant_id']]
                );
                careers_delete_document($applicant[$column . '_path']);
            }
            if ($coverText !== '') {
                hr_exec('UPDATE applicants SET cover_letter_text = ? WHERE applicant_id = ?', [$coverText, $applicant['applicant_id']]);
            }
        } catch (Throwable $error) {
            error_log('Careers: saving the applicant profile failed: ' . $error->getMessage()); // the application itself was sent
        }
    }

    hr_notify_permission(
        'recruitment.application.move',
        $posting['department_id'],
        'applications',
        $applicationId,
        'New job application',
        $applicant['first_name'] . ' ' . $applicant['last_name'] . ' applied for ' . $posting['title'] . " ($reference)."
    );
    hr_flash('success', "Application sent. Your reference number is $reference.");
    hr_redirect(app_url('/careers/my-applications.php?id=' . rawurlencode($applicationId)));
}

$savedFileUrl = static fn (string $which) => app_url('/careers/file.php?saved=' . $which);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php careers_head('Apply: ' . $posting['title']); ?></head>
<body class="careers-body">
<?php careers_open(); ?>
<p><a class="hr-link" href="<?= hr_e(app_url('/careers/index.php?id=' . rawurlencode($postingId))) ?>">← Back to the job</a></p>
<div class="cj-apply-layout">
  <section class="hr-card">
    <h1 class="hr-card-title">Apply for <?= hr_e($posting['title']) ?></h1>
    <ol class="cj-form-steps" aria-label="Application sections">
      <li>Your details</li><li>Resume</li><?php if ($questions): ?><li>Questions</li><?php endif; ?><li>Submit</li>
    </ol>
    <?php if ($quickStatus['ready']): ?>
      <div class="hr-alert hr-alert-info" role="status">Everything below is filled in from <a class="hr-link" href="<?= hr_e(app_url('/careers/profile.php')) ?>">your profile</a>. Check it and press <strong>Submit application</strong>.</div>
    <?php endif; ?>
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
        <legend>Resume</legend>
        <?php if ($hasSavedResume): ?>
          <div class="cj-choices" role="radiogroup" aria-label="Resume">
            <label class="cj-choice"><input type="radio" name="resume_source" value="saved" checked data-file-toggle="resume">
              <span><strong>Use my saved resume</strong>
                <small><?= hr_e($applicant['resume_name'] ?: 'Resume') ?> · updated <?= hr_date($applicant['resume_updated_at']) ?> · <a class="hr-link" href="<?= hr_e($savedFileUrl('resume')) ?>" target="_blank" rel="noopener" data-native-navigation>Open</a></small></span></label>
            <label class="cj-choice"><input type="radio" name="resume_source" value="new" data-file-toggle="resume">
              <span><strong>Upload a different resume</strong><small>PDF or Word, up to 5 MB.</small></span></label>
          </div>
          <label class="hr-field" data-file-for="resume"><span>New resume</span><input type="file" name="resume" accept=".pdf,.doc,.docx"></label>
        <?php else: ?>
          <input type="hidden" name="resume_source" value="new">
          <label class="hr-field"><span>Resume</span><input type="file" name="resume" accept=".pdf,.doc,.docx" required><small class="hr-muted">PDF or Word, up to 5 MB.</small></label>
        <?php endif; ?>
      </fieldset>

      <fieldset class="cj-fieldset">
        <legend>Cover letter (optional)</legend>
        <p class="hr-muted" style="margin:0">Type it here, attach it as a PDF or Word file, or both.</p>
        <label class="hr-field"><span>Write a cover letter</span><textarea name="cover_letter" rows="5" maxlength="5000" placeholder="Tell us why you'd like this job and what experience you bring."><?= hr_e($applicant['cover_letter_text']) ?></textarea></label>
        <div class="cj-choices" role="radiogroup" aria-label="Cover letter file">
          <label class="cj-choice"><input type="radio" name="cover_source" value="none" <?= $hasSavedCover ? '' : 'checked' ?> data-file-toggle="cover">
            <span><strong>No cover letter file</strong></span></label>
          <?php if ($hasSavedCover): ?>
            <label class="cj-choice"><input type="radio" name="cover_source" value="saved" checked data-file-toggle="cover">
              <span><strong>Use my saved cover letter file</strong>
                <small><?= hr_e($applicant['cover_letter_name'] ?: 'Cover letter') ?> · <a class="hr-link" href="<?= hr_e($savedFileUrl('cover')) ?>" target="_blank" rel="noopener" data-native-navigation>Open</a></small></span></label>
          <?php endif; ?>
          <label class="cj-choice"><input type="radio" name="cover_source" value="new" data-file-toggle="cover">
            <span><strong>Upload a cover letter file</strong><small>PDF or Word, up to 5 MB.</small></span></label>
        </div>
        <label class="hr-field" data-file-for="cover"><span>Cover letter file</span><input type="file" name="cover_file" accept=".pdf,.doc,.docx"></label>
      </fieldset>

      <?php if ($questions): ?>
        <fieldset class="cj-fieldset">
          <legend>Screening questions</legend>
          <?php foreach ($questions as $i => $question): $prefill = careers_saved_answer($savedAnswers, (string) $question['q']); ?>
            <label class="hr-field"><span><?= hr_e($question['q']) ?></span>
              <?php if (($question['type'] ?? 'text') === 'yesno'): ?>
                <select name="answer[<?= $i ?>]" required><?= hr_options(['Yes', 'No'], $prefill !== '' ? $prefill : null, true) ?></select>
              <?php else: ?>
                <input name="answer[<?= $i ?>]" required maxlength="1000" value="<?= hr_e($prefill) ?>">
              <?php endif; ?>
              <?php if ($prefill !== ''): ?><small class="hr-muted">Filled in from your earlier answer. You can change it.</small><?php endif; ?>
            </label>
          <?php endforeach; ?>
        </fieldset>
      <?php endif; ?>

      <fieldset class="cj-fieldset">
        <legend>Submit</legend>
        <label class="hr-check"><input type="checkbox" name="remember" value="1" checked>
          <span>Save my resume, cover letter and answers to my profile, so I can use <strong>Quick apply</strong> next time.</span></label>
        <p class="hr-muted" style="margin:0">By applying you agree that ATIERA may use your details to process this application, under the Data Privacy Act of 2012.</p>
        <div><button class="ui-button ui-button-primary" type="submit"><i data-lucide="send"></i>Submit application</button></div>
      </fieldset>
    </form>
  </section>
  <aside class="hr-card cj-summary" aria-label="Job summary">
    <div class="cj-card-head" style="grid-template-columns:auto minmax(0,1fr)">
      <img src="<?= hr_e(app_url('/picture/logo2.png')) ?>" alt="" width="40" height="40" class="cj-logo">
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
<script>
if (window.lucide) { lucide.createIcons(); }
// Show the file picker only when "Upload" is chosen, and make it required then.
document.querySelectorAll('[data-file-toggle]').forEach((radio) => {
  const sync = () => {
    const group = radio.dataset.fileToggle;
    const field = document.querySelector('[data-file-for="' + group + '"]');
    const chosen = document.querySelector('[data-file-toggle="' + group + '"]:checked');
    if (!field) return;
    const show = !!chosen && chosen.value === 'new';
    field.hidden = !show;
    field.querySelector('input').required = show;
  };
  radio.addEventListener('change', sync);
  sync();
});
</script>
</body>
</html>
