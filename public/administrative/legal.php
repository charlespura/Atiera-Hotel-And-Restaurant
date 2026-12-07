<?php
/**
 * ADM Legal management: supplier and lease contracts, permits and licenses (business permit,
 * sanitary permit, fire safety…) and cases (labor complaints, disputes).
 *   legal.view   department = items of their own department; all = everything.
 *   legal.manage add and edit items, add case notes, close and reopen.
 * End dates drive the warnings: "Expires in N days" (30 days ahead) and "Expired" for open items.
 * A contract or permit can be linked to a LOG1 supplier; it then shows on that supplier's page.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require_any('legal.view', 'legal.manage');

$me = hr_me();
$canManage = hr_can('legal.manage');

/** [SQL, params] for the legal items this person may see (alias m). */
function legal_where(): array
{
    if (hr_scope('legal.view') === 'all' || hr_scope('legal.manage') === 'all') {
        return ['1 = 1', []];
    }
    return hr_scope('legal.view') === 'department' ? ['m.department_id = ?', [(string) ($_SESSION['department_id'] ?? '')]] : ['1 = 0', []];
}

function legal_matter(string $id): ?array
{
    [$where, $params] = legal_where();
    return hr_one("SELECT m.*, d.name AS department_name, r.title AS document_title FROM legal_matters m
                     LEFT JOIN departments d ON d.department_id = m.department_id LEFT JOIN records_documents r ON r.document_id = m.document_id
                    WHERE m.matter_id = ? AND $where", [$id, ...$params]);
}

/** ['Expired', 'danger'] / ['Expires in 12 days', 'warning'] / ['Active', ''] for an open item. */
function legal_expiry(array $m): array
{
    $isCase = hr_configurable_type_behavior('legal_type', $m['type']) === 'case';
    if ($m['status'] === 'Closed') {
        return ['Closed', ''];
    }
    if (!$m['end_date']) {
        return [$isCase ? 'Open' : 'Active', ''];
    }
    $days = (int) floor((strtotime($m['end_date']) - strtotime(date('Y-m-d'))) / 86400);
    $word = $isCase ? 'Deadline' : 'Expires';
    if ($days < 0) {
        return [$isCase ? 'Deadline passed' : 'Expired', 'danger'];
    }
    if ($days <= 30) {
        return [$days === 0 ? "$word today" : "$word in $days day" . ($days > 1 ? 's' : ''), 'warning'];
    }
    return [$isCase ? 'Open' : 'Active', ''];
}

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('legal.manage');
    $action = hr_in('action');
    if ($action === 'save') {
        $id = hr_in('matter_id');
        $existing = $id !== '' ? legal_matter($id) : null;
        $type = hr_in('type');
        if (!hr_configurable_type_is_active('legal_type', $type) && (!$existing || $existing['type'] !== $type)) {
            hr_flash('danger', 'Choose an active legal item type.');
            hr_redirect(hr_self($id !== '' ? ['edit' => $id] : []));
        }
        $title = mb_substr(hr_in('title'), 0, 200);
        if ($title === '') {
            hr_flash('danger', 'Enter the title.');
            hr_redirect(hr_self($id !== '' ? ['edit' => $id] : []));
        }
        $isCase = hr_configurable_type_behavior('legal_type', $type) === 'case';
        $supplier = !$isCase && hr_in('supplier_id') !== '' ? hr_one('SELECT supplier_id, name FROM suppliers WHERE supplier_id = ?', [hr_in('supplier_id')]) : null;
        $values = [$type, $title, hr_in('counterparty') ?: ($supplier['name'] ?? null), hr_in('reference_no') ?: null, hr_in('department_id') ?: null,
            hr_date_in('start_date'), hr_date_in('end_date'), hr_in('amount') !== '' ? round((float) hr_in('amount'), 2) : null,
            mb_substr(hr_in('next_action'), 0, 255) ?: null, hr_date_in('next_action_date'), hr_in('document_id') ?: null, $supplier['supplier_id'] ?? null];
        if ($existing) {
            hr_exec('UPDATE legal_matters SET type = ?, title = ?, counterparty = ?, reference_no = ?, department_id = ?, start_date = ?, end_date = ?, amount = ?,
                            next_action = ?, next_action_date = ?, document_id = ?, supplier_id = ? WHERE matter_id = ?', [...$values, $id]);
            hr_audit('adm.legal.update', ['matter_id' => $id, 'title' => $title]);
            hr_flash('success', 'Saved.');
        } else {
            $id = hr_uuid();
            hr_exec('INSERT INTO legal_matters (type, title, counterparty, reference_no, department_id, start_date, end_date, amount, next_action, next_action_date, document_id,
                                               supplier_id, matter_id, owner_name, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $id, $me['name'], $me['user_id']]);
            if (trim((string) ($_POST['note'] ?? '')) !== '') {
                hr_exec('INSERT INTO legal_notes (note_id, matter_id, note, created_by_name) VALUES (?, ?, ?, ?)', [hr_uuid(), $id, mb_substr(trim($_POST['note']), 0, 5000), $me['name']]);
            }
            hr_audit('adm.legal.create', ['matter_id' => $id, 'type' => $type, 'title' => $title]);
            hr_flash('success', $isCase ? 'Case added.' : 'Added.');
        }
        hr_redirect(hr_self(['id' => $id]));
    }
    $matter = legal_matter(hr_in('matter_id'));
    if (!$matter) {
        hr_forbidden('Not found.');
    }
    if ($action === 'note' && trim((string) ($_POST['note'] ?? '')) !== '') {
        hr_exec('INSERT INTO legal_notes (note_id, matter_id, note, created_by_name) VALUES (?, ?, ?, ?)', [hr_uuid(), $matter['matter_id'], mb_substr(trim($_POST['note']), 0, 5000), $me['name']]);
        hr_flash('success', 'Note added.');
    }
    if (in_array($action, ['close', 'reopen'], true)) {
        hr_exec('UPDATE legal_matters SET status = ? WHERE matter_id = ?', [$action === 'close' ? 'Closed' : 'Open', $matter['matter_id']]);
        hr_exec(
            'INSERT INTO legal_notes (note_id, matter_id, note, created_by_name) VALUES (?, ?, ?, ?)',
            [hr_uuid(), $matter['matter_id'], $action === 'close' ? 'Closed.' : 'Reopened.', $me['name']]
        );
        hr_audit('adm.legal.' . $action, ['matter_id' => $matter['matter_id']]);
        hr_flash('info', $action === 'close' ? 'Closed.' : 'Reopened.');
    }
    hr_redirect(hr_self(['id' => $matter['matter_id']]));
}

