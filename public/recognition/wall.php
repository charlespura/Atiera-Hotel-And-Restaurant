<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('recognition.post');

$me = hr_me();
$canModerate = hr_can('recognition.moderate');

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'post') {
        $to = hr_in('to_employee_id');
        $message = trim(mb_substr(hr_in('message'), 0, 500));
        $recipient = hr_employee($to);
        if (!$recipient || $recipient['status'] > 2) {
            hr_flash('danger', 'Choose a co-worker to recognize.');
        } elseif ($to === $me['employee_id']) {
            hr_flash('danger', 'Recognize a co-worker, not yourself.');
        } elseif (!hr_configurable_type_is_active('recognition_badge', hr_in('badge')) || strlen($message) < 10) {
            hr_flash('danger', 'Choose a badge and write at least a short message (10+ characters).');
        } else {
            $id = hr_uuid();
            hr_exec(
                'INSERT INTO recognitions (recognition_id, from_employee_id, to_employee_id, badge, message) VALUES (?, ?, ?, ?, ?)',
                [$id, $me['employee_id'], $to, hr_in('badge'), $message]
            );
            if ($recipient['user_id']) {
                hr_notify('employee', $recipient['user_id'], null, 'recognitions', $id, 'You were recognized: ' . hr_in('badge'), $me['name'] . ': ' . $message);
            }
            hr_flash('success', 'Recognition posted. Thank you for appreciating your co-worker!');
        }
    }
    if (in_array($action, ['hide', 'show'], true) && $canModerate) {
        hr_exec('UPDATE recognitions SET is_hidden = ? WHERE recognition_id = ?', [$action === 'hide' ? 1 : 0, hr_in('id')]);
        hr_flash('info', $action === 'hide' ? 'Post hidden.' : 'Post visible again.');
    }
    hr_redirect(hr_self());
}

$posts = hr_all(
    "SELECT r.*, CONCAT(f.first_name, ' ', f.last_name) AS from_name, CONCAT(t.first_name, ' ', t.last_name) AS to_name, d.name AS to_department
       FROM recognitions r JOIN employees f ON f.employee_id = r.from_employee_id JOIN employees t ON t.employee_id = r.to_employee_id
       LEFT JOIN departments d ON d.department_id = t.department_id
      WHERE r.is_hidden = 0 OR ? = 1 ORDER BY r.created_at DESC LIMIT 100",
    [$canModerate ? 1 : 0]
);
$leaders = hr_all(
    "SELECT CONCAT(t.first_name, ' ', t.last_name) AS name, COUNT(*) AS n FROM recognitions r JOIN employees t ON t.employee_id = r.to_employee_id
      WHERE r.is_hidden = 0 AND r.created_at >= DATE_SUB(CURDATE(), INTERVAL 90 DAY) GROUP BY r.to_employee_id ORDER BY n DESC LIMIT 5"
);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Recognition wall'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Recognition', 'recognition'); ?>

<div class="hr-split hr-split-form">
  <div>
    <?php foreach ($posts as $post): ?>
      <article class="hr-card hr-kudos"<?= $post['is_hidden'] ? ' style="opacity:.55"' : '' ?>>
        <div class="hr-kudos-badge">★ <?= hr_e($post['badge']) ?></div>
        <p style="margin:6px 0"><strong><?= hr_e($post['to_name']) ?></strong> <span class="hr-muted">· <?= hr_e($post['to_department']) ?></span></p>
        <p style="margin:0 0 8px"><?= hr_e($post['message']) ?></p>
        <div class="hr-actions" style="justify-content:space-between"><small class="hr-muted">From <?= hr_e($post['from_name']) ?> · <?= hr_datetime($post['created_at']) ?></small>
          <?php if ($canModerate): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($post['recognition_id']) ?>">
            <button class="ui-action" name="action" value="<?= $post['is_hidden'] ? 'show' : 'hide' ?>"><?= $post['is_hidden'] ? 'Show' : 'Hide' ?></button></form><?php endif; ?></div>
      </article>
    <?php endforeach; ?>
    <?php if (!$posts): ?><div class="hr-card hr-muted">No recognitions yet. Be the first to thank a co-worker!</div><?php endif; ?>
  </div>
  <aside>
    <section class="hr-card">
      <div class="hr-card-title">Recognize a co-worker</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="post">
        <label class="hr-field"><span>Co-worker</span><select name="to_employee_id" required><?= hr_employee_options() ?></select></label>
        <label class="hr-field"><span>Badge<?php if (hr_scope('recognition.moderate') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=recognition_badge')) ?>">Manage types</a><?php endif; ?></span><select name="badge" required><?= hr_options(hr_configurable_type_values('recognition_badge'), null, true) ?></select></label>
        <label class="hr-field"><span>Message</span><textarea name="message" rows="3" required minlength="10" maxlength="500" placeholder="Thanks for covering my shift during the banquet!"></textarea></label>
        <button class="ui-button ui-button-primary" type="submit">Post</button>
      </form>
    </section>
    <section class="hr-card">
      <div class="hr-card-title">Most recognized <small>last 90 days</small></div>
      <?php foreach ($leaders as $i => $leader): ?><div class="hr-bar-row"><span><?= $i + 1 ?>. <?= hr_e($leader['name']) ?></span><div class="hr-progress"><span style="width:<?= round($leader['n'] / max(1, $leaders[0]['n']) * 100) ?>%"></span></div><span><?= (int) $leader['n'] ?></span></div><?php endforeach; ?>
      <?php if (!$leaders): ?><p class="hr-muted">No data yet.</p><?php endif; ?>
    </section>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
