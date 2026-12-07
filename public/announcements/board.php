<?php
/**
 * Announcements and policies with "I have read this" acknowledgment.
 *   Everyone signed in reads what is addressed to them (everyone, or their department).
 *   announcement.manage: HR (all scope) posts to everyone or any department; managers (department
 *   scope) post to their own department. Posters see who has and has not acknowledged.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';

$me = hr_me();
$myDept = (string) ($me['department_id'] ?? '');
$manageScope = hr_scope('announcement.manage'); // null, 'department' or 'all'

/** Can the signed-in user read this announcement? */
function announcement_visible(array $a, string $myDept, ?string $manageScope): bool
{
    if ($manageScope === 'all') {
        return true;
    }
    $forMe = $a['department_id'] === null || $a['department_id'] === $myDept;
    return $forMe && ($a['status'] === 'Published' || $manageScope === 'department');
}

/** Can the signed-in user manage (archive, see the report of) this announcement? */
function announcement_manageable(array $a, string $myDept, ?string $manageScope): bool
{
    return $manageScope === 'all' || ($manageScope === 'department' && $a['department_id'] !== null && $a['department_id'] === $myDept);
}

/** Active employees the announcement is addressed to. */
function announcement_audience(?string $departmentId): array
{
    return hr_all(
        "SELECT e.employee_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name
                     FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
                    WHERE e.status IN (1, 2)" . ($departmentId ? ' AND e.department_id = ?' : '') . ' ORDER BY e.last_name, e.first_name',
        $departmentId ? [$departmentId] : []
    );
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    if ($action === 'post') {
        hr_require('announcement.manage');
        $title = mb_substr(hr_in('title'), 0, 200);
        $body = mb_substr(trim((string) ($_POST['body'] ?? '')), 0, 20000);
        $category = hr_in('category');
        if (!hr_configurable_type_is_active('announcement_category', $category)) {
            hr_flash('danger', 'Choose an active announcement type.');
            hr_redirect(hr_self());
        }
        // Managers can only post to their own department.
        $department = $manageScope === 'all' ? (hr_in('department_id') ?: null) : ($myDept ?: null);
        if ($manageScope !== 'all' && !$department) {
            hr_flash('danger', 'Your account has no department, so you cannot post department announcements.');
            hr_redirect(hr_self());
        }
        if ($title === '' || $body === '') {
            hr_flash('danger', 'Enter a title and the message.');
            hr_redirect(hr_self());
        }
        $attachment = null;
        if (!empty($_FILES['attachment']['name'])) {
            try {
                $attachment = hr_store_upload($_FILES['attachment'], 'announcements', ['pdf']);
            } catch (RuntimeException $error) {
                hr_flash('danger', 'Attachment: ' . $error->getMessage());
                hr_redirect(hr_self());
            }
        }
        $id = hr_uuid();
        hr_exec(
            'INSERT INTO announcements (announcement_id, title, body, category, department_id, requires_ack, attachment_path, expires_on, posted_by, posted_by_name)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $title, $body, $category, $department, hr_in('requires_ack') === '1' ? 1 : 0, $attachment, hr_date_in('expires_on'), $me['user_id'], $me['name']]
        );
        $sent = 0;
        foreach (announcement_audience($department) as $person) {
            if ($person['user_id'] && $person['user_id'] !== $me['user_id']) {
                hr_notify(
                    'employee',
                    $person['user_id'],
                    $department,
                    'announcements',
                    $id,
                    $category . ': ' . $title,
                    hr_in('requires_ack') === '1' ? 'Please read it and click "I have read this".' : mb_strimwidth(preg_replace('/\s+/', ' ', $body), 0, 160, '…')
                );
                $sent++;
            }
        }
        hr_audit('hr2.announcement.post', ['announcement_id' => $id, 'department_id' => $department, 'notified' => $sent]);
        hr_flash('success', "Posted. $sent people were notified.");
    }

    if ($action === 'ack') {
        $a = hr_one('SELECT * FROM announcements WHERE announcement_id = ?', [hr_in('announcement_id')]);
        if (!$a || $a['status'] !== 'Published' || !($a['department_id'] === null || $a['department_id'] === $myDept) || empty($me['employee_id'])) {
            hr_flash('warning', 'This announcement is not addressed to you.');
        } else {
            hr_exec('INSERT IGNORE INTO announcement_acknowledgments (announcement_id, employee_id) VALUES (?, ?)', [$a['announcement_id'], $me['employee_id']]);
            hr_flash('success', 'Thank you. Your acknowledgment was recorded.');
        }
    }

    if ($action === 'archive') {
        $a = hr_one('SELECT * FROM announcements WHERE announcement_id = ?', [hr_in('announcement_id')]);
        if (!$a || !announcement_manageable($a, $myDept, $manageScope)) {
            hr_forbidden();
        }
        hr_exec("UPDATE announcements SET status = 'Archived' WHERE announcement_id = ?", [$a['announcement_id']]);
        hr_flash('info', 'Archived. It no longer shows to employees.');
    }
    hr_redirect(hr_self());
}