[$where, $params] = legal_where();
$legalTypes = hr_configurable_type_values('legal_type', hr_get('type') ?: null);
$type = in_array(hr_get('type'), $legalTypes, true) ? hr_get('type') : '';
$showClosed = hr_get('closed') === '1';
$list = hr_all("SELECT m.*, d.name AS department_name FROM legal_matters m LEFT JOIN departments d ON d.department_id = m.department_id
                 WHERE $where" . ($type ? ' AND m.type = ?' : '') . ($showClosed ? '' : " AND m.status = 'Open'") . '
                 ORDER BY m.status, m.end_date IS NULL, m.end_date, m.title', array_merge($params, $type ? [$type] : []));
$attention = count(array_filter($list, static fn ($m) => legal_expiry($m)[1] !== ''));
$view = hr_get('id') !== '' ? legal_matter(hr_get('id')) : null;
if (hr_get('id') !== '' && !$view) {
    hr_forbidden('Not found or not in your department.');
}
$notes = $view ? hr_all('SELECT * FROM legal_notes WHERE matter_id = ? ORDER BY created_at DESC', [$view['matter_id']]) : [];
$editing = $canManage && hr_get('edit') !== '' ? legal_matter(hr_get('edit')) : null;
$departments = array_column(hr_all('SELECT department_id, name FROM departments ORDER BY name'), 'name', 'department_id');
$documents = $canManage ? array_column(hr_all("SELECT document_id, CONCAT(category, ': ', title) AS label FROM records_documents
                                                WHERE status = 'Active' AND category IN ('Contract', 'Permit', 'Other') ORDER BY title"), 'label', 'document_id') : [];
$pill = static fn (string $value, string $label) => '<a class="ui-action' . ($type === $value ? ' ui-action-edit' : '') . '" href="' . hr_e(hr_self(array_filter(['type' => $value, 'closed' => $showClosed ? '1' : '']))) . '">' . hr_e($label) . '</a>';
?>
<!DOCTYPE html>
<html lang="en">
<?php $legalHeading = 'Legal | ' . ($view ? $view['title'] : 'Legal items'); ?>
<head><?php hr_head($legalHeading); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open($legalHeading, 'adm_legal'); ?>

<?php if ($view): [$label, $tone] = legal_expiry($view); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← All legal items</a></p>
  <div class="hr-split">
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($view['title']) ?> <?= hr_badge($view['type']) ?></span><span class="hr-badge hr-badge-<?= $tone ?: 'neutral' ?>"><?= hr_e($label) ?></span></div>
      <dl class="hr-kv">
        <?php if ($view['counterparty']): ?><dt><?= $view['type'] === 'Case' ? 'Other party' : ($view['type'] === 'Permit' ? 'Issuing agency' : 'Supplier / party') ?></dt><dd><?= hr_e($view['counterparty']) ?></dd><?php endif; ?>
        <?php if ($view['reference_no']): ?><dt>Reference no.</dt><dd><?= hr_e($view['reference_no']) ?></dd><?php endif; ?>
        <dt>Department</dt><dd><?= hr_e($view['department_name'] ?? 'Company-wide') ?></dd>
        <dt><?= $view['type'] === 'Case' ? 'Filed' : 'Start' ?></dt><dd><?= hr_date($view['start_date']) ?: '—' ?></dd>
        <dt><?= $view['type'] === 'Case' ? 'Deadline' : 'End / expiry' ?></dt><dd><?= hr_date($view['end_date']) ?: '—' ?></dd>
        <?php if ($view['amount'] !== null): ?><dt>Value</dt><dd><?= hr_money($view['amount']) ?></dd><?php endif; ?>
        <?php if ($view['next_action']): ?><dt>Next action</dt><dd><?= hr_e($view['next_action']) ?><?= $view['next_action_date'] ? ' · ' . hr_date($view['next_action_date']) : '' ?></dd><?php endif; ?>
        <?php if ($view['document_title']): ?><dt>Document</dt><dd><a class="hr-link" href="<?= hr_e(app_url('/administrative/records.php?id=' . rawurlencode($view['document_id']))) ?>"><?= hr_e($view['document_title']) ?></a></dd><?php endif; ?>
        <dt>Owner</dt><dd><?= hr_e($view['owner_name']) ?></dd>
      </dl>
      <?php if ($canManage): ?>
        <form method="post" class="hr-actions" style="margin-top:14px"><?= hr_csrf_field() ?><input type="hidden" name="matter_id" value="<?= hr_e($view['matter_id']) ?>">
          <a class="ui-button ui-button-secondary" data-ui-action="edit" href="<?= hr_e(hr_self(['edit' => $view['matter_id']])) ?>">Edit</a>
          <button class="ui-button ui-button-secondary" name="action" value="<?= $view['status'] === 'Open' ? 'close' : 'reopen' ?>"><?= $view['status'] === 'Open' ? ($view['type'] === 'Case' ? 'Close case' : 'Mark closed') : 'Reopen' ?></button>
        </form>
      <?php endif; ?>
    </section>
    <aside class="hr-card">
      <div class="hr-card-title">Notes and updates</div>
      <?php if ($canManage): ?>
        <form method="post" class="hr-form" style="margin-bottom:14px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="note"><input type="hidden" name="matter_id" value="<?= hr_e($view['matter_id']) ?>">
          <label class="hr-field"><span>Add a note</span><textarea name="note" rows="2" required placeholder="For example: hearing moved to Dec 5; renewal filed"></textarea></label>
          <button class="ui-button ui-button-primary" type="submit">Add note</button></form>
      <?php endif; ?>
      <ol class="hr-timeline"><?php foreach ($notes as $n): ?><li><?= nl2br(hr_e($n['note'])) ?><time><?= hr_e($n['created_by_name']) ?> · <?= hr_datetime($n['created_at']) ?></time></li><?php endforeach; ?></ol>
      <?php if (!$notes): ?><p class="hr-muted">No notes yet.</p><?php endif; ?>
    </aside>
  </div>
<?php else: ?>
<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Legal <small><?= $attention ?> need attention (expired or within 30 days)</small></div>
    <div class="hr-actions" style="margin-bottom:14px"><?= $pill('', 'All') ?><?php foreach ($legalTypes as $value) {
        echo $pill($value, $value);
    } ?>
      <a class="ui-action" href="<?= hr_e(hr_self(array_filter(['type' => $type, 'closed' => $showClosed ? '' : '1']))) ?>"><?= $showClosed ? 'Hide closed' : 'Show closed' ?></a></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Title</th><th>Type</th><th>Party / agency</th><th>End / deadline</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($list as $m): [$label, $tone] = legal_expiry($m); ?>
      <tr><td data-label="Title"><strong><?= hr_e($m['title']) ?></strong><?= $m['reference_no'] ? '<br><small class="hr-muted">' . hr_e($m['reference_no']) . '</small>' : '' ?></td>
        <td data-label="Type"><?= hr_e($m['type']) ?><br><small class="hr-muted"><?= hr_e($m['department_name'] ?? 'Company-wide') ?></small></td>
        <td data-label="Party"><?= hr_e($m['counterparty'] ?? '—') ?></td>
        <td data-label="End"><?= $m['end_date'] ? hr_date($m['end_date']) : '—' ?><?= $m['next_action'] ? '<br><small class="hr-muted">Next: ' . hr_e($m['next_action']) . ($m['next_action_date'] ? ' · ' . hr_date($m['next_action_date']) : '') . '</small>' : '' ?></td>
        <td data-label="Status"><span class="hr-badge hr-badge-<?= $tone ?: 'neutral' ?>"><?= hr_e($label) ?></span></td>
        <td data-label=""><a class="ui-action ui-action-view" href="<?= hr_e(hr_self(['id' => $m['matter_id']])) ?>">Open</a></td></tr>
    <?php endforeach; ?>
    <?php if (!$list) {
        echo hr_empty(6, 'Nothing here yet.');
    } ?>
    </tbody></table></div>
  </section>
  <?php if ($canManage): $m = $editing ?? []; ?>
  <aside class="hr-card">
    <div class="hr-card-title"><?= $editing ? 'Edit' : 'Add a contract, permit or case' ?></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="matter_id" value="<?= hr_e($m['matter_id'] ?? '') ?>">
      <label class="hr-field"><span>Type<?php if (hr_scope('legal.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=legal_type')) ?>">Manage types</a><?php endif; ?></span><select name="type"><?= hr_options($legalTypes, $m['type'] ?? 'Contract') ?></select></label>
      <label class="hr-field"><span>Title</span><input name="title" required maxlength="200" value="<?= hr_e($m['title'] ?? '') ?>" placeholder="For example: Sanitary permit 2026"></label>
      <label class="hr-field"><span>LOG1 supplier (contracts)</span><select name="supplier_id"><?= hr_options_map(['' => 'Not a supplier'] + array_column(hr_all("SELECT supplier_id, name FROM suppliers WHERE status <> 'Blacklisted' ORDER BY name"), 'name', 'supplier_id'), $m['supplier_id'] ?? '') ?></select><small class="hr-muted">Shows the contract on the supplier's page in Logistics.</small></label>
      <label class="hr-field"><span>Party / agency</span><input name="counterparty" maxlength="200" value="<?= hr_e($m['counterparty'] ?? '') ?>" placeholder="Supplier, city hall office, complainant…"></label>
      <label class="hr-field"><span>Reference no.</span><input name="reference_no" maxlength="100" value="<?= hr_e($m['reference_no'] ?? '') ?>"></label>
      <label class="hr-field"><span>Department</span><select name="department_id"><?= hr_options_map(['' => 'Company-wide'] + $departments, $m['department_id'] ?? '') ?></select></label>
      <label class="hr-field"><span>Start / filed</span><input type="date" name="start_date" value="<?= hr_e($m['start_date'] ?? '') ?>"></label>
      <label class="hr-field"><span>End / expiry / deadline</span><input type="date" name="end_date" value="<?= hr_e($m['end_date'] ?? '') ?>"></label>
      <label class="hr-field"><span>Contract value (optional)</span><input type="number" step="0.01" min="0" name="amount" value="<?= hr_e($m['amount'] ?? '') ?>"></label>
      <label class="hr-field"><span>Next action</span><input name="next_action" maxlength="255" value="<?= hr_e($m['next_action'] ?? '') ?>" placeholder="For example: file renewal, hearing"></label>
      <label class="hr-field"><span>Next action date</span><input type="date" name="next_action_date" value="<?= hr_e($m['next_action_date'] ?? '') ?>"></label>
      <label class="hr-field"><span>Linked document</span><select name="document_id"><?= hr_options_map(['' => 'None'] + $documents, $m['document_id'] ?? '') ?></select><small class="hr-muted">Upload the file in Documents and records first.</small></label>
      <?php if (!$editing): ?><label class="hr-field"><span>First note (optional)</span><textarea name="note" rows="2"></textarea></label><?php endif; ?>
      <button class="ui-button ui-button-primary" type="submit">Save</button>
      <?php if ($editing): ?><a class="hr-link" href="<?= hr_e(hr_self(['id' => $editing['matter_id']])) ?>">Cancel</a><?php endif; ?>
    </form>
  </aside>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
