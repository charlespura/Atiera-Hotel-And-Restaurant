<?php
/**
 * Self-Service document requests: Certificate of Employment (COE), BIR Form 2316 and payslip copies.
 *   Employee:  requests a document (document.request, own).
 *   HR:        issues or rejects it (document.manage). A COE and a payslip copy are generated with a
 *              verification code that anyone can check at /verify/document.php. BIR 2316 is uploaded
 *              by HR as the signed PDF (year-end tax adjustment is not computed by this system).
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr4.php';
hr_require_any('document.request', 'document.manage');

const DOC_TYPES = ['COE' => 'Certificate of Employment', 'BIR2316' => 'BIR Form 2316', 'PayslipCopy' => 'Payslip copy'];
$me = hr_me();

function doc_request(string $id): ?array
{
    return hr_one("SELECT r.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.department_id, e.user_id
                     FROM document_requests r JOIN employees e ON e.employee_id = r.employee_id WHERE r.request_id = ?", [$id]);
}

/** Owner or document staff with scope over the employee. */
function doc_can_see(array $request, array $me): bool
{
    return $request['employee_id'] === $me['employee_id'] || hr_can('document.manage', hr_target($request));
}

/** The released payslip a payslip-copy request points to. */
function doc_payslip(array $request): ?array
{
    $id = hr_val("SELECT ps.payslip_id FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                   WHERE ps.employee_id = ? AND ps.period_id = ? AND pp.status = 'Released'", [$request['employee_id'], (string) $request['period_id']]);
    return $id ? hr4_payslip($id) : null;
}

