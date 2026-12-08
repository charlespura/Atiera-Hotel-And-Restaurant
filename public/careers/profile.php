<?php
/**
 * My profile: details, saved resume, saved cover letter and saved screening answers.
 * Everything saved here is filled in on new applications and powers Quick apply.
 */
require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
require_once dirname(__DIR__, 2) . '/app/Hr1/Recruitment/careers.php';

$applicant = careers_require_login();
$me = $applicant['applicant_id'];

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = hr_self() . '#' . preg_replace('/_.*/', '', $action);

    if ($action === 'details') {
        hr_exec(
            'UPDATE applicants SET phone = ?, dob = ?, gender = ?, address = ? WHERE applicant_id = ?',
            [mb_substr(hr_in('phone'), 0, 32) ?: null, hr_date_in('dob'), in_array(hr_in('gender'), ['Male', 'Female', 'Prefer not to say'], true) ? hr_in('gender') : null,
             mb_substr(hr_in('address'), 0, 500) ?: null, $me]
        );
        hr_flash('success', 'Your details were saved.');
        hr_redirect($back);
    }

    if (in_array($action, ['resume_upload', 'cover_upload'], true)) {
        $column = $action === 'resume_upload' ? 'resume' : 'cover_letter';
        if (careers_rate_limited('profile_upload', 20, 3600)) {
            hr_flash('danger', 'Too many uploads. Please try again later.');
            hr_redirect($back);
        }
        try {
            [$path, $name] = careers_store_document($_FILES['file'] ?? null, 'applicantprofile');
        } catch (RuntimeException $error) {
            hr_flash('danger', $error->getMessage());
            hr_redirect($back);
        }
        hr_exec(
            "UPDATE applicants SET {$column}_path = ?, {$column}_name = ?" . ($column === 'resume' ? ', resume_updated_at = NOW()' : '') . ' WHERE applicant_id = ?',
            [$path, $name, $me]
        );
        careers_delete_document($applicant[$column . '_path']);
        hr_flash('success', $column === 'resume' ? 'Resume saved. Quick apply will send this file.' : 'Cover letter file saved.');
        hr_redirect($back);
    }

    if (in_array($action, ['resume_remove', 'cover_remove'], true)) {
        $column = $action === 'resume_remove' ? 'resume' : 'cover_letter';
        hr_exec("UPDATE applicants SET {$column}_path = NULL, {$column}_name = NULL" . ($column === 'resume' ? ', resume_updated_at = NULL' : '') . ' WHERE applicant_id = ?', [$me]);
        careers_delete_document($applicant[$column . '_path']);
        hr_flash('info', 'File removed from your profile. Applications you already sent keep their own copy.');
        hr_redirect($back);
    }

    if ($action === 'cover_text') {
        hr_exec('UPDATE applicants SET cover_letter_text = ? WHERE applicant_id = ?', [mb_substr(hr_in('cover_letter'), 0, 5000) ?: null, $me]);
        hr_flash('success', 'Cover letter saved.');
        hr_redirect($back);
    }

    if ($action === 'answers') {
        $json = [];
        foreach (is_array($_POST['answers'] ?? null) ? $_POST['answers'] : [] as $row) {
            $question = trim((string) ($row['q'] ?? ''));
            $answer = trim((string) ($row['a'] ?? ''));
            if ($question !== '' && $answer !== '' && empty($row['remove'])) {
                $json[mb_substr($question, 0, 500)] = mb_substr($answer, 0, 1000);
            }
        }
        hr_exec('UPDATE applicants SET saved_answers = ? WHERE applicant_id = ?', [$json ? json_encode($json, JSON_UNESCAPED_UNICODE) : null, $me]);
        hr_flash('success', 'Saved answers updated.');
        hr_redirect($back);
    }
}

