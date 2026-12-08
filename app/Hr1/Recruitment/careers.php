<?php
/**
 * Public careers portal: job list, applicant accounts, applications.
 * Applicants are NOT staff users: separate table (applicants), separate session name,
 * no sidebar, no RBAC roles.
 */
require_once dirname(__DIR__, 2) . '/Support/system/hr.php';
require_once dirname(__DIR__, 2) . '/Support/system/rate-limit.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('ATIERA_CAREERS');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    session_start();
}
$_SESSION['careers_upload_pending_bytes'] = 0;
$_SESSION['careers_upload_pending_count'] = 0;

/** Applicants are signed out after this many seconds without activity. */
const CAREERS_IDLE_SECONDS = 900;
/** The "Are you still there?" warning shows this many seconds before sign-out. */
const CAREERS_IDLE_WARNING_SECONDS = 120;

// Server-side idle check. The browser also pings account.php?action=keepalive while the
// applicant is typing or scrolling, so a long form never times out while in use.
if (!empty($_SESSION['applicant_id'])) {
    $careersLastActivity = (int) ($_SESSION['careers_last_activity'] ?? time());
    if (time() - $careersLastActivity > CAREERS_IDLE_SECONDS) {
        unset($_SESSION['applicant_id'], $_SESSION['careers_last_activity']);
        session_regenerate_id(true);
        hr_flash('info', 'You were signed out after ' . intdiv(CAREERS_IDLE_SECONDS, 60) . ' minutes without activity. Sign in again to continue.');
    } else {
        $_SESSION['careers_last_activity'] = time();
    }
    unset($careersLastActivity);
}

/** Documents a new hire must provide. Recruiters can mark any of them Waived. */
const CAREERS_REQUIRED_DOCS = [
    'NBI' => 'NBI clearance',
    'SSS' => 'SSS number / E-1 form',
    'PhilHealth' => 'PhilHealth number / MDR',
    'PagIBIG' => 'Pag-IBIG MID number',
    'TIN' => 'TIN (BIR Form 1902 or ID)',
    'BirthCertificate' => 'PSA birth certificate',
    'Medical' => 'Medical certificate',
    'Photo' => '2x2 ID photo',
];
/** Documents that also carry an ID number, copied to the employee's government IDs on hire. */
const CAREERS_ID_DOCS = ['SSS' => 'sss_no', 'PhilHealth' => 'philhealth_no', 'PagIBIG' => 'pagibig_no', 'TIN' => 'tin'];

function careers_applicant(): ?array
{
    $id = $_SESSION['applicant_id'] ?? null;
    if (!$id) {
        return null;
    }
    $applicant = hr_one('SELECT * FROM applicants WHERE applicant_id = ?', [$id]);
    if (!$applicant) {
        unset($_SESSION['applicant_id']);
    }
    return $applicant;
}