// Attachment download (audience or managers only).
if (hr_get('file') !== '') {
    $a = hr_one('SELECT * FROM announcements WHERE announcement_id = ?', [hr_get('file')]);
    if (!$a || !$a['attachment_path'] || !announcement_visible($a, $myDept, $manageScope)) {
        hr_forbidden('Attachment not available.');
    }
    hr_send_private_file($a['attachment_path'], preg_replace('/\s+/', '-', $a['title']));
}

// Acknowledgment report for one announcement.
$report = null;
if (hr_get('report') !== '') {
    $report = hr_one('SELECT * FROM announcements WHERE announcement_id = ?', [hr_get('report')]);
    if (!$report || !announcement_manageable($report, $myDept, $manageScope)) {
        hr_forbidden();
    }
    $acks = array_column(hr_all('SELECT employee_id, acknowledged_at FROM announcement_acknowledgments WHERE announcement_id = ?', [$report['announcement_id']]), 'acknowledged_at', 'employee_id');
    $audience = announcement_audience($report['department_id']);
}

$today = date('Y-m-d');
$feed = hr_all(
    "SELECT a.*, d.name AS department_name, k.acknowledged_at
                  FROM announcements a LEFT JOIN departments d ON d.department_id = a.department_id
                  LEFT JOIN announcement_acknowledgments k ON k.announcement_id = a.announcement_id AND k.employee_id = ?
                 WHERE a.status = 'Published' AND (a.expires_on IS NULL OR a.expires_on >= ?) AND (a.department_id IS NULL OR a.department_id = ?)
                 ORDER BY (a.requires_ack = 1 AND k.acknowledged_at IS NULL) DESC, a.published_at DESC",
    [$me['employee_id'] ?? '', $today, $myDept]
);
$managed = [];
if ($manageScope) {
    $managed = hr_all(
        "SELECT a.*, d.name AS department_name,
                              (SELECT COUNT(*) FROM announcement_acknowledgments k WHERE k.announcement_id = a.announcement_id) AS acks,
                              (SELECT COUNT(*) FROM employees e WHERE e.status IN (1, 2) AND (a.department_id IS NULL OR e.department_id = a.department_id)) AS audience
                         FROM announcements a LEFT JOIN departments d ON d.department_id = a.department_id
                        WHERE " . ($manageScope === 'all' ? '1 = 1' : 'a.department_id = ?') . ' ORDER BY a.published_at DESC',
        $manageScope === 'all' ? [] : [$myDept]
    );
}
$departments = $manageScope === 'all' ? array_column(hr_all('SELECT department_id, name FROM departments ORDER BY name'), 'name', 'department_id') : [];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($report ? 'Acknowledgments' : 'Announcements'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Announcements', 'announcements'); ?>

<?php if ($report): $acked = count(array_intersect_key($acks, array_column($audience, null, 'employee_id'))); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Announcements</a></p>
  <section class="hr-card">
    <div class="hr-card-title"><?= hr_e($report['title']) ?> <small><?= $acked ?> of <?= count($audience) ?> acknowledged · <?= hr_e($report['department_id'] ? 'department' : 'everyone') ?></small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Department</th><th>Read and acknowledged</th></tr></thead><tbody>
    <?php foreach ($audience as $p): ?>
      <tr><td data-label="Employee"><?= hr_e($p['name']) ?></td><td data-label="Department"><?= hr_e($p['department_name'] ?? '—') ?></td>
        <td data-label="Acknowledged"><?= isset($acks[$p['employee_id']]) ? hr_badge('Acknowledged') . ' ' . hr_datetime($acks[$p['employee_id']]) : hr_badge('Pending') ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$audience) {
        echo hr_empty(3, 'No active employees in this audience.');
    } ?>
    </tbody></table></div>
  </section>
<?php else: ?>

