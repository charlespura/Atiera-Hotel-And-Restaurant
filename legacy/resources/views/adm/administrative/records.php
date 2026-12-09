<?php
/**
 * adm/administrative/records.php, drawn by app/Http/Controllers/Adm/Administrative/RecordsController.php.
 *
 * Values from the controller: $canManage, $category, $departments, $due, $linked, $list, $q, $recordCategories, $status, $versions, $view.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Documents & Records | Records'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Documents & Records | Records', 'adm_records'); ?>

<?php if ($view): ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← All documents</a></p>
  <div class="hr-split">
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($view['title']) ?> <?= hr_badge($view['status']) ?></span><small>Version <?= (int) $view['current_version'] ?></small></div>
      <dl class="hr-kv">
        <dt>Category</dt><dd><?= hr_e($view['category']) ?></dd>
        <dt>Access</dt><dd><?= hr_e(RECORD_ACCESS[$view['access']]) ?><?= $view['department_name'] ? ' · ' . hr_e($view['department_name']) : '' ?></dd>
        <dt>Retention</dt><dd><?= $view['retention_years'] ? (int) $view['retention_years'] . ' year(s) · dispose after ' . hr_date($view['dispose_after']) : 'Keep permanently' ?></dd>
        <?php if ($view['description']): ?><dt>Description</dt><dd><?= hr_e($view['description']) ?></dd><?php endif; ?>
        <?php if ($linked): ?><dt>Legal</dt><dd><?php foreach ($linked as $m): ?><a class="hr-link" href="<?= hr_e(app_url('/adm/administrative/legal.php?id=' . rawurlencode($m['matter_id']))) ?>"><?= hr_e($m['type'] . ': ' . $m['title']) ?></a><br><?php endforeach; ?></dd><?php endif; ?>
      </dl>
      <div class="hr-section-title">Versions</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Version</th><th>File</th><th>Uploaded</th><th>Note</th><th></th></tr></thead><tbody>
      <?php foreach ($versions as $v): ?>
        <tr><td data-label="Version">v<?= (int) $v['version_no'] ?></td><td data-label="File"><?= hr_e($v['original_name']) ?><br><small class="hr-muted"><?= number_format($v['file_size'] / 1024, 0) ?> KB</small></td>
          <td data-label="Uploaded"><?= hr_e($v['uploaded_by_name']) ?><br><small class="hr-muted"><?= hr_datetime($v['created_at']) ?></small></td>
          <td data-label="Note"><?= hr_e($v['note'] ?? '—') ?></td>
          <td data-label=""><?= $v['file_path'] && $view['status'] !== 'Disposed' ? '<a class="ui-action ui-action-view" data-native-navigation target="_blank" rel="noopener" href="' . hr_e(hr_self(['download' => $v['version_id']])) . '">Open</a>' : '<span class="hr-muted">Deleted</span>' ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php if ($canManage && $view['status'] !== 'Disposed'): ?>
    <aside class="hr-card">
      <?php if ($view['status'] === 'Active'): ?>
        <div class="hr-card-title">Upload a new version</div>
        <form method="post" enctype="multipart/form-data" class="hr-form" data-native-navigation><?= hr_csrf_field() ?>
          <input type="hidden" name="action" value="version"><input type="hidden" name="document_id" value="<?= hr_e($view['document_id']) ?>">
          <label class="hr-field"><span>File</span><input type="file" name="file" required accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"><small class="hr-muted">PDF, Word or image, up to 10 MB.</small></label>
          <label class="hr-field"><span>What changed</span><input name="note" maxlength="500"></label>
          <button class="ui-button ui-button-primary" type="submit">Save version</button>
        </form>
      <?php endif; ?>
      <div class="hr-actions" style="margin-top:16px">
        <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="document_id" value="<?= hr_e($view['document_id']) ?>">
          <button class="ui-button ui-button-secondary" name="action" value="<?= $view['status'] === 'Active' ? 'archive' : 'restore' ?>"><?= $view['status'] === 'Active' ? 'Archive' : 'Restore' ?></button>
          <?php if ($view['dispose_after'] && $view['dispose_after'] <= date('Y-m-d')): ?>
            <button class="ui-button ui-button-danger" name="action" value="dispose" data-ui-confirm="Dispose of this document?" data-ui-confirm-message="All stored files are permanently deleted. The register keeps the record that it was disposed." data-ui-confirm-accept="Dispose">Dispose</button>
          <?php endif; ?>
        </form>
      </div>
    </aside>
    <?php endif; ?>
  </div>
<?php else: ?>
<div class="hr-split hr-split-form">
  <div>
    <?php if ($due): ?>
    <section class="hr-card">
      <div class="hr-card-title">Due for disposal <small>Retention period ended</small></div>
      <?php foreach ($due as $d): ?><a class="hr-tile" href="<?= hr_e(hr_self(['id' => $d['document_id']])) ?>"><strong><?= hr_e($d['title']) ?></strong><span>Dispose after <?= hr_date($d['dispose_after']) ?></span></a><?php endforeach; ?>
    </section>
    <?php endif; ?>
    <section class="hr-card">
      <div class="hr-card-title">Documents and records <small><?= count($list) ?> shown</small></div>
      <form method="get" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:14px">
        <input class="hr-input" style="flex:2 1 220px;width:auto" name="q" value="<?= hr_e($q) ?>" placeholder="Search title or description" aria-label="Search">
        <select class="hr-input" style="flex:1 1 160px;width:auto" name="category" aria-label="Category"><?= hr_options_map(['' => 'All categories'] + array_combine($recordCategories, $recordCategories), $category) ?></select>
        <select class="hr-input" style="flex:1 1 140px;width:auto" name="status" aria-label="Status"><?= hr_options_map(['Active' => 'Active', 'Archived' => 'Archived'] + ($canManage ? ['Disposed' => 'Disposed'] : []), $status) ?></select>
        <button class="ui-button ui-button-secondary" type="submit">Filter</button>
      </form>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Title</th><th>Category</th><th>Access</th><th>Updated</th><th></th></tr></thead><tbody>
      <?php foreach ($list as $d): ?>
        <tr><td data-label="Title"><strong><?= hr_e($d['title']) ?></strong><?= $d['description'] ? '<br><small class="hr-muted">' . hr_e(mb_strimwidth($d['description'], 0, 90, '…')) . '</small>' : '' ?></td>
          <td data-label="Category"><?= hr_e($d['category']) ?></td>
          <td data-label="Access"><?= hr_e($d['access']) ?><?= $d['department_name'] ? '<br><small class="hr-muted">' . hr_e($d['department_name']) . '</small>' : '' ?></td>
          <td data-label="Updated"><?= hr_date($d['updated_at']) ?> · v<?= (int) $d['current_version'] ?></td>
          <td data-label=""><a class="ui-action ui-action-view" href="<?= hr_e(hr_self(['id' => $d['document_id']])) ?>">Open</a></td></tr>
      <?php endforeach; ?>
      <?php if (!$list) {
          echo hr_empty(5, 'No documents found.');
      } ?>
      </tbody></table></div>
    </section>
  </div>
  <?php if ($canManage): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Add a document</div>
    <form method="post" enctype="multipart/form-data" class="hr-form" data-native-navigation><?= hr_csrf_field() ?><input type="hidden" name="action" value="upload">
      <label class="hr-field"><span>Title</span><input name="title" required maxlength="200" placeholder="For example: Business permit 2026"></label>
      <label class="hr-field"><span>Category<?php if (hr_scope('records.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=record_category')) ?>">Manage types</a><?php endif; ?></span><select name="category"><?= hr_options(hr_configurable_type_values('record_category'), 'Other') ?></select></label>
      <label class="hr-field"><span>Who can see it</span><select name="access"><?= hr_options_map(RECORD_ACCESS, 'Department') ?></select></label>
      <label class="hr-field"><span>Department</span><select name="department_id"><?= hr_options_map(['' => 'Company-wide'] + $departments, '') ?></select></label>
      <label class="hr-field"><span>Keep for (years)</span><input type="number" name="retention_years" min="1" max="100" placeholder="Empty = keep permanently"></label>
      <label class="hr-field"><span>Description</span><input name="description" maxlength="500"></label>
      <label class="hr-field"><span>File</span><input type="file" name="file" required accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"><small class="hr-muted">PDF, Word or image, up to 10 MB.</small></label>
      <button class="ui-button ui-button-primary" type="submit">Save to records</button>
    </form>
  </aside>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
