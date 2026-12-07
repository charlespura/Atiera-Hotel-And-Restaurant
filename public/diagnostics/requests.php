<?php
/**
 * HR4 Diagnostic Scheduling: the schedule requests list and one request's page (?id=), with the action for
 * each step: HR approves or returns; HR confirms the clinic's endorsement, reschedules or changes the clinic;
 * the employee cancels a returned request or uploads the routing slip after the check-up; HR encodes the SOA.
 * The process and its rules: app/Support/diagnostics.php and docs/diagnostic-scheduling.md.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/diagnostics.php';
hr_require_any('diagnostic.request', 'diagnostic.approve', 'diagnostic.bill');

$me = hr_me();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $request = diag_request(hr_in('request_id'));
    if (!$request || !diag_can_view($request)) {
        hr_flash('danger', 'That request was not found.');
        hr_redirect(hr_self());
    }
    $id = $request['request_id'];
    $target = hr_target($request);
    $today = date('Y-m-d');
    $stale = 'This request was just changed by someone else. Check its status and try again.';
    try {
        switch ($action) {
            case 'approve':
                hr_require('diagnostic.approve', $target);
                if ($request['status'] !== DIAG_FOR_APPROVAL) {
                    throw new RuntimeException('This request is no longer waiting for approval.');
                }
                if (diag_is_mine($request)) {
                    throw new RuntimeException('You cannot approve your own request. Another HR approver must review it.');
                }
                if (!hr_val('SELECT is_active FROM diag_branches WHERE branch_id = ?', [$request['branch_id']])) {
                    throw new RuntimeException($request['branch_name'] . ' is no longer an active clinic. Return the request so the employee can pick another one.');
                }
                $note = mb_substr(hr_in('remarks'), 0, 500);
                $package = hr_one('SELECT * FROM diag_packages WHERE package_id = ? AND is_active = 1', [hr_in('package_id')])
                    ?? diag_package_for_tier(diag_profile($request['employee_id'])['tier'] ?? 'Staff');
                if (!$package) {
                    throw new RuntimeException('There is no active check-up package. Add one in Clinic setup → Packages first.');
                }
                $draft = ['package_id' => $package['package_id'], 'package_code' => $package['code'], 'package_name' => $package['name'], 'package_tests' => $package['tests']] + $request;
                [$file, $signatory] = diag_make_referral($draft);
                [$to] = diag_recipients($draft);
                $changed = hr_exec(
                    'UPDATE diag_requests SET status = ?, package_id = ?, approved_by = ?, approved_at = NOW(), referral_file = ?, referral_sent_to = ?,
                                           signatory_name = ?, proposed_date = NULL WHERE request_id = ? AND status = ?',
                    [DIAG_PENDING, $package['package_id'], $me['user_id'], $file, mb_substr(implode(', ', $to), 0, 255), $signatory['name'], $id, DIAG_FOR_APPROVAL]
                );
                if (!$changed) {
                    @unlink(hr_private_path($file));
                    throw new RuntimeException($stale);
                }
                diag_log($id, 'Approved', $note !== '' ? $note : 'Approved under ' . $package['name'] . '. Referral slip sent to ' . $request['branch_name'] . '.');
                [$sent, $to, $cc] = diag_email_referral($draft, $file, 'new');
                diag_notify_patient(
                    $request,
                    'Check-up request approved',
                    'Your check-up request ' . $request['ref_no'] . ' was approved under ' . $package['name'] . '. The referral slip was sent to '
                    . $request['branch_name'] . ' for ' . hr_date($request['schedule_date']) . '. HR will tell you once the clinic confirms.'
                );
                hr_audit('diagnostics.request.approve', ['ref_no' => $request['ref_no'], 'package' => $package['name'], 'branch' => $request['branch_name'],
                    'schedule_date' => $request['schedule_date'], 'signatory' => $signatory['name']], $request['user_id']);
                $_SESSION['diag_receipt'] = ['id' => $id, 'title' => 'Request approved!', 'line' => 'Referral slip generated automatically (' . $package['name'] . ')',
                    'to' => $to, 'cc' => $cc, 'sent' => $sent];
                break;

            case 'return':
                hr_require('diagnostic.approve', $target);
                $note = mb_substr(hr_in('remarks'), 0, 500);
                if ($request['status'] !== DIAG_FOR_APPROVAL) {
                    throw new RuntimeException('Only a request waiting for approval can be returned.');
                }
                if ($note === '') {
                    throw new RuntimeException('Add remarks so the employee knows what to fix.');
                }
                if (!hr_exec('UPDATE diag_requests SET status = ? WHERE request_id = ? AND status = ?', [DIAG_RETURNED, $id, DIAG_FOR_APPROVAL])) {
                    throw new RuntimeException($stale);
                }
                diag_log($id, 'Returned', $note);
                diag_notify_patient(
                    $request,
                    'Check-up request returned',
                    'Your check-up request ' . $request['ref_no'] . ' was returned: ' . $note . ' Edit and resubmit it, or cancel it.',
                    true
                );
                hr_audit('diagnostics.request.return', ['ref_no' => $request['ref_no'], 'remarks' => $note], $request['user_id']);
                hr_flash('success', 'Request ' . $request['ref_no'] . ' returned to ' . $request['patient_name'] . ' with your remarks.');
                break;

            case 'confirm':
                hr_require('diagnostic.approve', $target);
                if ($request['status'] !== DIAG_PENDING) {
                    throw new RuntimeException('Only an approved request waiting for the clinic can be confirmed.');
                }
                $note = mb_substr(hr_in('remarks'), 0, 500);
                if (!hr_exec(
                    'UPDATE diag_requests SET status = ?, endorsed_by = ?, endorsed_at = NOW() WHERE request_id = ? AND status = ?',
                    [DIAG_ENDORSED, $me['user_id'], $id, DIAG_PENDING]
                )) {
                    throw new RuntimeException($stale);
                }
                diag_log($id, 'Endorsed', $note !== '' ? $note : $request['branch_name'] . ' confirmed the schedule on ' . hr_date($request['schedule_date']) . '.', $note !== '');
                diag_notify_patient(
                    $request,
                    'Check-up schedule confirmed',
                    'Your check-up on ' . hr_date($request['schedule_date']) . ' at ' . $request['branch_name'] . ' is confirmed (' . $request['ref_no']
                    . '). Bring a company ID. After the check-up, upload the signed routing slip in ATIERA.'
                );
                hr_audit('diagnostics.request.endorse', ['ref_no' => $request['ref_no'], 'branch' => $request['branch_name'], 'schedule_date' => $request['schedule_date']], $request['user_id']);
                hr_flash('success', 'Endorsement confirmed. ' . $request['patient_name'] . ' was notified.');
                break;

            case 'reschedule':
                hr_require('diagnostic.approve', $target);
                if ($request['status'] !== DIAG_PENDING) {
                    throw new RuntimeException('The date can be changed only while the clinic has not confirmed yet.');
                }
                $newDate = hr_date_in('new_date');
                $mode = hr_in('mode') === 'return' ? 'return' : 'direct';
                $reason = mb_substr(hr_in('reason'), 0, 300);
                if (!$newDate || $newDate < $today) {
                    throw new RuntimeException('Choose a new date from today onwards.');
                }
                if ($newDate === $request['schedule_date']) {
                    throw new RuntimeException('That is already the scheduled date.');
                }
                if ($reason === '') {
                    throw new RuntimeException('Enter the reason or the clinic\'s note.');
                }
                if ($mode === 'direct') {
                    $draft = ['schedule_date' => $newDate] + $request;
                    [$file, $signatory] = diag_make_referral($draft);
                    if (!hr_exec('UPDATE diag_requests SET schedule_date = ?, status = ?, endorsed_by = ?, endorsed_at = NOW(), referral_file = ?, signatory_name = ?
                                   WHERE request_id = ? AND status = ?', [$newDate, DIAG_ENDORSED, $me['user_id'], $file, $signatory['name'], $id, DIAG_PENDING])) {
                        @unlink(hr_private_path($file));
                        throw new RuntimeException($stale);
                    }
                    if ($request['referral_file']) {
                        @unlink(hr_private_path($request['referral_file']));
                    }
                    diag_log($id, 'Rescheduled', 'Rescheduled from ' . $request['schedule_date'] . ' to ' . $newDate . ' & confirmed. Reason: ' . $reason);
                    diag_email_referral($draft, $file, 'date');
                    diag_notify_patient(
                        $request,
                        'Check-up moved to ' . hr_date($newDate),
                        'Your check-up ' . $request['ref_no'] . ' at ' . $request['branch_name'] . ' was moved from ' . hr_date($request['schedule_date']) . ' to '
                        . hr_date($newDate) . ' and is confirmed. Reason: ' . $reason
                    );
                    hr_flash('success', 'Schedule date updated to ' . $newDate . ' and endorsement confirmed! Notification sent to the patient and HR.');
                } else {
                    if (!hr_exec('UPDATE diag_requests SET status = ?, proposed_date = ? WHERE request_id = ? AND status = ?', [DIAG_RETURNED, $newDate, $id, DIAG_PENDING])) {
                        throw new RuntimeException($stale);
                    }
                    diag_log($id, 'Returned for new date', 'The clinic proposes ' . $newDate . ' instead of ' . $request['schedule_date'] . '. Reason: ' . $reason
                        . ' Please confirm the new date (or choose another) and resubmit.');
                    diag_notify_patient(
                        $request,
                        'Please confirm a new check-up date',
                        'The clinic cannot take you on ' . hr_date($request['schedule_date']) . ' and proposes ' . hr_date($newDate) . ' (' . $reason
                        . '). Open request ' . $request['ref_no'] . ', confirm the date and resubmit.',
                        true
                    );
                    hr_flash('success', 'Request returned to ' . $request['patient_name'] . ' to confirm ' . hr_date($newDate) . '.');
                }
                hr_audit('diagnostics.request.reschedule', ['ref_no' => $request['ref_no'], 'from' => $request['schedule_date'], 'to' => $newDate, 'mode' => $mode, 'reason' => $reason], $request['user_id']);
                break;

            case 'change_branch':
                hr_require('diagnostic.approve', $target);
                if ($request['status'] !== DIAG_PENDING) {
                    throw new RuntimeException('The clinic can be changed only while it has not confirmed yet.');
                }
                $branch = hr_one('SELECT * FROM diag_branches WHERE branch_id = ? AND is_active = 1', [hr_in('branch_id')]);
                $newDate = hr_in('new_date') !== '' ? hr_date_in('new_date') : $request['schedule_date'];
                $reason = mb_substr(hr_in('reason'), 0, 300);
                if (!$branch) {
                    throw new RuntimeException('Choose an active diagnostic center.');
                }
                if ($branch['branch_id'] === $request['branch_id']) {
                    throw new RuntimeException('The request is already at ' . $branch['name'] . '.');
                }
                if (!$newDate || ($newDate !== $request['schedule_date'] && $newDate < $today)) {
                    throw new RuntimeException('The new schedule date must be today or later. Leave it blank to keep the current date.');
                }
                if ($reason === '') {
                    throw new RuntimeException('Enter the reason for the transfer.');
                }
                $draft = ['branch_id' => $branch['branch_id'], 'branch_code' => $branch['code'], 'branch_name' => $branch['name'], 'branch_email' => $branch['email'],
                          'branch_address' => $branch['address'], 'schedule_date' => $newDate] + $request;
                [$file, $signatory] = diag_make_referral($draft);
                [$to] = diag_recipients($draft);
                if (!hr_exec(
                    'UPDATE diag_requests SET branch_id = ?, schedule_date = ?, referral_file = ?, referral_sent_to = ?, signatory_name = ? WHERE request_id = ? AND status = ?',
                    [$branch['branch_id'], $newDate, $file, mb_substr(implode(', ', $to), 0, 255), $signatory['name'], $id, DIAG_PENDING]
                )) {
                    @unlink(hr_private_path($file));
                    throw new RuntimeException($stale);
                }
                if ($request['referral_file']) {
                    @unlink(hr_private_path($request['referral_file']));
                }
                diag_log($id, 'Clinic changed', 'Diagnostic center changed from "' . $request['branch_name'] . '" to "' . $branch['name'] . '".'
                    . ($newDate !== $request['schedule_date'] ? ' New date: ' . $newDate . '.' : '') . ' Reason: ' . $reason);
                [$sent, $to, $cc] = diag_email_referral($draft, $file, 'branch');
                diag_notify_patient(
                    $request,
                    'Check-up moved to ' . $branch['name'],
                    'Your check-up ' . $request['ref_no'] . ' was moved to ' . $branch['name'] . ' (' . $branch['address'] . ') on ' . hr_date($newDate) . '. Reason: ' . $reason
                );
                hr_audit('diagnostics.request.change_branch', ['ref_no' => $request['ref_no'], 'from' => $request['branch_name'], 'to' => $branch['name'],
                    'schedule_date' => $newDate, 'reason' => $reason], $request['user_id']);
                $_SESSION['diag_receipt'] = ['id' => $id, 'title' => 'Diagnostic center updated to ' . $branch['name'] . '!',
                    'line' => 'Referral slip regenerated automatically', 'to' => $to, 'cc' => $cc, 'sent' => $sent];
                break;

            case 'cancel':
                if (!diag_is_mine($request) || $request['status'] !== DIAG_RETURNED) {
                    throw new RuntimeException('Only your own returned request can be cancelled.');
                }
                if (!hr_exec('UPDATE diag_requests SET status = ? WHERE request_id = ? AND status = ?', [DIAG_CANCELLED, $id, DIAG_RETURNED])) {
                    throw new RuntimeException($stale);
                }
                diag_log($id, 'Cancelled', 'Cancelled by the employee.', false);
                hr_audit('diagnostics.request.cancel', ['ref_no' => $request['ref_no']], $request['user_id']);
                hr_flash('info', 'Request ' . $request['ref_no'] . ' cancelled.');
                break;

            case 'complete':
                if (!diag_is_mine($request) || $request['status'] !== DIAG_ENDORSED) {
                    throw new RuntimeException('Only your own confirmed check-up can be completed.');
                }
                $actual = hr_date_in('actual_date');
                if (!$actual || $actual > $today) {
                    throw new RuntimeException('Enter the date you actually had the check-up (today or earlier).');
                }
                if ($actual < substr($request['created_at'], 0, 10)) {
                    throw new RuntimeException('The check-up date cannot be before you filed the request.');
                }
                $file = hr_store_upload($_FILES['routing_slip'] ?? null, 'diagnostics', DIAG_ROUTING_TYPES, 10485760);
                $name = mb_substr(preg_replace('/[^\pL\pN ._()-]/u', '_', (string) ($_FILES['routing_slip']['name'] ?? 'routing-slip')), 0, 160);
                if (!hr_exec('UPDATE diag_requests SET status = ?, actual_checkup_date = ?, routing_slip_file = ?, routing_slip_name = ?, completed_at = NOW()
                               WHERE request_id = ? AND status = ?', [DIAG_COMPLETED, $actual, $file, $name, $id, DIAG_ENDORSED])) {
                    @unlink(hr_private_path($file));
                    throw new RuntimeException($stale);
                }
                diag_log($id, 'Check-up completed', 'Check-up done on ' . $actual . '. Routing slip uploaded.', false);
                hr_notify_permission(
                    'diagnostic.bill',
                    $request['department_id'],
                    'diag_requests',
                    $id,
                    'Check-up completed: SOA needed',
                    $request['patient_name'] . ' finished the check-up at ' . $request['branch_name'] . ' on ' . hr_date($actual) . ' (' . $request['ref_no']
                    . '). Encode the clinic\'s statement of account when it arrives.'
                );
                hr_audit('diagnostics.request.complete', ['ref_no' => $request['ref_no'], 'actual_checkup_date' => $actual]);
                hr_flash('success', 'Thank you! Your check-up is recorded as completed. HR will handle the clinic\'s billing.');
                break;

            case 'bill':
                hr_require('diagnostic.bill', $target);
                if ($request['status'] !== DIAG_COMPLETED) {
                    throw new RuntimeException('Only a completed check-up can be billed.');
                }
                $soaRef = mb_substr(hr_in('soa_ref'), 0, 40);
                $soaDate = hr_date_in('soa_date');
                $amount = round(hr_num('soa_amount'), 2);
                $due = hr_date_in('soa_due_date');
                if ($soaRef === '' || !$soaDate || !$due || $amount <= 0) {
                    throw new RuntimeException('Fill in the SOA number, SOA date, billing amount and payment due date.');
                }
                if ($amount > 999999) {
                    throw new RuntimeException('The billing amount looks too high. Check it and try again.');
                }
                if ($soaDate < $request['actual_checkup_date']) {
                    throw new RuntimeException('The SOA date cannot be before the check-up date (' . $request['actual_checkup_date'] . ').');
                }
                if ($due < $soaDate) {
                    throw new RuntimeException('The payment due date cannot be before the SOA date.');
                }
                if (!hr_exec('UPDATE diag_requests SET status = ?, soa_ref = ?, soa_date = ?, soa_amount = ?, soa_due_date = ?, billed_by = ?, billed_at = NOW()
                               WHERE request_id = ? AND status = ?', [DIAG_BILLED, $soaRef, $soaDate, $amount, $due, $me['user_id'], $id, DIAG_COMPLETED])) {
                    throw new RuntimeException($stale);
                }
                diag_log($id, 'Billed', 'SOA ' . $soaRef . ' of ' . hr_money($amount) . ' encoded; due ' . $due . '.', false);
                hr_audit('diagnostics.request.bill', ['ref_no' => $request['ref_no'], 'soa_ref' => $soaRef, 'amount' => $amount, 'due' => $due], $request['user_id']);
                hr_flash('success', 'SOA saved. Request ' . $request['ref_no'] . ' is now Billed / Closed.');
                break;

            default:
                hr_flash('warning', 'Unknown action.');
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self(['id' => $id]));
}

/* ---------- One request ---------- */
$view = null;
if (hr_get('id') !== '' || hr_get('ref') !== '') {
    $view = hr_get('id') !== '' ? diag_request(hr_get('id')) : diag_request_by_ref(hr_get('ref'));
    if (!$view || !diag_can_view($view)) {
        hr_flash('danger', 'That request was not found, or it is not yours to view.');
        hr_redirect(hr_self());
    }
}