function doc_verify_line(array $request): string
{
    return '<p style="margin-top:28px;font-size:12px;color:#555">Verification code <strong>' . hr_e($request['verification_code']) . '</strong> · check at '
        . hr_e(hr_absolute_url('/verify/document.php')) . '</p>';
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    if ($action === 'request') {
        hr_require('document.request');
        $type = hr_in('doc_type');
        $purpose = mb_substr(hr_in('purpose'), 0, 255);
        $taxYear = $type === 'BIR2316' ? (int) hr_in('tax_year') : null;
        $periodId = $type === 'PayslipCopy' ? hr_in('period_id') : null;
        $error = null;
        if (empty($me['employee_id'])) {
            $error = 'Your account is not linked to an employee record. Please contact HR.';
        } elseif (!isset(DOC_TYPES[$type])) {
            $error = 'Choose a document.';
        } elseif ($purpose === '') {
            $error = 'Tell HR what the document is for (for example: bank loan, visa application).';
        } elseif ($type === 'BIR2316' && ($taxYear < 2000 || $taxYear > (int) date('Y'))) {
            $error = 'Choose the tax year.';
        } elseif ($type === 'PayslipCopy' && !hr_val("SELECT 1 FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id WHERE ps.employee_id = ? AND ps.period_id = ? AND pp.status = 'Released'", [$me['employee_id'], (string) $periodId])) {
            $error = 'Choose a released payroll period.';
        } elseif (hr_val("SELECT 1 FROM document_requests WHERE employee_id = ? AND doc_type = ? AND status = 'Pending' AND (tax_year <=> ?) AND (period_id <=> ?)", [$me['employee_id'], $type, $taxYear, $periodId])) {
            $error = 'You already have a pending request for this document.';
        }
        if ($error) {
            hr_flash('danger', $error);
        } else {
            $id = hr_uuid();
            hr_exec(
                'INSERT INTO document_requests (request_id, employee_id, doc_type, purpose, include_salary, tax_year, period_id) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$id, $me['employee_id'], $type, $purpose, $type === 'COE' && hr_in('include_salary') === '1' ? 1 : 0, $taxYear, $periodId]
            );
            hr_notify_permission(
                'document.manage',
                $me['department_id'],
                'document_requests',
                $id,
                'Document request',
                $me['name'] . ' requested a ' . DOC_TYPES[$type] . ($taxYear ? " ($taxYear)" : '') . ' for: ' . $purpose . '.'
            );
            hr_flash('success', DOC_TYPES[$type] . ' requested. You will get a notification when it is ready.');
        }
    }

    if ($action === 'cancel') {
        $request = doc_request(hr_in('request_id'));
        if (!$request || $request['employee_id'] !== $me['employee_id'] || $request['status'] !== 'Pending') {
            hr_flash('warning', 'Only your own pending requests can be cancelled.');
        } else {
            hr_exec("UPDATE document_requests SET status = 'Cancelled' WHERE request_id = ? AND status = 'Pending'", [$request['request_id']]);
            hr_flash('info', 'Request cancelled.');
        }
    }

    if (in_array($action, ['issue', 'reject'], true)) {
        $request = doc_request(hr_in('request_id'));
        if (!$request || $request['status'] !== 'Pending') {
            hr_flash('warning', 'This request is no longer pending.');
            hr_redirect(hr_self());
        }
        hr_require('document.manage', hr_target($request));
        $note = mb_substr(hr_in('note'), 0, 500);
        if ($request['employee_id'] === $me['employee_id']) {
            hr_flash('danger', 'Another HR person must issue your own documents.');
            hr_redirect(hr_self());
        }
        if ($action === 'reject') {
            if ($note === '') {
                hr_flash('danger', 'Add a short note so the employee knows why it was rejected.');
                hr_redirect(hr_self());
            }
            hr_exec("UPDATE document_requests SET status = 'Rejected', processed_by = ?, processed_at = NOW(), note = ? WHERE request_id = ?", [$me['user_id'], $note, $request['request_id']]);
            $message = DOC_TYPES[$request['doc_type']] . " request rejected: $note";
        } else {
            $file = null;
            $data = null;
            if ($request['doc_type'] === 'BIR2316') {
                try {
                    $file = hr_store_upload($_FILES['file'] ?? null, 'documents', ['pdf']);
                } catch (RuntimeException $error) {
                    hr_flash('danger', 'BIR 2316: ' . $error->getMessage());
                    hr_redirect(hr_self());
                }
            } elseif ($request['doc_type'] === 'COE') {
                $employee = hr_employee($request['employee_id']);
                // The certificate text is kept exactly as issued, even if the employee's record changes later.
                $data = json_encode([
                    'full_name' => $employee['full_name'], 'position' => $employee['position_title'], 'department' => $employee['department_name'],
                    'hire_date' => $employee['hire_date'], 'end_date' => $employee['end_date'] ?? null,
                    'salary' => $request['include_salary'] ? (float) $employee['salary_amount'] : null,
                    'purpose' => $request['purpose'], 'issued_by' => $me['name'], 'issued_on' => date('Y-m-d'),
                ], JSON_UNESCAPED_UNICODE);
            } elseif (!doc_payslip($request)) {
                hr_flash('danger', 'That payslip is no longer available.');
                hr_redirect(hr_self());
            }
            hr_exec(
                "UPDATE document_requests SET status = 'Ready', file_path = ?, issued_data = ?, verification_code = ?, processed_by = ?, processed_at = NOW(), note = ?
                      WHERE request_id = ? AND status = 'Pending'",
                [$file, $data, strtoupper(bin2hex(random_bytes(5))), $me['user_id'], $note ?: null, $request['request_id']]
            );
            $message = 'Your ' . DOC_TYPES[$request['doc_type']] . ' is ready. Open Self-Service → Documents to view or download it.';
        }
        hr_audit('hr2.document.' . $action, ['request_id' => $request['request_id'], 'doc_type' => $request['doc_type']], $request['user_id']);
        if ($request['user_id']) {
            hr_notify(
                'employee',
                $request['user_id'],
                null,
                'document_requests',
                $request['request_id'],
                DOC_TYPES[$request['doc_type']] . ($action === 'issue' ? ' ready' : ' rejected'),
                $message
            );
        }
        hr_flash('success', DOC_TYPES[$request['doc_type']] . ($action === 'issue' ? ' issued to ' : ' rejected for ') . $request['name'] . '.');
    }
    hr_redirect(hr_self());
}

// Download the uploaded BIR 2316.
if (hr_get('download') !== '') {
    $request = doc_request(hr_get('download'));
    if (!$request || !doc_can_see($request, $me) || $request['status'] !== 'Ready' || !$request['file_path']) {
        hr_forbidden('Document not available.');
    }
    hr_send_private_file($request['file_path'], 'BIR-2316-' . $request['tax_year']);
}

// View a ready COE or payslip copy.
$view = null;
if (hr_get('view') !== '') {
    $view = doc_request(hr_get('view'));
    if (!$view || !doc_can_see($view, $me) || $view['status'] !== 'Ready' || $view['doc_type'] === 'BIR2316') {
        hr_forbidden('Document not available.');
    }
}

