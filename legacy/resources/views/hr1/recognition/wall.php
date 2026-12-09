<?php
/**
 * hr1/recognition/wall.php, drawn by app/Http/Controllers/Hr1/Recognition/WallController.php.
 *
 * Values from the controller: $canModerate, $leaders, $posts.
 */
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
        <label class="hr-field"><span>Badge<?php if (hr_scope('recognition.moderate') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=recognition_badge')) ?>">Manage types</a><?php endif; ?></span><select name="badge" required><?= hr_options(hr_configurable_type_values('recognition_badge'), null, true) ?></select></label>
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
