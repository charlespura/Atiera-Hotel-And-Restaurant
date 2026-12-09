<?php
/**
 * shared/helpdesk/new.php, drawn by app/Http/Controllers/Shared/Helpdesk/NewController.php.
 *
 * Values from the controller: $canMarkRoom, $categories, $departments, $foundItem (Lost & Found item or null), $form, $rooms.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Helpdesk | New request'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Helpdesk | New request', 'shared_helpdesk'); ?>

<div class="hr-split hr-split-form">
  <aside class="hr-card hr-split-help">
    <div class="hr-card-title">How it works</div>
    <ol class="hr-timeline">
      <li>Choose the department that should fix it, for example Housekeeping for a broken aircon or Logistics for supplies.</li>
      <li>The department picks it up and keeps you posted here and in your bell.</li>
      <li>When it is fixed, confirm it, or reopen it if it is not.</li>
    </ol>
    <p class="hr-muted">The priority sets the target time: Urgent and High are answered first.</p>
  </aside>

  <section class="hr-card">
    <div class="hr-card-title">New request</div>
    <?php if ($foundItem): ?><div class="hr-alert hr-alert-info">From Lost &amp; Found item <?= hr_e($foundItem['tag_no']) ?>. The item stays linked to the request.</div><?php endif; ?>
    <?php if (!$categories): ?>
      <p class="hr-alert hr-alert-warning">No request categories yet. Ask a helpdesk administrator to add them.</p>
    <?php else: ?>
    <form method="post" enctype="multipart/form-data" class="hr-form" data-native-navigation><?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
      <?php if ($foundItem): ?><input type="hidden" name="lost_item_id" value="<?= hr_e($foundItem['item_id']) ?>"><?php endif; ?>
      <div class="hr-form-row">
        <label class="hr-field"><span>Send to department</span><select name="department_id" id="hdDepartment" required><option value="">Choose a department</option><?php foreach ($departments as $d): ?><option value="<?= hr_e($d['department_id']) ?>"><?= hr_e($d['name']) ?></option><?php endforeach; ?></select></label>
        <label class="hr-field"><span>Category</span><select name="category_id" id="hdCategory" required disabled><option value="">Choose a department first</option><?php foreach ($categories as $c): ?><option value="<?= hr_e($c['category_id']) ?>" data-department="<?= hr_e($c['department_id']) ?>"><?= hr_e($c['name']) ?></option><?php endforeach; ?></select></label>
        <label class="hr-field"><span>Priority</span><select name="priority" required><option>Normal</option><option>Low</option><option>High</option><option>Urgent</option></select></label>
      </div>
      <label class="hr-field"><span>Title</span><input name="title" maxlength="200" required placeholder="For example: Aircon not cooling in Room 204" value="<?= hr_e($form['title']) ?>"></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Location (optional)</span><input name="location" maxlength="160" placeholder="For example: Room 204" value="<?= hr_e($form['location']) ?>"></label>
        <?php if ($rooms): ?><label class="hr-field"><span>Hotel room (optional)</span><select name="room_id" id="hdRoom"><option value="">No room</option><?php foreach ($rooms as $r): ?><option value="<?= hr_e($r['room_id']) ?>"><?= hr_e($r['room_no']) ?> · <?= hr_e($r['housekeeping_status']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
        <label class="hr-field"><span>Photo (optional)</span><input type="file" name="photo" accept="image/jpeg,image/png"><small class="hr-muted">JPG or PNG, up to 5 MB</small></label>
      </div>
      <?php if ($rooms && $canMarkRoom): ?><label class="hr-check"><input type="checkbox" name="mark_room_out_of_order" value="1" id="hdRoomOutOfOrder"><span>Mark the room Out of Order until the request is resolved</span></label><?php endif; ?>
      <label class="hr-field"><span>Description</span><textarea name="description" rows="5" maxlength="12000" required placeholder="What is wrong or what you need, and anything that helps"><?= hr_e($form['description']) ?></textarea></label>
      <button class="ui-button ui-button-primary" type="submit">Send request</button>
    </form>
    <?php endif; ?>
  </section>
</div>

<script>
(() => {
  const dept = document.getElementById('hdDepartment'), cat = document.getElementById('hdCategory');
  if (!dept || !cat) return;
  const options = [...cat.options].slice(1);
  const update = () => {
    let shown = 0;
    for (const o of options) { const yes = o.dataset.department === dept.value; o.hidden = !yes; o.disabled = !yes; if (yes) shown++; }
    cat.value = '';
    cat.disabled = !dept.value || !shown;
    cat.options[0].textContent = !dept.value ? 'Choose a department first' : (shown ? 'Choose a category' : 'No categories for this department');
    if (shown === 1) { cat.value = options.find(o => !o.disabled).value; }
  };
  dept.addEventListener('change', update);
  update();
  const room = document.getElementById('hdRoom'), mark = document.getElementById('hdRoomOutOfOrder');
  if (room && mark) { const sync = () => { mark.disabled = !room.value; if (!room.value) mark.checked = false; }; room.addEventListener('change', sync); sync(); }
})();
</script>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