<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="hr-card-title">For you <small><?= count(array_filter($feed, static fn ($a) => $a['requires_ack'] && !$a['acknowledged_at'])) ?> to acknowledge</small></div>
      <?php foreach ($feed as $a): $pending = $a['requires_ack'] && !$a['acknowledged_at']; ?>
        <article class="hr-card" style="box-shadow:none;margin-top:12px<?= $pending ? ';border-color:var(--accent)' : '' ?>">
          <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between">
            <h2 style="margin:0;font-size:17px;font-weight:700"><?= hr_e($a['title']) ?></h2>
            <span><?= hr_badge($a['category']) ?> <?= $pending ? hr_badge('Pending') : '' ?></span>
          </div>
          <p class="hr-muted" style="margin:4px 0 10px"><?= hr_e($a['posted_by_name']) ?> · <?= hr_datetime($a['published_at']) ?> · <?= hr_e($a['department_name'] ?? 'Everyone') ?><?= $a['expires_on'] ? ' · until ' . hr_date($a['expires_on']) : '' ?></p>
          <div class="careers-prose"><?= hr_e($a['body']) ?></div>
          <div class="hr-actions" style="margin-top:12px">
            <?php if ($a['attachment_path']): ?><a class="ui-action ui-action-view" href="<?= hr_e(hr_self(['file' => $a['announcement_id']])) ?>" data-native-navigation target="_blank" rel="noopener">Open attachment (PDF)</a><?php endif; ?>
            <?php if ($pending): ?>
              <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="ack"><input type="hidden" name="announcement_id" value="<?= hr_e($a['announcement_id']) ?>">
                <button class="ui-button ui-button-primary" type="submit">I have read and understood this</button></form>
            <?php elseif ($a['acknowledged_at']): ?>
              <span class="hr-muted">You acknowledged this on <?= hr_datetime($a['acknowledged_at']) ?>.</span>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
      <?php if (!$feed): ?><p class="hr-muted">No announcements right now.</p><?php endif; ?>
    </section>

    <?php if ($manageScope): ?>
    <section class="hr-card">
      <div class="hr-card-title">Posted <small><?= $manageScope === 'all' ? 'all announcements' : 'your department' ?></small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Title</th><th>For</th><th>Posted</th><th>Acknowledged</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($managed as $a): ?>
        <tr>
          <td data-label="Title"><?= hr_e($a['title']) ?><br><small class="hr-muted"><?= hr_e($a['category']) ?> · <?= hr_e($a['posted_by_name']) ?></small></td>
          <td data-label="For"><?= hr_e($a['department_name'] ?? 'Everyone') ?></td>
          <td data-label="Posted"><?= hr_date($a['published_at']) ?></td>
          <td data-label="Acknowledged"><?= $a['requires_ack'] ? (int) $a['acks'] . ' of ' . (int) $a['audience'] : '<span class="hr-muted">Not required</span>' ?></td>
          <td data-label="Status"><?= hr_badge($a['status']) ?></td>
          <td data-label="">
            <?php if ($a['requires_ack']): ?><a class="ui-action ui-action-view" href="<?= hr_e(hr_self(['report' => $a['announcement_id']])) ?>">Who read it</a><?php endif; ?>
            <?php if ($a['status'] === 'Published'): ?>
              <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="archive"><input type="hidden" name="announcement_id" value="<?= hr_e($a['announcement_id']) ?>">
                <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Archive this announcement?" data-ui-confirm-message="Employees will no longer see it. Acknowledgments are kept." data-ui-confirm-accept="Archive">Archive</button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$managed) {
          echo hr_empty(6, 'Nothing posted yet.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>

  <?php if ($manageScope): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Post an announcement or policy</div>
    <form method="post" enctype="multipart/form-data" class="hr-form announcement-post-form" data-native-navigation><?= hr_csrf_field() ?><input type="hidden" name="action" value="post">
      <label class="hr-field"><span>Title</span><input name="title" required maxlength="200"></label>
      <div class="hr-field">
        <div class="announcement-type-heading">
          <label class="hr-label" for="announcementCategory">Type</label>
          <?php if (hr_scope('announcement.manage') === 'all'): ?><a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=announcement_category')) ?>">Manage types</a><?php endif; ?>
        </div>
        <select id="announcementCategory" name="category"><?= hr_options(hr_configurable_type_values('announcement_category'), 'Announcement') ?></select>
      </div>
      <label class="hr-field"><span>For</span>
        <?php if ($manageScope === 'all'): ?><select name="department_id"><?= hr_options_map(['' => 'Everyone'] + $departments, '') ?></select>
        <?php else: ?><input value="My department only" disabled><?php endif; ?></label>
      <label class="hr-field"><span>Show until (optional)</span><input type="date" name="expires_on" min="<?= date('Y-m-d') ?>"></label>
      <label class="hr-field"><span>Message</span><textarea name="body" rows="5" required maxlength="20000"></textarea></label>
      <label class="hr-field"><span>Attachment (optional)</span><input type="file" name="attachment" accept=".pdf"><small class="hr-muted">PDF, up to 5 MB. For example the full policy.</small></label>
      <label class="hr-check"><input type="checkbox" name="requires_ack" value="1"><span>Employees must click "I have read this" (use for policies)</span></label>
      <button class="ui-button ui-button-primary" type="submit">Post and notify</button>
    </form>
  </aside>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
