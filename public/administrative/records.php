<?php
/**
 * ADM Documents and records (archiving).
 *   Access level per document:  All staff · Department (its department) · Restricted (records staff only).
 *   records.view  own = "All staff" documents; department = also its department's; all = everything.
 *   records.manage: upload, new versions, archive/restore, and dispose after the retention period
 *   (disposal deletes the stored files; the register entry stays as proof of disposal).
 * Files live in private storage; every download is checked and written to the audit log.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require_any('records.view', 'records.manage');

const RECORD_ACCESS = ['All staff' => 'All staff', 'Department' => 'Department only', 'Restricted' => 'Restricted (records staff only)'];
const RECORD_FILE_TYPES = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
$me = hr_me();
$canManage = hr_can('records.manage');

/** [SQL, params] for the documents this person may see (alias d). */
function records_where(): array
{
    if (hr_scope('records.manage') === 'all' || hr_scope('records.view') === 'all') {
        return ['1 = 1', []];
    }
    $notDisposed = "d.status <> 'Disposed'";
    if (hr_scope('records.view') === 'department') {
        return ["$notDisposed AND (d.access = 'All staff' OR (d.access = 'Department' AND d.department_id = ?))", [(string) ($_SESSION['department_id'] ?? '')]];
    }
    return hr_scope('records.view') ? ["$notDisposed AND d.access = 'All staff'", []] : ['1 = 0', []];
}

function records_document(string $id): ?array
{
    [$where, $params] = records_where();
    return hr_one("SELECT d.*, dp.name AS department_name FROM records_documents d LEFT JOIN departments dp ON dp.department_id = d.department_id
                    WHERE d.document_id = ? AND $where", [$id, ...$params]);
}

function records_store(string $field): array
{
    $file = $_FILES[$field] ?? null;
    $path = hr_store_upload($file, 'records', RECORD_FILE_TYPES, 10485760);
    return [$path, mb_substr(basename((string) ($file['name'] ?? 'document')), 0, 255), (int) ($file['size'] ?? 0)];
}

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('records.manage');
    $action = hr_in('action');
    try {
        if ($action === 'upload') {
            $title = mb_substr(hr_in('title'), 0, 200);
            $category = hr_in('category');
            if (!hr_configurable_type_is_active('record_category', $category)) {
                throw new RuntimeException('Choose an active records category.');
            }
            $access = isset(RECORD_ACCESS[hr_in('access')]) ? hr_in('access') : 'Department';
            $department = hr_in('department_id') ?: null;
            $years = hr_in('retention_years') !== '' ? max(1, min(100, (int) hr_in('retention_years'))) : null;
            if ($title === '') {
                throw new RuntimeException('Enter the document title.');
            }
            if ($access === 'Department' && !$department) {
                throw new RuntimeException('Choose the department for a "Department only" document.');
            }
            [$path, $name, $size] = records_store('file');
            $id = hr_uuid();
            hr_tx(function () use ($id, $title, $category, $access, $department, $years, $path, $name, $size, $me) {
                hr_exec(
                    'INSERT INTO records_documents (document_id, title, category, description, department_id, access, retention_years, dispose_after, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, $title, $category, mb_substr(hr_in('description'), 0, 500) ?: null, $department, $access, $years,
                     $years ? date('Y-m-d', strtotime("+$years years")) : null, $me['user_id']]
                );
                hr_exec('INSERT INTO records_versions (version_id, document_id, version_no, file_path, original_name, file_size, note, uploaded_by, uploaded_by_name)
                         VALUES (?, ?, 1, ?, ?, ?, ?, ?, ?)', [hr_uuid(), $id, $path, $name, $size, 'First version', $me['user_id'], $me['name']]);
            });
            hr_audit('adm.records.upload', ['document_id' => $id, 'title' => $title]);
            hr_flash('success', 'Document saved to the records.');
            hr_redirect(hr_self(['id' => $id]));
        }

        $doc = records_document(hr_in('document_id'));
        if (!$doc) {
            throw new RuntimeException('Document not found.');
        }
        if ($action === 'version') {
            if ($doc['status'] !== 'Active') {
                throw new RuntimeException('Restore the document before adding a version.');
            }
            [$path, $name, $size] = records_store('file');
            $next = (int) $doc['current_version'] + 1;
            hr_tx(function () use ($doc, $next, $path, $name, $size, $me) {
                hr_exec(
                    'INSERT INTO records_versions (version_id, document_id, version_no, file_path, original_name, file_size, note, uploaded_by, uploaded_by_name)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [hr_uuid(), $doc['document_id'], $next, $path, $name, $size, mb_substr(hr_in('note'), 0, 500) ?: null, $me['user_id'], $me['name']]
                );
                hr_exec('UPDATE records_documents SET current_version = ? WHERE document_id = ?', [$next, $doc['document_id']]);
            });
            hr_audit('adm.records.version', ['document_id' => $doc['document_id'], 'version' => $next]);
            hr_flash('success', "Version $next saved.");
        }
        if (in_array($action, ['archive', 'restore'], true)) {
            hr_exec('UPDATE records_documents SET status = ? WHERE document_id = ? AND status <> \'Disposed\'', [$action === 'archive' ? 'Archived' : 'Active', $doc['document_id']]);
            hr_flash('info', $action === 'archive' ? 'Archived. It stays in the records but is marked inactive.' : 'Restored.');
        }
        if ($action === 'dispose') {
            if (!$doc['dispose_after'] || $doc['dispose_after'] > date('Y-m-d') || $doc['status'] === 'Disposed') {
                throw new RuntimeException('This document is not due for disposal yet.');
            }
            foreach (hr_all('SELECT file_path FROM records_versions WHERE document_id = ? AND file_path IS NOT NULL', [$doc['document_id']]) as $v) {
                $file = hr_private_path($v['file_path']);
                if (is_file($file)) {
                    unlink($file);
                }
            }
            hr_exec('UPDATE records_versions SET file_path = NULL WHERE document_id = ?', [$doc['document_id']]);
            hr_exec("UPDATE records_documents SET status = 'Disposed' WHERE document_id = ?", [$doc['document_id']]);
            hr_audit('adm.records.dispose', ['document_id' => $doc['document_id'], 'title' => $doc['title']]);
            hr_flash('success', 'Disposed. The files were deleted; the register keeps the record of disposal.');
        }
        hr_redirect(hr_self(['id' => $doc['document_id']]));
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        hr_redirect(hr_self(hr_in('document_id') !== '' ? ['id' => hr_in('document_id')] : []));
    }
}