function careers_require_login(): array
{
    $applicant = careers_applicant();
    if (!$applicant) {
        hr_redirect(app_url('/careers/account.php?next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '')));
    }
    if (!$applicant['email_verified_at']) {
        hr_flash('warning', 'Please verify your email address first.');
        hr_redirect(app_url('/careers/account.php?action=verify-pending'));
    }
    return $applicant;
}

/* ---------------------------------------------------------------------
 * Saved profile (Quick apply): resume, cover letter and screening answers
 * ------------------------------------------------------------------- */

/** File types accepted for resumes and cover letters. */
const CAREERS_DOC_TYPES = ['pdf', 'docx'];

/** Applicant storage and request limits for the public careers portal. */
function careers_check_upload_budget(int $incomingBytes): void
{
    $applicantId = (string) ($_SESSION['applicant_id'] ?? '');
    if ($applicantId === '') {
        throw new RuntimeException('Sign in to the careers portal before uploading a file.');
    }
    if (app_rate_limited('careers_upload', 20, 3600)) {
        throw new RuntimeException('You have uploaded the maximum number of files for this hour. Please try again later.');
    }
    $rows = hr_all(
        "SELECT path FROM (
             SELECT resume_path AS path FROM applicants WHERE applicant_id = ?
             UNION ALL SELECT cover_letter_path FROM applicants WHERE applicant_id = ?
             UNION ALL SELECT resume_path FROM applications WHERE applicant_id = ?
             UNION ALL SELECT cover_letter_path FROM applications WHERE applicant_id = ?
             UNION ALL SELECT d.file_path FROM applicant_documents d JOIN applications a ON a.application_id = d.application_id WHERE a.applicant_id = ?
         ) files WHERE path IS NOT NULL AND path <> ''",
        [$applicantId, $applicantId, $applicantId, $applicantId, $applicantId]
    );
    $paths = array_values(array_unique(array_column($rows, 'path')));
    $storedBytes = 0;
    foreach ($paths as $relative) {
        if (careers_is_private_path((string) $relative) && is_file(hr_private_path((string) $relative))) {
            $storedBytes += (int) filesize(hr_private_path((string) $relative));
        }
    }
    $pending = (int) ($_SESSION['careers_upload_pending_bytes'] ?? 0);
    $pendingCount = (int) ($_SESSION['careers_upload_pending_count'] ?? 0);
    if (count($paths) + $pendingCount >= 20) {
        throw new RuntimeException('You can keep up to 20 files in your careers account. Remove an old file before uploading another.');
    }
    if ($storedBytes + $pending + max(0, $incomingBytes) > 30 * 1048576) {
        throw new RuntimeException('Your careers files can use up to 30 MB in total. Remove an old file or choose a smaller file.');
    }
    $_SESSION['careers_upload_pending_bytes'] = $pending + max(0, $incomingBytes);
    $_SESSION['careers_upload_pending_count'] = $pendingCount + 1;
}

/** Store an uploaded resume or cover letter. Returns [private path, original file name]. */
function careers_store_document($file, string $folder): array
{
    careers_check_upload_budget((int) ($file['size'] ?? 0));
    $path = hr_store_upload($file, $folder, CAREERS_DOC_TYPES);
    $name = preg_replace('/[^\pL\pN ._()-]/u', '_', basename((string) ($file['name'] ?? 'document')));
    return [$path, mb_substr($name, 0, 120)];
}

/** Valid private path written by hr_store_upload (folder/year/random.ext)? */
function careers_is_private_path(?string $relative): bool
{
    return is_string($relative) && preg_match('~^[a-z]+/\d{4}/[a-f0-9]{32}\.(pdf|docx?)$~', $relative) === 1;
}

/**
 * Copy a saved profile file for one application. Each application keeps its own copy, so
 * replacing or deleting the saved file later never changes what was already sent.
 */
function careers_copy_document(string $relative, string $folder): string
{
    if (!careers_is_private_path($relative) || !is_file(hr_private_path($relative))) {
        throw new RuntimeException('Your saved file is missing. Please upload it again.');
    }
    careers_check_upload_budget((int) filesize(hr_private_path($relative)));
    $folder = preg_replace('/[^a-z]/', '', $folder);
    $copy = $folder . '/' . date('Y') . '/' . bin2hex(random_bytes(16)) . '.' . pathinfo($relative, PATHINFO_EXTENSION);
    $target = hr_private_path($copy);
    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
        throw new RuntimeException('Upload storage is not writable. Please try again later.');
    }
    if (!copy(hr_private_path($relative), $target)) {
        throw new RuntimeException('Could not attach your saved file. Please try again.');
    }
    return $copy;
}

function careers_delete_document(?string $relative): void
{
    if (careers_is_private_path($relative) && is_file(hr_private_path($relative))) {
        @unlink(hr_private_path($relative));
    }
}

/** Questions match across jobs when the text is the same, ignoring case and extra spaces. */
function careers_answer_key(string $question): string
{
    return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $question)));
}

/** Saved answers as [normalized question => ['q' => question, 'a' => answer]]. */
function careers_saved_answers(array $applicant): array
{
    $saved = [];
    foreach (json_decode((string) ($applicant['saved_answers'] ?? ''), true) ?: [] as $question => $answer) {
        if (is_string($answer) && trim($answer) !== '') {
            $saved[careers_answer_key((string) $question)] = ['q' => (string) $question, 'a' => $answer];
        }
    }
    return $saved;
}

/** The saved answer for a screening question, or ''. */
function careers_saved_answer(array $saved, string $question): string
{
    return $saved[careers_answer_key($question)]['a'] ?? '';
}

/** Merge new answers into the applicant's saved answers (newest answer wins). */
function careers_remember_answers(array $applicant, array $answers): void
{
    $merged = [];
    foreach (careers_saved_answers($applicant) as $key => $row) {
        $merged[$key] = $row;
    }
    foreach ($answers as $question => $answer) {
        $merged[careers_answer_key((string) $question)] = ['q' => (string) $question, 'a' => (string) $answer];
    }
    $json = [];
    foreach (array_slice($merged, -100, null, true) as $row) { // keep the 100 most recent
        $json[$row['q']] = $row['a'];
    }
    hr_exec(
        'UPDATE applicants SET saved_answers = ? WHERE applicant_id = ?',
        [json_encode($json, JSON_UNESCAPED_UNICODE), $applicant['applicant_id']]
    );
}

