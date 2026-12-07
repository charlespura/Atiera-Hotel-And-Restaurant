<?php
/**
 * ADM Visitor management.
 *   visitor.register: pre-register your own visitors (you are the host); see and cancel them.
 *   visitor.manage:   front desk / Administrative office: today's board, walk-ins for any host,
 *                     check-in (badge, type of ID shown) and check-out, full visitor log.
 * The host is notified when their visitor checks in. Applicants with an on-site interview are
 * pre-registered automatically by HR1 (source = Interview). Only the type of ID is recorded,
 * never the ID number.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require_any('visitor.register', 'visitor.manage');

$me = hr_me();
$canManage = hr_can('visitor.manage');

function visitor(string $id): ?array
{
    return hr_one('SELECT v.*, e.user_id AS host_user_id FROM visitors v LEFT JOIN employees e ON e.employee_id = v.host_employee_id WHERE v.visit_id = ?', [$id]);
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    if ($action === 'register') {
        hr_require('visitor.register');
        $name = mb_substr(hr_in('visitor_name'), 0, 128);
        $purpose = mb_substr(hr_in('purpose'), 0, 255);
        $walkIn = $canManage && hr_in('walk_in') === '1';
        $idType = hr_in('id_type');
        $expected = $walkIn ? date('Y-m-d H:i:s') : (($d = DateTime::createFromFormat('Y-m-d\TH:i', hr_in('expected_at'))) ? $d->format('Y-m-d H:i:00') : null);
        // Front desk can register for any host; everyone else hosts their own visitors.
        $host = $canManage && hr_in('host_employee_id') !== '' ? hr_one("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id = ?", [hr_in('host_employee_id')])
            : (!empty($me['employee_id']) ? hr_one("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id = ?", [$me['employee_id']]) : null);
        $error = null;
        if ($name === '' || $purpose === '') {
            $error = 'Enter the visitor\'s name and the purpose of the visit.';
        } elseif ($walkIn && $idType !== '' && !hr_configurable_type_is_active('visitor_id_type', $idType)) {
            $error = 'Choose an active visitor ID type.';
        } elseif (!$host) {
            $error = 'Choose the host employee.';
        } elseif (!$expected) {
            $error = 'Enter when the visitor is expected.';
        } elseif (!$walkIn && strtotime($expected) < strtotime('-1 hour')) {
            $error = 'The expected time is in the past.';
        }
        if ($error) {
            hr_flash('danger', $error);
        } else {
            $id = hr_uuid();
            hr_exec(
                'INSERT INTO visitors (visit_id, visitor_name, company, phone, purpose, host_employee_id, host_name, expected_at, checked_in_at, badge_no, id_type, status, registered_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $name, hr_in('company') ?: null, hr_in('phone') ?: null, $purpose, $host['employee_id'], $host['name'], $expected,
                 $walkIn ? date('Y-m-d H:i:s') : null, $walkIn ? (mb_substr(hr_in('badge_no'), 0, 20) ?: null) : null,
                 $walkIn ? ($idType ?: null) : null, $walkIn ? 'Inside' : 'Expected', $me['user_id']]
            );
            if ($walkIn) {
                $v = visitor($id);
                if ($v['host_user_id'] && $v['host_user_id'] !== $me['user_id']) {
                    hr_notify('employee', $v['host_user_id'], null, 'visitors', $id, 'Your visitor has arrived', $name . ($v['company'] ? ' (' . $v['company'] . ')' : '') . ' is at the front desk: ' . $purpose . '.');
                }
            }
            hr_flash('success', $walkIn ? "$name checked in." : "$name is pre-registered. The front desk will expect them.");
        }
    }

    $v = in_array($action, ['check_in', 'check_out', 'cancel'], true) ? visitor(hr_in('visit_id')) : null;
    if ($action === 'cancel') {
        if (!$v || $v['status'] !== 'Expected' || ($v['host_employee_id'] !== $me['employee_id'] && !$canManage)) {
            hr_flash('warning', 'This visit cannot be cancelled.');
        } else {
            hr_exec("UPDATE visitors SET status = 'Cancelled' WHERE visit_id = ?", [$v['visit_id']]);
            hr_flash('info', 'Visit cancelled.');
        }
    }
    if ($action === 'check_in') {
        hr_require('visitor.manage');
        if (!$v || $v['status'] !== 'Expected') {
            hr_flash('warning', 'This visitor is not waiting to check in.');
        } else {
            $idType = hr_in('id_type');
            if ($idType !== '' && !hr_configurable_type_is_active('visitor_id_type', $idType)) {
                hr_flash('danger', 'Choose an active visitor ID type.');
            } else {
                hr_exec(
                    "UPDATE visitors SET status = 'Inside', checked_in_at = NOW(), badge_no = ?, id_type = ? WHERE visit_id = ?",
                    [mb_substr(hr_in('badge_no'), 0, 20) ?: null, $idType ?: null, $v['visit_id']]
                );
                if ($v['host_user_id']) {
                    hr_notify(
                        'employee',
                        $v['host_user_id'],
                        null,
                        'visitors',
                        $v['visit_id'],
                        'Your visitor has arrived',
                        $v['visitor_name'] . ($v['company'] ? ' (' . $v['company'] . ')' : '') . ' is at the front desk: ' . $v['purpose'] . '.'
                    );
                }
                hr_flash('success', $v['visitor_name'] . ' checked in. The host was notified.');
            }
        }
    }
    if ($action === 'check_out') {
        hr_require('visitor.manage');
        if (!$v || $v['status'] !== 'Inside') {
            hr_flash('warning', 'This visitor is not inside.');
        } else {
            hr_exec("UPDATE visitors SET status = 'Left', checked_out_at = NOW() WHERE visit_id = ?", [$v['visit_id']]);
            hr_flash('success', $v['visitor_name'] . ' checked out.');
        }
    }
    hr_redirect(hr_self(array_filter(['date' => hr_in('date')])));
}

$date = hr_date_in('date') ?: date('Y-m-d');
$board = $canManage ? hr_all("SELECT * FROM visitors WHERE (DATE(expected_at) = ? AND status <> 'Cancelled') OR status = 'Inside'
                                ORDER BY FIELD(status, 'Inside', 'Expected', 'Left'), expected_at", [$date]) : [];
$inside = count(array_filter($board, static fn ($v) => $v['status'] === 'Inside'));
$mine = hr_all("SELECT * FROM visitors WHERE host_employee_id = ? AND expected_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) ORDER BY expected_at DESC", [$me['employee_id'] ?? '']);
$q = hr_get('q');
$log = $canManage && $q !== '' ? hr_all("SELECT * FROM visitors WHERE visitor_name LIKE ? OR company LIKE ? OR host_name LIKE ? ORDER BY expected_at DESC", ["%$q%", "%$q%", "%$q%"]) : [];
$hosts = $canManage ? array_column(hr_all("SELECT employee_id, CONCAT(first_name, ' ', last_name, ' · ', COALESCE(d.name, '')) AS label FROM employees e
                                            LEFT JOIN departments d ON d.department_id = e.department_id WHERE e.status IN (1, 2) ORDER BY first_name, last_name"), 'label', 'employee_id') : [];
$time = static fn (?string $t) => $t ? date('g:i A', strtotime($t)) : '—';
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Visitors | Visitor log'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Visitors | Visitor log', 'adm_visitors'); ?>

<div class="hr-split hr-split-form">
  <div>
    <?php if ($canManage): ?>
    <section class="hr-card">
      <div class="hr-card-title"><span>Front desk <small><?= $inside ?> inside now</small></span>
        <form method="get" class="hr-inline-form"><label class="hr-muted">Day <input class="hr-input" type="date" name="date" value="<?= hr_e($date) ?>" onchange="this.form.submit()"></label></form></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Visitor</th><th>Host and purpose</th><th>Expected</th><th>In / out</th><th>Status</th><th>Front desk</th></tr></thead><tbody>
      <?php foreach ($board as $v): ?>
        <tr>
          <td data-label="Visitor"><strong><?= hr_e($v['visitor_name']) ?></strong><br><small class="hr-muted"><?= hr_e($v['company'] ?? '') ?><?= $v['source'] === 'Interview' ? ' · interview' : '' ?></small></td>
          <td data-label="Host"><?= hr_e($v['host_name']) ?><br><small class="hr-muted"><?= hr_e($v['purpose']) ?></small></td>
          <td data-label="Expected"><?= hr_date($v['expected_at'], 'M j') ?> <?= $time($v['expected_at']) ?></td>
          <td data-label="In / out"><?= $time($v['checked_in_at']) ?> – <?= $time($v['checked_out_at']) ?><?= $v['badge_no'] ? '<br><small class="hr-muted">Badge ' . hr_e($v['badge_no']) . ($v['id_type'] ? ' · ' . hr_e($v['id_type']) : '') . '</small>' : '' ?></td>
          <td data-label="Status"><?= hr_badge($v['status']) ?></td>
          <td data-label="Front desk">
            <?php if ($v['status'] === 'Expected'): ?>
              <form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="visit_id" value="<?= hr_e($v['visit_id']) ?>"><input type="hidden" name="date" value="<?= hr_e($date) ?>">
                <input class="hr-input" name="badge_no" maxlength="20" placeholder="Badge no." style="width:100px" aria-label="Badge number">
                <select class="hr-input" name="id_type" aria-label="ID shown"><?= hr_options(hr_configurable_type_values('visitor_id_type'), null, true, 'ID shown…') ?></select>
                <button class="ui-action ui-action-approve" name="action" value="check_in">Check in</button>
                <button class="ui-action ui-action-delete" name="action" value="cancel">Cancel</button></form>
            <?php elseif ($v['status'] === 'Inside'): ?>
              <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="visit_id" value="<?= hr_e($v['visit_id']) ?>"><input type="hidden" name="date" value="<?= hr_e($date) ?>">
                <button class="ui-action" name="action" value="check_out">Check out</button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$board) {
          echo hr_empty(6, 'No visitors expected this day.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <section class="hr-card">
      <div class="hr-card-title">My visitors <small>You are the host · last 30 days and upcoming</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Visitor</th><th>Purpose</th><th>Expected</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($mine as $v): ?>
        <tr><td data-label="Visitor"><?= hr_e($v['visitor_name']) ?><br><small class="hr-muted"><?= hr_e($v['company'] ?? '') ?></small></td><td data-label="Purpose"><?= hr_e($v['purpose']) ?></td>
          <td data-label="Expected"><?= hr_datetime($v['expected_at']) ?></td><td data-label="Status"><?= hr_badge($v['status']) ?></td>
          <td data-label=""><?php if ($v['status'] === 'Expected'): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="visit_id" value="<?= hr_e($v['visit_id']) ?>">
            <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel this visit?" data-ui-confirm-accept="Cancel visit">Cancel</button></form><?php endif; ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$mine) {
          echo hr_empty(5, 'No visitors.');
      } ?>
      </tbody></table></div>
    </section>

    <?php if ($canManage): ?>
    <section class="hr-card">
      <div class="hr-card-title">Visitor log</div>
      <form method="get" class="hr-inline-form" style="margin-bottom:12px"><input class="hr-input" name="q" value="<?= hr_e($q) ?>" placeholder="Search visitor, company or host" aria-label="Search the visitor log">
        <button class="ui-button ui-button-secondary" type="submit">Search</button></form>
      <?php if ($q !== ''): ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Visitor</th><th>Host</th><th>Date</th><th>In / out</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($log as $v): ?>
        <tr><td data-label="Visitor"><?= hr_e($v['visitor_name']) ?><br><small class="hr-muted"><?= hr_e($v['company'] ?? '') ?></small></td><td data-label="Host"><?= hr_e($v['host_name']) ?></td>
          <td data-label="Date"><?= hr_date($v['expected_at']) ?></td><td data-label="In / out"><?= $time($v['checked_in_at']) ?> – <?= $time($v['checked_out_at']) ?></td><td data-label="Status"><?= hr_badge($v['status']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$log) {
          echo hr_empty(5, 'No visits found.');
      } ?>
      </tbody></table></div>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>

  <?php if (hr_can('visitor.register')): ?>
  <aside class="hr-card">
    <div class="hr-card-title"><?= $canManage ? 'Register a visitor' : 'Pre-register my visitor' ?></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="register">
      <label class="hr-field"><span>Visitor name</span><input name="visitor_name" required maxlength="128"></label>
      <label class="hr-field"><span>Company (optional)</span><input name="company" maxlength="128"></label>
      <label class="hr-field"><span>Mobile (optional)</span><input name="phone" maxlength="32" inputmode="tel"></label>
      <label class="hr-field"><span>Purpose</span><input name="purpose" required maxlength="255" placeholder="For example: supplier meeting, delivery"></label>
      <?php if ($canManage): ?><label class="hr-field"><span>Host</span><select name="host_employee_id"><?= hr_options_map(['' => 'Me'] + $hosts, '') ?></select></label><?php endif; ?>
      <label class="hr-field"><span>Expected</span><input type="datetime-local" name="expected_at" value="<?= date('Y-m-d\TH:i', strtotime('+1 hour')) ?>"></label>
      <?php if ($canManage): ?>
        <label class="hr-check"><input type="checkbox" name="walk_in" value="1"><span>Walk-in: check in now</span></label>
        <label class="hr-field"><span>Badge no. (walk-in)</span><input name="badge_no" maxlength="20"></label>
        <label class="hr-field"><span>ID shown (walk-in)<?php if (hr_scope('visitor.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=visitor_id_type')) ?>">Manage types</a><?php endif; ?></span><select name="id_type"><?= hr_options(hr_configurable_type_values('visitor_id_type'), null, true, 'Choose…') ?></select><small class="hr-muted">Only the type of ID is recorded, not the number.</small></label>
      <?php endif; ?>
      <button class="ui-button ui-button-primary" type="submit"><?= $canManage ? 'Register' : 'Pre-register' ?></button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