// Download one version (access checked, logged).
if (hr_get('download') !== '') {
    $version = hr_one('SELECT * FROM records_versions WHERE version_id = ?', [hr_get('download')]);
    $doc = $version ? records_document($version['document_id']) : null;
    if (!$doc || !$version['file_path'] || $doc['status'] === 'Disposed') {
        hr_forbidden('Document not available.');
    }
    hr_audit('adm.records.download', ['document_id' => $doc['document_id'], 'version' => (int) $version['version_no']]);
    hr_send_private_file($version['file_path'], preg_replace('/\s+/', '-', $doc['title']) . '-v' . (int) $version['version_no']);
}

$view = hr_get('id') !== '' ? records_document(hr_get('id')) : null;
if (hr_get('id') !== '' && !$view) {
    hr_forbidden('Document not found or not shared with you.');
}
[$where, $params] = records_where();
$q = hr_get('q');
$recordCategories = hr_configurable_type_values('record_category', hr_get('category') ?: null);
$category = in_array(hr_get('category'), $recordCategories, true) ? hr_get('category') : '';
$status = in_array(hr_get('status'), ['Active', 'Archived', 'Disposed'], true) ? hr_get('status') : 'Active';
$list = hr_all(
    "SELECT d.*, dp.name AS department_name FROM records_documents d LEFT JOIN departments dp ON dp.department_id = d.department_id
                 WHERE $where AND d.status = ?" . ($category ? ' AND d.category = ?' : '') . ($q !== '' ? ' AND (d.title LIKE ? OR d.description LIKE ?)' : '') . '
                 ORDER BY d.updated_at DESC',
    array_merge($params, [$status], $category ? [$category] : [], $q !== '' ? ["%$q%", "%$q%"] : [])
);
$due = $canManage ? hr_all("SELECT d.document_id, d.title, d.dispose_after FROM records_documents d WHERE d.status <> 'Disposed' AND d.dispose_after <= CURDATE() ORDER BY d.dispose_after") : [];
$versions = $view ? hr_all('SELECT * FROM records_versions WHERE document_id = ? ORDER BY version_no DESC', [$view['document_id']]) : [];
$linked = $view ? hr_all("SELECT matter_id, type, title, status FROM legal_matters WHERE document_id = ?", [$view['document_id']]) : [];
$departments = array_column(hr_all('SELECT department_id, name FROM departments ORDER BY name'), 'name', 'department_id');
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
        <?php if ($linked): ?><dt>Legal</dt><dd><?php foreach ($linked as $m): ?><a class="hr-link" href="<?= hr_e(app_url('/administrative/legal.php?id=' . rawurlencode($m['matter_id']))) ?>"><?= hr_e($m['type'] . ': ' . $m['title']) ?></a><br><?php endforeach; ?></dd><?php endif; ?>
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
      <label class="hr-field"><span>Category<?php if (hr_scope('records.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=record_category')) ?>">Manage types</a><?php endif; ?></span><select name="category"><?= hr_options(hr_configurable_type_values('record_category'), 'Other') ?></select></label>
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