/**
 * Can this applicant send this job with one click?
 * Returns ['ready' => bool, 'missing' => [what is still needed], 'answers' => [question => saved answer]].
 */
function careers_quick_apply_status(array $applicant, array $questions): array
{
    $missing = [];
    if (!careers_is_private_path($applicant['resume_path'] ?? null)) {
        $missing[] = 'a saved resume';
    }
    $saved = careers_saved_answers($applicant);
    $answers = [];
    $unanswered = 0;
    foreach ($questions as $question) {
        $answer = careers_saved_answer($saved, (string) $question['q']);
        if ($answer === '') {
            $unanswered++;
        }
        $answers[$question['q']] = $answer;
    }
    if ($unanswered) {
        $missing[] = $unanswered === 1 ? '1 new screening question' : "$unanswered new screening questions";
    }
    return ['ready' => !$missing, 'missing' => $missing, 'answers' => $answers];
}

/** Simple rate limit per session: $max attempts per $seconds for $key. */
function careers_rate_limited(string $key, int $max = 5, int $seconds = 600): bool
{
    // Per browser session (the visitor's own count) and per IP address in the database (app/Support/system/rate-limit.php):
    // a script that drops its cookie gets a new session every time, but not a new address. Many guests can share
    // one address (hotel Wi-Fi), so the address may make four times as many attempts.
    require_once dirname(__DIR__, 2) . '/Support/system/rate-limit.php';
    $now = time();
    $hits = array_filter($_SESSION['rate'][$key] ?? [], static fn ($t) => $t > $now - $seconds);
    $hits[] = $now;
    $_SESSION['rate'][$key] = $hits;
    return count($hits) > $max || app_rate_limited('careers_' . $key, $max * 4, $seconds);
}

/** Published postings that are open today. */
function careers_open_postings(): array
{
    return hr_all(
        "SELECT jp.*, jr.department_id, d.name AS department_name, ct.name AS contract_name, jr.salary_min, jr.salary_max, jr.slots
           FROM job_postings jp
           JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
           LEFT JOIN departments d ON d.department_id = jr.department_id
           LEFT JOIN contract_types ct ON ct.contract_type_id = jr.contract_type_id
          WHERE jp.status = 'Published' AND jp.opens_at <= CURDATE() AND (jp.closes_at IS NULL OR jp.closes_at >= CURDATE())
          ORDER BY jp.opens_at DESC"
    );
}

/** "Posted today" / "Posted 3 days ago". */
function careers_posted(?string $date): string
{
    if (!$date) {
        return '';
    }
    $days = (int) floor((strtotime(date('Y-m-d')) - strtotime($date)) / 86400);
    return $days <= 0 ? 'Posted today' : ($days === 1 ? 'Posted yesterday' : "Posted $days days ago");
}

/** "Closes in 5 days" / "Closes today" / '' when there is no closing date. */
function careers_closing(?string $date): string
{
    if (!$date) {
        return '';
    }
    $days = (int) floor((strtotime($date) - strtotime(date('Y-m-d'))) / 86400);
    return $days <= 0 ? 'Closes today' : ($days === 1 ? 'Closes tomorrow' : "Closes in $days days");
}

/** Company facts for the careers page, read from the HR system itself (HR2/HR3/HR4 data). */
function careers_company_facts(): array
{
    $facts = ['benefits' => [], 'courses' => 0, 'departments' => 0];
    try {
        $facts['benefits'] = array_column(hr_all('SELECT name FROM benefit_plans WHERE is_active = 1 ORDER BY name LIMIT 4'), 'name');
        $paidLeave = array_column(hr_all("SELECT leave_name FROM leave_types WHERE is_paid = 1 AND leave_name IN ('Vacation Leave', 'Sick Leave', 'Service Incentive Leave') ORDER BY leave_type_id"), 'leave_name');
        if ($paidLeave) {
            $facts['benefits'][] = 'Paid ' . strtolower(implode(', ', $paidLeave));
        }
        $facts['benefits'][] = 'SSS, PhilHealth and Pag-IBIG contributions';
        $facts['courses'] = (int) hr_val("SELECT COUNT(*) FROM courses WHERE status = 'Published'");
        $facts['departments'] = (int) hr_val('SELECT COUNT(DISTINCT jr.department_id) FROM job_postings jp JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id WHERE jp.status = \'Published\'');
    } catch (Throwable $error) {
        error_log('Careers company facts failed: ' . $error->getMessage());
    }
    return $facts;
}