if ($view) {
    $mine = diag_is_mine($view);
    $target = hr_target($view);
    $canApprove = hr_can('diagnostic.approve', $target) && !$mine;
    $canBill = hr_can('diagnostic.bill', $target);
    $events = diag_events($view['request_id']);
    $receipt = ($_SESSION['diag_receipt']['id'] ?? null) === $view['request_id'] ? $_SESSION['diag_receipt'] : null;
    unset($_SESSION['diag_receipt']);
    $profile = $view['status'] === DIAG_FOR_APPROVAL ? diag_profile($view['employee_id']) : null;
    $autoPackage = $profile ? diag_package_for_tier($profile['tier']) : null;
    $packages = $canApprove && $view['status'] === DIAG_FOR_APPROVAL ? diag_packages() : [];
    $branches = $canApprove && $view['status'] === DIAG_PENDING
        ? hr_all('SELECT branch_id, code, name FROM diag_branches WHERE is_active = 1 AND branch_id <> ? ORDER BY name', [$view['branch_id']]) : [];
    $step = diag_step($view['status']);
}

/* ---------- The list ---------- */
if (!$view) {
    [$scope, $params] = diag_list_scope();
    $where = [$scope];
    $search = mb_substr(hr_get('q'), 0, 80);
    $status = in_array(hr_get('status'), DIAG_STATUSES, true) ? hr_get('status') : '';
    $counts = array_column(hr_all("SELECT r.status, COUNT(*) AS n FROM diag_requests r WHERE $scope GROUP BY r.status", $params), 'n', 'status');
    if ($status !== '') {
        $where[] = 'r.status = ?';
        $params[] = $status;
    }
    if ($search !== '') {
        $where[] = '(r.ref_no LIKE ? OR r.patient_name LIKE ? OR r.position_title LIKE ? OR b.name LIKE ? OR b.code LIKE ? OR r.status LIKE ? OR r.cost_center LIKE ?)';
        array_push($params, ...array_fill(0, 7, '%' . $search . '%'));
    }
    $rows = hr_all('SELECT r.request_id, r.ref_no, r.patient_name, r.gender, r.position_title, r.schedule_date, r.cost_center, r.status, b.name AS branch_name
                      FROM diag_requests r JOIN diag_branches b ON b.branch_id = r.branch_id
                     WHERE ' . implode(' AND ', $where) . '
                     ORDER BY r.status = ? DESC, r.created_at DESC', [...$params, hr_can('diagnostic.approve') ? DIAG_FOR_APPROVAL : DIAG_RETURNED]);
}
$canRequest = hr_can('diagnostic.request');
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($view ? 'Request ' . $view['ref_no'] : 'Diagnostic scheduling'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Digital Diagnostic Scheduling', 'diagnostics'); ?>

<?php if ($view): ?>
<div class="dg-head">
  <div>
    <h3 class="dg-title">Request details: <span><?= hr_e($view['ref_no']) ?></span></h3>
    <?= hr_badge($view['status']) ?>
  </div>
  <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>"><i data-lucide="arrow-left" class="w-4 h-4"></i> Back to list</a>
</div>

<?php if ($receipt): ?>
<section class="hr-card dg-receipt" role="status" id="dg-receipt">
  <div class="dg-receipt-icon"><i data-lucide="circle-check-big"></i></div>
  <div class="dg-receipt-body">
    <strong><?= hr_e($receipt['title']) ?></strong>
    <div class="dg-receipt-ref">Request ID: <code><?= hr_e($view['ref_no']) ?></code>
      <button type="button" class="ui-button ui-button-secondary dg-copy" onclick="navigator.clipboard && navigator.clipboard.writeText(<?= hr_e(json_encode($view['ref_no'])) ?>); this.textContent = 'Copied';">Copy</button></div>
    <ul>
      <li><?= hr_e($receipt['line']) ?></li>
      <li><?= $receipt['sent'] ? 'Confirmation email sent to' : 'Email not sent (see the message above); it was meant for' ?>: <?= hr_e(implode(', ', $receipt['to']) ?: '—') ?></li>
      <?php if ($receipt['cc']): ?><li>CC: <?= hr_e(implode(', ', $receipt['cc'])) ?></li><?php endif; ?>
    </ul>
  </div>
  <button type="button" class="ui-button ui-button-secondary" onclick="document.getElementById('dg-receipt').remove()">Close</button>
</section>
<?php endif; ?>

<ol class="dg-steps" aria-label="Request progress">
  <?php foreach (DIAG_STEPS as $index => $label):
      $number = $index + 1;
      $state = $number < $step ? 'is-done' : ($number === $step ? ($view['status'] === DIAG_RETURNED ? 'is-returned' : ($view['status'] === DIAG_CANCELLED ? 'is-cancelled' : 'is-current')) : '');
      if ($number === 5 && $view['status'] === DIAG_BILLED) {
          $state = 'is-done';
      } ?>
    <li class="dg-step <?= $state ?>"<?= $number === $step ? ' aria-current="step"' : '' ?>>
      <span class="dg-dot"><?= $state === 'is-done' ? '✓' : $number ?></span><span><?= $number ?>. <?= hr_e($label) ?></span>
    </li>
  <?php endforeach; ?>
</ol>

<?php if ($view['latest_note']): ?>
  <div class="hr-alert hr-alert-warning"><strong>Latest remarks / audit note:</strong> <?= hr_e($view['latest_note']) ?></div>
<?php endif; ?>

<section class="hr-card">
  <dl class="dg-facts">
    <div><dt>Patient name, age &amp; gender</dt><dd><?= hr_e($view['patient_name']) ?> (<?= (int) $view['age'] ?> yrs old / <?= hr_e($view['gender']) ?>)</dd></div>
    <div><dt>Position</dt><dd><?= hr_e($view['position_title']) ?></dd></div>
    <div><dt>Cost center</dt><dd><?= hr_e($view['cost_center']) ?></dd></div>
    <div><dt>Diagnostic center branch</dt><dd><?= hr_e($view['branch_name']) ?> <small class="hr-muted">(<?= hr_e($view['branch_code']) ?>)</small></dd></div>
    <div><dt>Requested schedule date</dt><dd><?= hr_e($view['schedule_date']) ?> <small class="hr-muted"><?= hr_e(date('l', strtotime($view['schedule_date']))) ?></small></dd></div>
    <div><dt>Contact details</dt><dd><?= hr_e($view['mobile']) ?> | <?= hr_e($view['email']) ?></dd></div>
    <div><dt>Package</dt><dd><?= $view['package_name'] ? hr_e($view['package_name'])
        : ($autoPackage ? 'Assigned on approval: <strong>' . hr_e($autoPackage['name']) . '</strong> <small class="hr-muted">(' . hr_e($profile['tier']) . ' level)</small>' : 'Assigned on approval') ?></dd></div>
    <div><dt>Filed</dt><dd><?= hr_datetime($view['created_at']) ?></dd></div>
    <div class="dg-wide"><dt>Referral slip &amp; auto-email target</dt><dd>
      <?php if (!in_array($view['status'], [DIAG_FOR_APPROVAL, DIAG_RETURNED, DIAG_CANCELLED], true)): ?>
        <?php if ($view['referral_file']): ?>
          <a class="dg-file" href="<?= hr_e(diag_file_url($view, 'referral')) ?>" target="_blank" rel="noopener" data-native-navigation><i data-lucide="file-text" class="w-4 h-4"></i> REF-<?= hr_e($view['ref_no']) ?>.pdf</a> →
        <?php else: ?>REF-<?= hr_e($view['ref_no']) ?>.pdf <small class="hr-muted">(sample record: no file kept)</small> →<?php endif; ?>
        Sent to <?= hr_e($view['referral_sent_to'] ?: $view['branch_email']) ?> <small class="hr-muted">· signed by <?= hr_e($view['signatory_name']) ?></small>
      <?php else: ?>
        Pending approval <span class="hr-muted">(Target: <?= hr_e($view['branch_email']) ?>)</span>
      <?php endif; ?>
    </dd></div>
  </dl>
</section>

<?php /* ---------- Step 1: HR review ---------- */ ?>
<?php if ($view['status'] === DIAG_FOR_APPROVAL && $canApprove): ?>
<section class="hr-card dg-panel">
  <div class="hr-card-title"><span class="dg-ct"><i data-lucide="badge-check" class="w-4 h-4"></i> Approver review</span></div>
  <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="request_id" value="<?= hr_e($view['request_id']) ?>">
    <label class="hr-field"><span>Package on the referral slip</span>
      <select name="package_id"><?php foreach ($packages as $package): ?>
        <option value="<?= hr_e($package['package_id']) ?>"<?= ($autoPackage['package_id'] ?? '') === $package['package_id'] ? ' selected' : '' ?>><?= hr_e($package['name']) ?><?= ($autoPackage['package_id'] ?? '') === $package['package_id'] ? ' (automatic for this position)' : '' ?></option>
      <?php endforeach; ?></select></label>
    <label class="hr-field"><span>Remarks <small class="hr-muted">(required if returning to the requestor)</small></span>
      <textarea name="remarks" rows="2" maxlength="500" placeholder="Approval notes or reason for return…"></textarea></label>
    <div class="hr-actions">
      <button class="ui-button ui-button-primary" name="action" value="approve" onclick="return confirm('Approve this request? The referral slip will be generated and emailed to <?= hr_e(addslashes($view['branch_name'])) ?>.')"><i data-lucide="check" class="w-4 h-4"></i> Approve &amp; auto-generate referral slip</button>
      <button class="ui-button ui-button-danger" name="action" value="return" onclick="return confirm('Return this request to the employee with your remarks?')"><i data-lucide="undo-2" class="w-4 h-4"></i> Return to requestor</button>
    </div>
  </form>
</section>
<?php elseif ($view['status'] === DIAG_FOR_APPROVAL && $mine): ?>
  <div class="hr-alert hr-alert-info">Your request is waiting for HR approval. You will get a notification when it is approved or returned.</div>
<?php endif; ?>

<?php /* ---------- Returned: the employee edits and resubmits, or cancels ---------- */ ?>
<?php if ($view['status'] === DIAG_RETURNED && $mine): ?>
<section class="hr-card dg-panel">
  <div class="hr-card-title"><span class="dg-ct"><i data-lucide="undo-2" class="w-4 h-4"></i> Returned to you</span></div>
  <p><?= $view['proposed_date'] ? 'The clinic proposed a new date: <strong>' . hr_e(hr_date($view['proposed_date'])) . '</strong>. Open the form to confirm it (or choose another date) and resubmit.'
      : 'HR sent this request back. Read the remarks above, fix the form and resubmit, or cancel the request.' ?></p>
  <div class="hr-actions">
    <a class="ui-button ui-button-primary" data-ui-action="edit" href="<?= hr_e(app_url('/diagnostics/new.php') . '?id=' . rawurlencode($view['request_id'])) ?>"><i data-lucide="pencil" class="w-4 h-4"></i> Edit scheduling form</a>
    <form method="post" class="hr-inline-form" onsubmit="return confirm('Cancel this request? You can file a new one later.')"><?= hr_csrf_field() ?>
      <input type="hidden" name="request_id" value="<?= hr_e($view['request_id']) ?>"><button class="ui-button ui-button-danger" name="action" value="cancel">Cancel request</button></form>
  </div>
</section>
<?php endif; ?>

<?php /* ---------- Step 2 → 3: the clinic's answer ---------- */ ?>
<?php if ($view['status'] === DIAG_PENDING && $canApprove): ?>
<section class="hr-card dg-panel dg-panel-warm">
  <div class="hr-card-title"><span class="dg-ct"><i data-lucide="mail-check" class="w-4 h-4"></i> Diagnostic center confirmation</span></div>
  <p>Referral slip has been auto-emailed to <strong><?= hr_e($view['referral_sent_to'] ?: $view['branch_email']) ?></strong> (patient &amp; HR CC'd).
     Select the diagnostic center's confirmation, reschedule, or branch transfer action:</p>
  <form method="post" class="hr-actions" onsubmit="return confirm('Confirm that <?= hr_e(addslashes($view['branch_name'])) ?> accepted the schedule on <?= hr_e($view['schedule_date']) ?>?')"><?= hr_csrf_field() ?>
    <input type="hidden" name="request_id" value="<?= hr_e($view['request_id']) ?>">
    <button class="ui-button ui-button-primary" name="action" value="confirm"><i data-lucide="check-check" class="w-4 h-4"></i> Confirm endorsement</button>
  </form>

  <details class="dg-more">
    <summary class="ui-button ui-button-secondary"><i data-lucide="calendar-clock" class="w-4 h-4"></i> Reschedule date</summary>
    <form method="post" class="hr-form dg-subform" onsubmit="return confirm('Apply the new schedule date?')"><?= hr_csrf_field() ?>
      <input type="hidden" name="request_id" value="<?= hr_e($view['request_id']) ?>"><input type="hidden" name="action" value="reschedule">
      <div class="hr-form-row">
        <label class="hr-field"><span>New proposed / confirmed date *</span><input type="date" name="new_date" required min="<?= date('Y-m-d') ?>"></label>
        <label class="hr-field"><span>Update mode</span><select name="mode">
          <option value="direct">Direct update &amp; confirm endorsement</option>
          <option value="return">Return to patient for confirmation</option></select></label>
      </div>
      <label class="hr-field"><span>Reason / diagnostic center notes *</span><input name="reason" required maxlength="300" placeholder="e.g. Slot full on the requested date; moved to the next available schedule"></label>
      <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Apply new schedule date</button></div>
    </form>
  </details>

  <details class="dg-more">
    <summary class="ui-button ui-button-secondary"><i data-lucide="map-pin" class="w-4 h-4"></i> Change diagnostic center</summary>
    <form method="post" class="hr-form dg-subform" onsubmit="return confirm('Move this check-up to the selected clinic and re-send the referral slip?')"><?= hr_csrf_field() ?>
      <input type="hidden" name="request_id" value="<?= hr_e($view['request_id']) ?>"><input type="hidden" name="action" value="change_branch">
      <div class="hr-form-row">
        <label class="hr-field"><span>New diagnostic center branch *</span><select name="branch_id" required>
          <option value="">Select a clinic…</option>
          <?php foreach ($branches as $branch): ?><option value="<?= hr_e($branch['branch_id']) ?>"><?= hr_e($branch['name']) ?> (<?= hr_e($branch['code']) ?>)</option><?php endforeach; ?>
        </select></label>
        <label class="hr-field"><span>Optional new schedule date</span><input type="date" name="new_date" min="<?= date('Y-m-d') ?>"><small class="hr-muted">Leave blank to keep <?= hr_e($view['schedule_date']) ?>.</small></label>
      </div>
      <label class="hr-field"><span>Reason *</span><input name="reason" required maxlength="300" placeholder="e.g. Branch closed for renovation; employee relocated"></label>
      <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Update branch &amp; re-send referral slip</button></div>
    </form>
  </details>
</section>
<?php elseif ($view['status'] === DIAG_PENDING && $mine): ?>
  <div class="hr-alert hr-alert-info">HR approved your request and sent the referral slip to <?= hr_e($view['branch_name']) ?>. You will be notified once the clinic confirms your schedule.</div>
<?php endif; ?>

<?php /* ---------- Step 3 → 4: after the check-up ---------- */ ?>
<?php if ($view['status'] === DIAG_ENDORSED && $mine): ?>
<section class="hr-card dg-panel dg-panel-mint">
  <div class="hr-card-title"><span class="dg-ct"><i data-lucide="clipboard-check" class="w-4 h-4"></i> Post check-up completion</span></div>
  <p class="hr-muted">After attending your scheduled check-up, enter the actual check-up date and upload the signed routing slip (PDF, JPG, PNG or Word, up to 10 MB).</p>
  <form method="post" enctype="multipart/form-data" class="hr-form" onsubmit="return confirm('Submit the routing slip and mark your check-up as completed?')"><?= hr_csrf_field() ?>
    <input type="hidden" name="request_id" value="<?= hr_e($view['request_id']) ?>"><input type="hidden" name="action" value="complete">
    <div class="hr-form-row">
      <label class="hr-field"><span>Actual check-up date *</span><input type="date" name="actual_date" required max="<?= date('Y-m-d') ?>" value="<?= $view['schedule_date'] <= date('Y-m-d') ? hr_e($view['schedule_date']) : '' ?>"></label>
      <label class="hr-field"><span>Upload routing slip *</span><input type="file" name="routing_slip" required accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"></label>
    </div>
    <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit"><i data-lucide="send" class="w-4 h-4"></i> Submit routing slip &amp; complete</button></div>
  </form>
</section>
<?php elseif ($view['status'] === DIAG_ENDORSED && !$mine): ?>
  <div class="hr-alert hr-alert-info">Endorsed. Waiting for <?= hr_e($view['patient_name']) ?> to attend the check-up and upload the routing slip.</div>
<?php endif; ?>

<?php /* ---------- Step 4 → 5: the clinic's statement of account ---------- */ ?>
<?php if ($view['status'] === DIAG_COMPLETED && $canBill): ?>
<section class="hr-card dg-panel dg-panel-indigo">
  <div class="hr-card-title"><span class="dg-ct"><i data-lucide="receipt" class="w-4 h-4"></i> HR billing &amp; SOA encoding (for reporting)</span></div>
  <p class="hr-muted">The patient's check-up is marked as <strong>Completed</strong>. Encode the diagnostic center's billing details below.</p>
  <form method="post" class="hr-form" onsubmit="return confirm('Save the SOA details and close this request?')"><?= hr_csrf_field() ?>
    <input type="hidden" name="request_id" value="<?= hr_e($view['request_id']) ?>"><input type="hidden" name="action" value="bill">
    <div class="hr-form-row">
      <label class="hr-field"><span>SOA number *</span><input name="soa_ref" required maxlength="40" placeholder="e.g. SOA-2026-1104"></label>
      <label class="hr-field"><span>SOA date *</span><input type="date" name="soa_date" required min="<?= hr_e($view['actual_checkup_date']) ?>"></label>
    </div>
    <div class="hr-form-row">
      <label class="hr-field"><span>Billing amount (PHP) *</span><input type="number" name="soa_amount" required min="0.01" max="999999" step="0.01" placeholder="0.00"></label>
      <label class="hr-field"><span>Payment due date *</span><input type="date" name="soa_due_date" required min="<?= hr_e($view['actual_checkup_date']) ?>"></label>
    </div>
    <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit"><i data-lucide="save" class="w-4 h-4"></i> Save SOA details &amp; close request</button></div>
  </form>
</section>
<?php endif; ?>

<?php if ($view['actual_checkup_date']): ?>
<section class="hr-card">
  <div class="hr-card-title"><span class="dg-ct"><i data-lucide="file-check-2" class="w-4 h-4"></i> Check-up &amp; billing record</span></div>
  <dl class="dg-facts dg-facts-5">
    <div><dt>Actual check-up date</dt><dd><?= hr_e($view['actual_checkup_date']) ?></dd></div>
    <div><dt>Routing slip</dt><dd><?php if ($view['routing_slip_file']): ?><a class="dg-file" href="<?= hr_e(diag_file_url($view, 'routing')) ?>" target="_blank" rel="noopener" data-native-navigation><?= hr_e($view['routing_slip_name'] ?: 'Routing slip') ?></a><?php else: ?><span class="hr-muted">Sample record: no file kept</span><?php endif; ?></dd></div>
    <div><dt>SOA # / date</dt><dd><?= $view['soa_ref'] ? hr_e($view['soa_ref']) . ' · ' . hr_e($view['soa_date']) : '<span class="hr-muted">Pending HR</span>' ?></dd></div>
    <div><dt>Amount</dt><dd><?= $view['soa_amount'] !== null ? hr_money($view['soa_amount']) : '<span class="hr-muted">Pending HR</span>' ?></dd></div>
    <div><dt>Payment due date</dt><dd><?= $view['soa_due_date'] ? hr_e($view['soa_due_date']) : '<span class="hr-muted">Pending HR</span>' ?></dd></div>
  </dl>
</section>
<?php endif; ?>

<section class="hr-card">
  <div class="hr-card-title"><span class="dg-ct"><i data-lucide="history" class="w-4 h-4"></i> History</span></div>
  <ol class="hr-timeline">
    <?php foreach (array_reverse($events) as $event): ?>
      <li><strong><?= hr_e($event['action']) ?></strong><?= $event['actor'] ? ' · ' . hr_e($event['actor']) : '' ?>
        <?php if ($event['note']): ?><br><?= hr_e($event['note']) ?><?php endif; ?><time><?= hr_datetime($event['created_at']) ?></time></li>
    <?php endforeach; ?>
  </ol>
</section>

<?php else: ?>
<section class="hr-card">
  <form method="get" class="hr-filters dg-toolbar" role="search">
    <label class="hr-field dg-search"><span>Search</span><input type="search" name="q" value="<?= hr_e($search) ?>" placeholder="Ref #, name, position, branch or status…"></label>
    <label class="hr-field"><span>Status</span><select name="status" onchange="this.form.requestSubmit()">
      <option value="">All statuses (<?= (int) array_sum($counts) ?>)</option>
      <?php foreach (DIAG_STATUSES as $option): ?><option value="<?= hr_e($option) ?>"<?= $status === $option ? ' selected' : '' ?>><?= hr_e($option) ?> (<?= (int) ($counts[$option] ?? 0) ?>)</option><?php endforeach; ?>
    </select></label>
    <button class="ui-button ui-button-secondary" type="submit">Search</button>
    <?php if ($canRequest): ?><a class="ui-button ui-button-primary dg-create" href="<?= hr_e(app_url('/diagnostics/new.php')) ?>"><i data-lucide="plus" class="w-4 h-4"></i> Create schedule request</a><?php endif; ?>
  </form>
  <?php if ($status !== ''): ?><p class="hr-muted" style="margin:8px 0 0"><?= hr_e(diag_status_help($status)) ?></p><?php endif; ?>
</section>
<section class="hr-card">
  <div class="ui-table-scroll"><table class="ui-table dg-list"><thead><tr><th>Ref #</th><th>Patient name</th><th>Position</th><th>Diagnostic center branch</th><th>Schedule date</th><th>Cost center</th><th>Status</th><th>Actions</th></tr></thead><tbody>
  <?php foreach ($rows as $row): $link = hr_self(['id' => $row['request_id']]); ?>
    <tr><td data-label="Ref #"><a class="hr-link" href="<?= hr_e($link) ?>"><?= hr_e($row['ref_no']) ?></a></td>
      <td data-label="Patient name"><?= hr_e($row['patient_name']) ?><br><small class="hr-muted"><?= hr_e($row['gender']) ?></small></td>
      <td data-label="Position"><?= hr_e($row['position_title']) ?></td><td data-label="Diagnostic center"><?= hr_e($row['branch_name']) ?></td>
      <td data-label="Schedule date"><?= hr_e($row['schedule_date']) ?></td><td data-label="Cost center"><?= hr_e($row['cost_center']) ?></td>
      <td data-label="Status"><?= hr_badge($row['status']) ?></td>
      <td data-label=""><a class="ui-action ui-action-view" href="<?= hr_e($link) ?>">View</a></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows) {
      echo hr_empty(8, $search !== '' || $status !== '' ? 'No requests match your search.' : ($canRequest ? 'No schedule requests yet. Use "Create schedule request" to book your check-up.' : 'No schedule requests yet.'));
  } ?>
  </tbody></table></div>
</section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