$mine = hr_all("SELECT r.*, pp.name AS period_name FROM document_requests r LEFT JOIN payroll_periods pp ON pp.period_id = r.period_id
                 WHERE r.employee_id = ? ORDER BY r.created_at DESC", [$me['employee_id'] ?? '']);
$periods = hr_all("SELECT pp.period_id, pp.name FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                    WHERE ps.employee_id = ? AND pp.status = 'Released' ORDER BY pp.end_date DESC", [$me['employee_id'] ?? '']);
$queue = [];
if (hr_can('document.manage')) {
    [$where, $params] = hr_scope_filter('document.manage');
    $queue = hr_all("SELECT r.*, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name, pp.name AS period_name
                       FROM document_requests r JOIN employees e ON e.employee_id = r.employee_id
                       LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN payroll_periods pp ON pp.period_id = r.period_id
                      WHERE r.status = 'Pending' AND r.employee_id <> ? AND $where ORDER BY r.created_at", [$me['employee_id'] ?? '', ...$params]);
}
$detail = static fn (array $r) => DOC_TYPES[$r['doc_type']]
    . ($r['doc_type'] === 'BIR2316' ? ' · ' . (int) $r['tax_year'] : '')
    . ($r['doc_type'] === 'PayslipCopy' ? ' · ' . ($r['period_name'] ?? '') : '')
    . ($r['doc_type'] === 'COE' && $r['include_salary'] ? ' · with salary' : '');
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($view ? DOC_TYPES[$view['doc_type']] : 'Documents'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Self-Service', 'ess'); ?>

<?php if ($view): ?>
  <p class="hr-no-print"><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Documents</a> · <button class="ui-action" type="button" onclick="window.print()">Print / save as PDF</button></p>
  <?php if ($view['doc_type'] === 'COE'): $c = json_decode((string) $view['issued_data'], true) ?: []; ?>
    <div class="hr-doc" style="line-height:1.7">
      <p style="text-align:center"><img src="<?= hr_e(app_url('/picture/logo2.png')) ?>" alt="" width="56" height="56"><br><strong>ATIERA Hotel &amp; Restaurant</strong></p>
      <h2 style="text-align:center;letter-spacing:.1em">CERTIFICATE OF EMPLOYMENT</h2>
      <p>This is to certify that <strong><?= hr_e($c['full_name'] ?? '') ?></strong> <?= !empty($c['end_date']) ? 'was' : 'is' ?> employed by ATIERA Hotel &amp; Restaurant as
        <strong><?= hr_e($c['position'] ?? '') ?></strong> in the <?= hr_e($c['department'] ?? '') ?> department
        from <strong><?= hr_date($c['hire_date'] ?? null, 'F j, Y') ?></strong> <?= !empty($c['end_date']) ? 'to <strong>' . hr_date($c['end_date'], 'F j, Y') . '</strong>' : 'up to the present' ?>.</p>
      <?php if (isset($c['salary'])): ?><p>The employee's current basic salary is <strong><?= hr_money($c['salary']) ?></strong> a month.</p><?php endif; ?>
      <p>This certification is issued upon the request of the employee for <?= hr_e($c['purpose'] ?? 'whatever legal purpose it may serve') ?>.</p>
      <p>Issued on <?= hr_date($c['issued_on'] ?? null, 'F j, Y') ?>.</p>
      <p style="margin-top:48px">______________________________<br><?= hr_e($c['issued_by'] ?? '') ?><br>Human Resources Department</p>
      <?= doc_verify_line($view) ?>
    </div>
  <?php else: $payslip = doc_payslip($view); ?>
    <?php if ($payslip): ?><?= hr4_payslip_html($payslip) ?>
      <div class="hr-doc" style="margin-top:12px"><strong>Certified true copy</strong> of the payslip released by ATIERA Hotel &amp; Restaurant, issued <?= hr_date($view['processed_at']) ?>.<?= doc_verify_line($view) ?></div>
    <?php else: ?><section class="hr-card"><p>This payslip is no longer available.</p></section><?php endif; ?>
  <?php endif; ?>
<?php else: ?>

<div class="hr-split hr-split-form">
  <div>
    <?php if (hr_can('document.manage')): ?>
    <section class="hr-card">
      <div class="hr-card-title">Requests to issue <small><?= count($queue) ?> pending</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Document</th><th>Purpose</th><th>Requested</th><th>Issue</th></tr></thead><tbody>
      <?php foreach ($queue as $r): ?>
        <tr>
          <td data-label="Employee"><strong><?= hr_e($r['name']) ?></strong><br><small class="hr-muted"><?= hr_e($r['department_name'] ?? '') ?></small></td>
          <td data-label="Document"><?= hr_e($detail($r)) ?></td>
          <td data-label="Purpose"><?= hr_e($r['purpose']) ?></td>
          <td data-label="Requested"><?= hr_date($r['created_at']) ?></td>
          <td data-label="Issue">
            <form method="post" enctype="multipart/form-data" class="hr-inline-form" style="flex-wrap:wrap" data-native-navigation><?= hr_csrf_field() ?>
              <input type="hidden" name="request_id" value="<?= hr_e($r['request_id']) ?>">
              <?php if ($r['doc_type'] === 'BIR2316'): ?><input class="hr-input" type="file" name="file" accept=".pdf" aria-label="Signed BIR 2316 PDF"><?php endif; ?>
              <input class="hr-input" name="note" maxlength="500" placeholder="Note (needed to reject)" aria-label="Note">
              <button class="ui-action ui-action-approve" name="action" value="issue"><?= $r['doc_type'] === 'BIR2316' ? 'Upload and issue' : 'Issue' ?></button>
              <button class="ui-action ui-action-reject" name="action" value="reject">Reject</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$queue) {
          echo hr_empty(5, 'No document requests waiting.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if (hr_can('document.request')): ?>
    <section class="hr-card">
      <div class="hr-card-title">My document requests</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Document</th><th>Purpose</th><th>Requested</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($mine as $r): ?>
        <tr>
          <td data-label="Document"><?= hr_e($detail($r)) ?></td>
          <td data-label="Purpose"><?= hr_e($r['purpose']) ?><?= $r['note'] ? '<br><small class="hr-muted">HR: ' . hr_e($r['note']) . '</small>' : '' ?></td>
          <td data-label="Requested"><?= hr_date($r['created_at']) ?></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?></td>
          <td data-label="">
            <?php if ($r['status'] === 'Ready'): ?>
              <a class="ui-action ui-action-view" href="<?= hr_e(hr_self([$r['doc_type'] === 'BIR2316' ? 'download' : 'view' => $r['request_id']])) ?>"<?= $r['doc_type'] === 'BIR2316' ? ' data-native-navigation target="_blank" rel="noopener"' : '' ?>><?= $r['doc_type'] === 'BIR2316' ? 'Download' : 'View / print' ?></a>
            <?php elseif ($r['status'] === 'Pending'): ?>
              <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="request_id" value="<?= hr_e($r['request_id']) ?>">
                <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel this request?" data-ui-confirm-accept="Cancel request">Cancel</button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$mine) {
          echo hr_empty(5, 'No requests yet.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>

  <?php if (hr_can('document.request') && !empty($me['employee_id'])): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Request a document</div>
    <form method="post" class="hr-form" data-doc-form><?= hr_csrf_field() ?><input type="hidden" name="action" value="request">
      <label class="hr-field"><span>Document</span><select name="doc_type" required data-doc-type><?= hr_options_map(DOC_TYPES, null, true) ?></select></label>
      <label class="hr-field"><span>Purpose</span><input name="purpose" required maxlength="255" placeholder="For example: bank loan, visa application"></label>
      <label class="hr-check" data-doc-for="COE"><input type="checkbox" name="include_salary" value="1"><span>Show my monthly salary on the COE</span></label>
      <label class="hr-field" data-doc-for="BIR2316"><span>Tax year</span><select name="tax_year"><?= hr_options([(int) date('Y') - 1, (int) date('Y')], (int) date('Y') - 1) ?></select></label>
      <label class="hr-field" data-doc-for="PayslipCopy"><span>Payroll period</span>
        <select name="period_id"><?= $periods ? hr_options_map(array_column($periods, 'name', 'period_id'), null, true) : '<option value="">No released payslips yet</option>' ?></select></label>
      <p class="hr-muted" style="margin:0">HR issues the COE and payslip copies with a verification code. BIR 2316 is uploaded by HR as the signed form.</p>
      <button class="ui-button ui-button-primary" type="submit">Send request</button>
    </form>
  </aside>
  <?php endif; ?>
</div>
<?php endif; ?>

<script>
// Show only the fields for the chosen document.
document.querySelectorAll('[data-doc-form]').forEach((form) => {
  const type = form.querySelector('[data-doc-type]');
  const sync = () => form.querySelectorAll('[data-doc-for]').forEach((el) => { el.hidden = el.dataset.docFor !== type.value; });
  type.addEventListener('change', sync);
  sync();
});
</script>
<?php hr_shell_close(); ?>
</div>
</body>
</html>