/** The hiring steps an applicant goes through (matches the HR1 pipeline). */
const CAREERS_STEPS = [
    ['Apply online', 'Create an account, upload your resume and answer a few questions.'],
    ['Screening', 'Our recruiters review your application, usually within a week.'],
    ['Interview', 'Meet the team on site, online or by phone.'],
    ['Job offer', 'Review and accept your offer right here on the careers portal.'],
    ['Requirements', 'Upload your NBI clearance, SSS, PhilHealth, Pag-IBIG, TIN and medical.'],
    ['First day', 'Get your staff login, schedule and onboarding checklist.'],
];

/** Applicant-facing progress steps. */
const CAREERS_PROGRESS = ['Applied', 'Review', 'Interview', 'Offer', 'Requirements', 'Hired'];

/** [current step index, closed?] for an application stage. $reached = stages from its history. */
function careers_progress(string $stage, bool $offerAccepted = false, array $reached = []): array
{
    $index = static fn (string $s): int => match ($s) {
        'New' => 0, 'Screening', 'Shortlisted', 'Assessment' => 1, 'Interview' => 2, 'Offer' => 3, 'Hired' => 5, default => 0,
    };
    $closed = in_array($stage, ['Rejected', 'Withdrawn'], true);
    if ($closed) {
        return [max(array_map($index, $reached ?: ['New'])), true];
    }
    return [$stage === 'Offer' && $offerAccepted ? 4 : $index($stage), false];
}

/** The horizontal progress stepper shown on My applications. */
function careers_progress_bar(string $stage, bool $offerAccepted = false, array $reached = []): string
{
    [$current, $closed] = careers_progress($stage, $offerAccepted, $reached);
    $finished = $closed || $stage === 'Hired';
    $html = '<ol class="cj-progress' . ($closed ? ' is-closed' : '') . '" aria-label="Application progress">';
    foreach (CAREERS_PROGRESS as $i => $label) {
        $class = $i < $current || ($i === $current && $finished) ? 'is-done' : ($i === $current ? 'is-current' : '');
        $html .= '<li class="' . $class . '"' . ($i === $current && !$finished ? ' aria-current="step"' : '') . '>' . hr_e($label) . '</li>';
    }
    return $html . '</ol>';
}

function careers_next_reference(): string
{
    $year = date('Y');
    $count = (int) hr_val("SELECT COUNT(*) FROM applications WHERE reference_no LIKE ?", ["APP-$year-%"]);
    do {
        $count++;
        $reference = sprintf('APP-%s-%05d', $year, $count);
    } while (hr_val('SELECT 1 FROM applications WHERE reference_no = ?', [$reference]));
    return $reference;
}

/** <head> contents for careers pages. */
function careers_head(string $title): void
{
    echo '<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>' . hr_e($title) . ' | ATIERA Careers</title>';
    echo '<link rel="icon" type="image/png" href="' . hr_e(app_url('/picture/logo2.png')) . '">';
    include APP_ROOT . '/resources/views/partials/assets.php';
    echo '<script src="https://unpkg.com/lucide@latest"></script>';
    $css = APP_PUBLIC_ROOT . '/assets/css/hr-modules.css';
    echo '<link rel="stylesheet" href="' . hr_e(app_url('/assets/css/hr-modules.css')) . '?v=' . (is_file($css) ? filemtime($css) : 1) . '">';
}

function careers_open(): void
{
    $applicant = careers_applicant();
    echo '<header class="careers-header"><a class="careers-brand" href="' . hr_e(app_url('/careers/index.php')) . '">'
        . '<img src="' . hr_e(app_url('/picture/logo2.png')) . '" alt="">ATIERA <span>Hotel &amp; Restaurant Careers</span></a>'
        . '<nav class="careers-nav" aria-label="Careers">'
        . '<a class="ui-action" href="' . hr_e(app_url('/careers/index.php')) . '">Jobs</a>';
    if ($applicant) {
        echo '<a class="ui-action" href="' . hr_e(app_url('/careers/my-applications.php')) . '">My applications</a>'
            . '<a class="ui-action" href="' . hr_e(app_url('/careers/profile.php')) . '">My profile</a>'
            . '<form method="post" action="' . hr_e(app_url('/careers/account.php')) . '" class="hr-inline-form" data-careers-logout>' . hr_csrf_field()
            . '<input type="hidden" name="action" value="logout"><button class="ui-action" type="submit">Sign out</button></form>';
    } else {
        echo '<a class="ui-action ui-action-edit" href="' . hr_e(app_url('/careers/account.php')) . '">Sign in / Register</a>';
    }
    echo '<button type="button" class="ui-action" data-theme-toggle aria-pressed="false"><span data-theme-label>Dark mode</span></button>';
    echo '</nav></header><main class="careers-main" id="main">';
    hr_render_flashes();
}

