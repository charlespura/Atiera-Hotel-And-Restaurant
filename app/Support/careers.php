<?php
/**
 * Public careers portal: job list, applicant accounts, applications.
 * Applicants are NOT staff users: separate table (applicants), separate session name,
 * no sidebar, no RBAC roles.
 */
require_once __DIR__ . '/hr.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('ATIERA_CAREERS');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    session_start();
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
        hr_redirect(hr3_url('/careers/account.php?next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '')));
    }
    if (!$applicant['email_verified_at']) {
        hr_flash('warning', 'Please verify your email address first.');
        hr_redirect(hr3_url('/careers/account.php?action=verify-pending'));
    }
    return $applicant;
}

/** Simple rate limit per session: $max attempts per $seconds for $key. */
function careers_rate_limited(string $key, int $max = 5, int $seconds = 600): bool
{
    $now = time();
    $hits = array_filter($_SESSION['rate'][$key] ?? [], static fn ($t) => $t > $now - $seconds);
    $hits[] = $now;
    $_SESSION['rate'][$key] = $hits;
    return count($hits) > $max;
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
        $main = hr_main();
        $facts['benefits'] = array_column(hr_all('SELECT name FROM benefit_plans WHERE is_active = 1 ORDER BY name LIMIT 4'), 'name');
        $paidLeave = array_column(hr_all("SELECT leave_name FROM $main.leave_types WHERE is_paid = 1 AND leave_name IN ('Vacation Leave', 'Sick Leave', 'Service Incentive Leave') ORDER BY leave_type_id"), 'leave_name');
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
    echo '<link rel="icon" type="image/png" href="' . hr_e(hr3_url('/picture/logo2.png')) . '">';
    include HR3_ROOT . '/resources/views/partials/assets.php';
    echo '<script src="https://unpkg.com/lucide@latest"></script>';
    $css = HR3_PUBLIC_ROOT . '/assets/css/hr-modules.css';
    echo '<link rel="stylesheet" href="' . hr_e(hr3_url('/assets/css/hr-modules.css')) . '?v=' . (is_file($css) ? filemtime($css) : 1) . '">';
}

function careers_open(): void
{
    $applicant = careers_applicant();
    echo '<header class="careers-header"><a class="careers-brand" href="' . hr_e(hr3_url('/careers/index.php')) . '">'
        . '<img src="' . hr_e(hr3_url('/picture/logo2.png')) . '" alt="">ATIERA <span>Hotel &amp; Restaurant Careers</span></a>'
        . '<nav class="careers-nav" aria-label="Careers">'
        . '<a class="ui-action" href="' . hr_e(hr3_url('/careers/index.php')) . '">Jobs</a>';
    if ($applicant) {
        echo '<a class="ui-action" href="' . hr_e(hr3_url('/careers/my-applications.php')) . '">My applications</a>'
            . '<form method="post" action="' . hr_e(hr3_url('/careers/account.php')) . '" class="hr-inline-form">' . hr_csrf_field()
            . '<input type="hidden" name="action" value="logout"><button class="ui-action" type="submit">Sign out</button></form>';
    } else {
        echo '<a class="ui-action ui-action-edit" href="' . hr_e(hr3_url('/careers/account.php')) . '">Sign in / Register</a>';
    }
    echo '<button type="button" class="ui-action" data-theme-toggle aria-pressed="false"><span data-theme-label>Dark mode</span></button>';
    echo '</nav></header><main class="careers-main" id="main">';
    hr_render_flashes();
}

function careers_close(): void
{
    echo '</main><footer class="careers-footer">ATIERA Hotel &amp; Restaurant · Your information is handled under the Data Privacy Act of 2012 (RA 10173).'
        . ' <a class="hr-link" href="' . hr_e(hr3_url('/index.php')) . '">Staff sign in</a></footer>';
}
