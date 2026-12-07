<?php
require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
/**
 * Public check of a document issued through Self-Service (COE or payslip copy).
 * A bank or employer enters the verification code printed on the document. Only what is already
 * printed on the document is confirmed (type, name, issue date); salary and pay amounts are not shown.
 * Codes are random (40 bits) and lookups are rate limited per session and per address.
 */
require_once __DIR__ . '/../../app/Support/system/hr.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$code = strtoupper(preg_replace('/[^A-Fa-f0-9]/', '', hr_get('code')));
$result = null;
$limited = false;
if ($code !== '') {
    $now = time();
    $_SESSION['verify_hits'] = array_values(array_filter($_SESSION['verify_hits'] ?? [], static fn ($t) => $t > $now - 600));
    $_SESSION['verify_hits'][] = $now;
    // Per session and per address (app/Support/system/rate-limit.php): without a cookie every request is a new session.
    require_once APP_ROOT . '/app/Support/system/rate-limit.php';
    $limited = count($_SESSION['verify_hits']) > 20 || app_rate_limited('document_verify', 60, 600);
    if (!$limited && strlen($code) === 10) {
        $result = hr_one("SELECT r.doc_type, r.processed_at, r.status, CONCAT(e.first_name, ' ', e.last_name) AS name, pp.name AS period_name
                            FROM document_requests r JOIN employees e ON e.employee_id = r.employee_id
                            LEFT JOIN payroll_periods pp ON pp.period_id = r.period_id
                           WHERE r.verification_code = ? AND r.doc_type IN ('COE', 'PayslipCopy')", [$code]);
    }
}
$types = ['COE' => 'Certificate of Employment', 'PayslipCopy' => 'Payslip copy'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Verify a document | ATIERA Hotel &amp; Restaurant</title>
<meta name="robots" content="noindex">
<?php include APP_ROOT . '/resources/views/partials/assets.php'; ?>
<link rel="stylesheet" href="<?= hr_e(app_url('/assets/css/hr-modules.css')) ?>">
</head>
<body class="careers-body">
<main class="careers-main" style="max-width:560px">
  <p style="text-align:center"><img src="<?= hr_e(app_url('/picture/logo2.png')) ?>" alt="" width="48" height="48"><br><strong>ATIERA Hotel &amp; Restaurant</strong></p>
  <section class="hr-card">
    <h1 class="hr-card-title">Verify a document</h1>
    <p class="hr-muted" style="margin-top:0">Enter the verification code printed at the bottom of a Certificate of Employment or payslip copy.</p>
    <form method="get" class="hr-form">
      <label class="hr-field"><span>Verification code</span><input name="code" value="<?= hr_e($code) ?>" maxlength="12" required autocomplete="off" placeholder="10 characters, for example 3FA91C07BE"></label>
      <div><button class="ui-button ui-button-primary" type="submit">Verify</button></div>
    </form>
    <?php if ($limited): ?>
      <div class="hr-alert hr-alert-warning" style="margin-top:16px">Too many checks. Please wait a few minutes.</div>
    <?php elseif ($code !== '' && $result && $result['status'] === 'Ready'): ?>
      <div class="hr-alert hr-alert-success" style="margin-top:16px"><strong>Valid document.</strong>
        <?= hr_e($types[$result['doc_type']]) ?><?= $result['period_name'] ? ' (' . hr_e($result['period_name']) . ')' : '' ?> issued to <strong><?= hr_e($result['name']) ?></strong>
        on <?= hr_date($result['processed_at'], 'F j, Y') ?> by ATIERA Hotel &amp; Restaurant Human Resources.</div>
    <?php elseif ($code !== ''): ?>
      <div class="hr-alert hr-alert-danger" style="margin-top:16px"><strong>Not found.</strong> No document was issued with this code. Check the code, or contact ATIERA Human Resources.</div>
    <?php endif; ?>
  </section>
</main>
</body>
</html>