function careers_close(): void
{
    echo '</main><footer class="careers-footer">ATIERA Hotel &amp; Restaurant · Your information is handled under the Data Privacy Act of 2012 (RA 10173).</footer>';
    if (!empty($_SESSION['applicant_id'])) {
        careers_idle_timer();
    }
}

/**
 * Auto sign-out for signed-in applicants. Shows "Are you still there?" before signing out,
 * keeps the server session alive while the applicant is active, and shares the timer
 * across open tabs (activity in one tab keeps the others signed in).
 */
function careers_idle_timer(): void
{
    $config = json_encode([
        'idle' => CAREERS_IDLE_SECONDS * 1000,
        'warn' => CAREERS_IDLE_WARNING_SECONDS * 1000,
        'ping' => app_url('/careers/account.php?action=keepalive'),
    ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    ?>
<div id="careers-idle" class="ui-modal ui-modal-confirm hidden" data-ui-modal data-ui-modal-static aria-labelledby="careers-idle-title" aria-describedby="careers-idle-text">
  <div class="ui-modal-panel">
    <h2 id="careers-idle-title">Are you still there?</h2>
    <p id="careers-idle-text">For your privacy, you will be signed out in <strong data-idle-countdown>2:00</strong> because there has been no activity. Anything you typed on this page will be lost.</p>
    <div class="ui-modal-footer">
      <button type="button" class="ui-button ui-button-secondary" data-idle-signout>Sign out now</button>
      <button type="button" class="ui-button ui-button-primary" data-idle-stay data-ui-modal-initial-focus>Stay signed in</button>
    </div>
  </div>
</div>
<script>
(() => {
  const config = <?= $config ?>;
  const KEY = 'atieraCareersLastActivity';
  const modal = document.getElementById('careers-idle');
  const countdown = modal.querySelector('[data-idle-countdown]');
  let last = Date.now();
  let lastPing = Date.now();
  let leaving = false;

  const save = (time) => { try { localStorage.setItem(KEY, String(time)); } catch (e) {} };
  const shared = () => { try { return Math.max(last, Number(localStorage.getItem(KEY)) || 0); } catch (e) { return last; } };
  const warningOpen = () => !modal.classList.contains('hidden');

  const ping = () => {
    lastPing = Date.now();
    fetch(config.ping, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then((response) => response.json())
      .then((data) => { if (!data.signedIn && !leaving) { leaving = true; window.location.reload(); } })
      .catch(() => {});
  };
  const activity = () => {
    if (warningOpen() || Date.now() - last < 5000) return; // only "Stay signed in" closes the warning
    last = Date.now();
    save(last);
    if (last - lastPing > 60000) ping();
  };
  const signOut = () => {
    if (leaving) return;
    leaving = true;
    const form = document.querySelector('form[data-careers-logout]');
    if (!form) { window.location.reload(); return; }
    const reason = document.createElement('input');
    reason.type = 'hidden'; reason.name = 'reason'; reason.value = 'idle';
    const next = document.createElement('input');
    next.type = 'hidden'; next.name = 'next'; next.value = window.location.pathname + window.location.search;
    form.append(reason, next);
    form.submit();
  };
  const stay = () => {
    modal.classList.add('hidden');
    last = Date.now();
    save(last);
    ping();
  };

  save(last); // a page load counts as activity
  ['pointerdown', 'pointermove', 'keydown', 'scroll', 'touchstart', 'wheel'].forEach((name) => {
    window.addEventListener(name, activity, { passive: true, capture: true });
  });
  modal.querySelector('[data-idle-stay]').addEventListener('click', stay);
  modal.querySelector('[data-idle-signout]').addEventListener('click', signOut);
  modal.addEventListener('keydown', (event) => { if (event.key === 'Escape') stay(); });

  setInterval(() => {
    const idle = Date.now() - shared();
    if (idle >= config.idle) {
      signOut();
    } else if (idle >= config.idle - config.warn) {
      const seconds = Math.ceil((config.idle - idle) / 1000);
      countdown.textContent = Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
      if (!warningOpen()) {
        modal.classList.remove('hidden');
        modal.querySelector('[data-idle-stay]').focus();
      }
    } else if (warningOpen()) {
      modal.classList.add('hidden'); // the applicant is active in another tab
    }
  }, 1000);
})();
</script>
<?php
}