$hasResume = careers_is_private_path($applicant['resume_path']);
$hasCoverFile = careers_is_private_path($applicant['cover_letter_path']);
$saved = array_values(careers_saved_answers($applicant));
$fileUrl = static fn (string $which) => app_url('/careers/file.php?saved=' . $which);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php careers_head('My profile'); ?></head>
<body class="careers-body">
<?php careers_open(); ?>
<div class="careers-narrow cj-profile">
  <h1 class="hr-card-title" style="font-size:24px">My profile</h1>
  <p class="hr-muted" style="margin-top:0">What you save here is filled in on every new application. With a saved resume you can use <strong>Quick apply</strong>: one click to send.</p>

  <div class="cj-quick-status <?= $hasResume ? 'is-ready' : '' ?>" role="status">
    <i data-lucide="<?= $hasResume ? 'zap' : 'zap-off' ?>"></i>
    <div>
      <strong><?= $hasResume ? 'Quick apply is on' : 'Quick apply is off' ?></strong>
      <p><?= $hasResume
          ? 'Jobs whose questions you have already answered show a Quick apply button. Jobs with new questions open the form with everything else filled in.'
          : 'Upload a resume below to turn it on.' ?></p>
    </div>
  </div>

  <section class="hr-card" id="details">
    <h2 class="hr-card-title">Your details</h2>
    <form method="post" class="hr-form">
      <?= hr_csrf_field() ?><input type="hidden" name="action" value="details">
      <div class="hr-form-row">
        <label class="hr-field"><span>Name</span><input value="<?= hr_e(trim($applicant['first_name'] . ' ' . $applicant['middle_name'] . ' ' . $applicant['last_name'])) ?>" disabled></label>
        <label class="hr-field"><span>Email</span><input value="<?= hr_e($applicant['email']) ?>" disabled></label>
      </div>
      <div class="hr-form-row">
        <label class="hr-field"><span>Mobile number</span><input name="phone" value="<?= hr_e($applicant['phone']) ?>" maxlength="32" inputmode="tel" autocomplete="tel" placeholder="09XX XXX XXXX"></label>
        <label class="hr-field"><span>Date of birth</span><input type="date" name="dob" value="<?= hr_e($applicant['dob']) ?>" autocomplete="bday"></label>
        <label class="hr-field"><span>Gender</span><select name="gender"><?= hr_options(['Male', 'Female', 'Prefer not to say'], $applicant['gender'], true) ?></select></label>
      </div>
      <label class="hr-field"><span>Home address</span><textarea name="address" rows="2" maxlength="500" autocomplete="street-address"><?= hr_e($applicant['address']) ?></textarea></label>
      <div><button class="ui-button ui-button-primary" type="submit">Save details</button></div>
    </form>
  </section>

  <section class="hr-card" id="resume">
    <h2 class="hr-card-title">Resume</h2>
    <?php if ($hasResume): ?>
      <div class="cj-file">
        <i data-lucide="file-text"></i>
        <div><strong><?= hr_e($applicant['resume_name'] ?: 'Resume') ?></strong><small>Updated <?= hr_date($applicant['resume_updated_at']) ?></small></div>
        <a class="ui-action" href="<?= hr_e($fileUrl('resume')) ?>" target="_blank" rel="noopener" data-native-navigation>Open</a>
        <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="resume_remove">
          <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Remove your saved resume?" data-ui-confirm-message="Quick apply turns off until you upload a new one. Applications you already sent keep their copy." data-ui-confirm-accept="Remove">Remove</button></form>
      </div>
    <?php endif; ?>
    <form method="post" enctype="multipart/form-data" class="hr-form" data-native-navigation>
      <?= hr_csrf_field() ?><input type="hidden" name="action" value="resume_upload">
      <label class="hr-field"><span><?= $hasResume ? 'Replace with a new resume' : 'Upload your resume' ?></span>
        <input type="file" name="file" accept=".pdf,.doc,.docx" required><small>PDF or Word, up to 5 MB.</small></label>
      <div><button class="ui-button ui-button-secondary" type="submit"><i data-lucide="upload"></i>Save resume</button></div>
    </form>
  </section>

  <section class="hr-card" id="cover">
    <h2 class="hr-card-title">Cover letter</h2>
    <p class="hr-muted" style="margin-top:0">Optional. Save a typed letter, a PDF or Word file, or both. You can still change it on each application.</p>
    <form method="post" class="hr-form">
      <?= hr_csrf_field() ?><input type="hidden" name="action" value="cover_text">
      <label class="hr-field"><span>Typed cover letter</span><textarea name="cover_letter" rows="6" maxlength="5000" placeholder="Tell us why you'd like to work at ATIERA and what experience you bring."><?= hr_e($applicant['cover_letter_text']) ?></textarea></label>
      <div><button class="ui-button ui-button-secondary" type="submit">Save typed letter</button></div>
    </form>
    <h3 class="hr-section-title">Cover letter file</h3>
    <?php if ($hasCoverFile): ?>
      <div class="cj-file">
        <i data-lucide="file-text"></i>
        <div><strong><?= hr_e($applicant['cover_letter_name'] ?: 'Cover letter') ?></strong><small>Sent with Quick apply</small></div>
        <a class="ui-action" href="<?= hr_e($fileUrl('cover')) ?>" target="_blank" rel="noopener" data-native-navigation>Open</a>
        <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="cover_remove">
          <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Remove your saved cover letter file?" data-ui-confirm-accept="Remove">Remove</button></form>
      </div>
    <?php endif; ?>
    <form method="post" enctype="multipart/form-data" class="hr-form" data-native-navigation>
      <?= hr_csrf_field() ?><input type="hidden" name="action" value="cover_upload">
      <label class="hr-field"><span><?= $hasCoverFile ? 'Replace the file' : 'Upload a file' ?></span>
        <input type="file" name="file" accept=".pdf,.doc,.docx" required><small>PDF or Word, up to 5 MB.</small></label>
      <div><button class="ui-button ui-button-secondary" type="submit"><i data-lucide="upload"></i>Save file</button></div>
    </form>
  </section>

  <section class="hr-card" id="answers">
    <h2 class="hr-card-title">Saved answers</h2>
    <?php if (!$saved): ?>
      <p class="hr-muted" style="margin:0">Your screening answers are saved here after you apply. When another job asks the same question, the answer is filled in for you.</p>
    <?php else: ?>
      <p class="hr-muted" style="margin-top:0">Used when a job asks the same question. Clear an answer or tick Remove to forget it.</p>
      <form method="post" class="hr-form">
        <?= hr_csrf_field() ?><input type="hidden" name="action" value="answers">
        <?php foreach ($saved as $i => $row): ?>
          <div class="cj-answer-row">
            <input type="hidden" name="answers[<?= $i ?>][q]" value="<?= hr_e($row['q']) ?>">
            <label class="hr-field"><span><?= hr_e($row['q']) ?></span><input name="answers[<?= $i ?>][a]" value="<?= hr_e($row['a']) ?>" maxlength="1000"></label>
            <label class="hr-check"><input type="checkbox" name="answers[<?= $i ?>][remove]" value="1"><span>Remove</span></label>
          </div>
        <?php endforeach; ?>
        <div><button class="ui-button ui-button-secondary" type="submit">Save answers</button></div>
      </form>
    <?php endif; ?>
  </section>
</div>
<?php careers_close(); ?>
<script>if (window.lucide) { lucide.createIcons(); }</script>
</body>
</html>
