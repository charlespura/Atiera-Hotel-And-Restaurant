<?php
/**
 * LOG1 Logistics documents: one register of every logistics document with its status, the whole chain
 * from purchase request to payment (PR → PO → receiving report → supplier bill → payment voucher), and
 * file attachments (quotation, delivery receipt, invoice scan). An attachment can also be filed in
 * ADM Documents and records, where retention and access levels apply.
 *   logistics.documents.view: department scope sees its department's documents; all scope sees everything.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/log1.php';
hr_require('logistics.documents.view');

const LOG_DOC_TYPES = [
    'purchase_requests' => 'Purchase request', 'purchase_orders' => 'Purchase order', 'receiving_reports' => 'Receiving report',
    'fin_bills' => 'Supplier bill', 'stock_requests' => 'Issue slip', 'maintenance_orders' => 'Work order',
];
$me = hr_me();

/** All logistics documents as one list (type, id, number, date, department, party/description, amount, status). */
function log_doc_union(): string
{
    return "SELECT 'purchase_requests' AS doc_type, pr.pr_id AS doc_id, pr.pr_no AS doc_no, pr.created_at AS doc_date, pr.department_id, pr.purpose AS about, pr.estimated_total AS amount, pr.status
              FROM purchase_requests pr
            UNION ALL SELECT 'purchase_orders', po.po_id, po.po_no, po.created_at, po.department_id, s.name, po.total, po.status
              FROM purchase_orders po JOIN suppliers s ON s.supplier_id = po.supplier_id
            UNION ALL SELECT 'receiving_reports', rr.rr_id, rr.rr_no, rr.created_at, po.department_id, CONCAT(s.name, ' · ', po.po_no), rr.total_value, IF(rr.bill_id IS NULL, 'Not invoiced', 'Invoiced')
              FROM receiving_reports rr JOIN purchase_orders po ON po.po_id = rr.po_id JOIN suppliers s ON s.supplier_id = po.supplier_id
            UNION ALL SELECT 'fin_bills', b.bill_id, b.bill_no, b.created_at, b.department_id, CONCAT(s.name, ' · invoice ', b.supplier_invoice_no), b.gross_amount, IF(b.status = 'Open', 'Unpaid', b.status)
              FROM fin_bills b JOIN suppliers s ON s.supplier_id = b.supplier_id
            UNION ALL SELECT 'stock_requests', r.request_id, r.request_no, r.created_at, r.department_id, r.purpose, NULL, r.status FROM stock_requests r
            UNION ALL SELECT 'maintenance_orders', w.wo_id, w.wo_no, w.created_at, w.department_id, w.issue, w.parts_cost, w.status FROM maintenance_orders w";
}

/** One document, if the user's scope allows it. */
function log_doc_find(string $type, string $id): ?array
{
    if (!isset(LOG_DOC_TYPES[$type])) {
        return null;
    }
    [$where, $params] = log_doc_scope();
    return hr_one('SELECT * FROM (' . log_doc_union() . ") d WHERE d.doc_type = ? AND d.doc_id = ? AND $where", [$type, $id, ...$params]);
}

function log_doc_scope(): array
{
    return hr_scope('logistics.documents.view') === 'all' ? ['1 = 1', []] : ['d.department_id = ?', [$_SESSION['department_id'] ?? '']];
}

/** The purchasing chain around a document: PR, PO(s), receiving reports, bills, vouchers. */
function log_doc_chain(array $doc): array
{
    $poIds = [];
    $prId = null;
    switch ($doc['doc_type']) {
        case 'purchase_requests':
            $prId = $doc['doc_id'];
            $poIds = array_column(hr_all('SELECT po_id FROM purchase_orders WHERE pr_id = ?', [$prId]), 'po_id');
            break;
        case 'purchase_orders':
            $poIds = [$doc['doc_id']];
            break;
        case 'receiving_reports':
            $poIds = [hr_val('SELECT po_id FROM receiving_reports WHERE rr_id = ?', [$doc['doc_id']])];
            break;
        case 'fin_bills':
            $po = hr_val('SELECT po_id FROM fin_bills WHERE bill_id = ?', [$doc['doc_id']]);
            $poIds = $po ? [$po] : [];
            break;
        default:
            return [];
    }
    $poIds = array_values(array_filter($poIds));
    if (!$prId && $poIds) {
        $prId = hr_val('SELECT pr_id FROM purchase_orders WHERE po_id = ?', [$poIds[0]]);
    }
    $chain = [];
    if ($prId) {
        $chain = array_merge($chain, hr_all("SELECT 'purchase_requests' t, pr_id id, pr_no no, created_at at, status, estimated_total amount FROM purchase_requests WHERE pr_id = ?", [$prId]));
    }
    if ($poIds) {
        $in = implode(', ', array_fill(0, count($poIds), '?'));
        $chain = array_merge(
            $chain,
            hr_all("SELECT 'purchase_orders' t, po_id id, po_no no, created_at at, status, total amount FROM purchase_orders WHERE po_id IN ($in)", $poIds),
            hr_all("SELECT 'receiving_reports' t, rr_id id, rr_no no, created_at at, IF(bill_id IS NULL, 'Not invoiced', 'Invoiced') status, total_value amount FROM receiving_reports WHERE po_id IN ($in)", $poIds),
            hr_all("SELECT 'fin_bills' t, bill_id id, bill_no no, created_at at, IF(status = 'Open', 'Unpaid', status) status, gross_amount amount FROM fin_bills WHERE po_id IN ($in)", $poIds),
            hr_all("SELECT 'fin_vouchers' t, v.voucher_id id, v.voucher_no no, v.created_at at, v.status, v.net_amount amount FROM fin_vouchers v JOIN fin_bills b ON b.bill_id = v.source_id
                     WHERE v.source_type = 'fin_bills' AND b.po_id IN ($in)", $poIds)
        );
    } elseif ($doc['doc_type'] === 'fin_bills') {
        $chain = array_merge(
            [['t' => 'fin_bills', 'id' => $doc['doc_id'], 'no' => $doc['doc_no'], 'at' => $doc['doc_date'], 'status' => $doc['status'], 'amount' => $doc['amount']]],
            hr_all("SELECT 'fin_vouchers' t, voucher_id id, voucher_no no, created_at at, status, net_amount amount FROM fin_vouchers WHERE source_type = 'fin_bills' AND source_id = ?", [$doc['doc_id']])
        );
    }
    usort($chain, static fn ($a, $b) => strcmp($a['at'], $b['at']));
    return $chain;
}

if (hr_get('download') !== '') {
    $file = hr_one('SELECT * FROM log_attachments WHERE attachment_id = ?', [hr_get('download')]);
    if (!$file || !log_doc_find($file['ref_type'], $file['ref_id'])) {
        hr_forbidden('You cannot open this file.');
    }
    hr_audit('log1.document.download', ['attachment_id' => $file['attachment_id'], 'title' => $file['title']]);
    hr_send_private_file($file['file_path'], preg_replace('/\s+/', '-', $file['title']));
}

if (hr_is_post()) {
    hr_csrf_check();
    $doc = log_doc_find(hr_in('doc_type'), hr_in('doc_id'));
    try {
        if (!$doc) {
            throw new RuntimeException('Document not found.');
        }
        if (hr_in('action') === 'attach') {
            $title = mb_substr(hr_in('title'), 0, 200) ?: LOG_DOC_TYPES[$doc['doc_type']] . ' ' . $doc['doc_no'];
            $path = hr_store_upload($_FILES['file'] ?? null, 'logistics', ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'], 10485760);
            $original = mb_substr((string) ($_FILES['file']['name'] ?? 'file'), 0, 255);
            $size = (int) ($_FILES['file']['size'] ?? 0);
            $recordId = null;
            if (!empty($_POST['file_in_records'])) {
                $recordId = hr_uuid();
                hr_exec(
                    "INSERT INTO records_documents (document_id, title, category, description, department_id, access, retention_years, created_by)
                         VALUES (?, ?, 'Form', ?, ?, 'Department', 10, ?)",
                    [$recordId, mb_substr($doc['doc_no'] . ' · ' . $title, 0, 200), 'Filed from LOG1 ' . LOG_DOC_TYPES[$doc['doc_type']], $doc['department_id'], $me['user_id']]
                );
                hr_exec(
                    'INSERT INTO records_versions (version_id, document_id, version_no, file_path, original_name, file_size, note, uploaded_by, uploaded_by_name) VALUES (?, ?, 1, ?, ?, ?, ?, ?, ?)',
                    [hr_uuid(), $recordId, $path, $original, $size, 'From Logistics documents', $me['user_id'], $me['name']]
                );
            }
            hr_exec(
                'INSERT INTO log_attachments (attachment_id, ref_type, ref_id, title, file_path, original_name, file_size, record_document_id, uploaded_by, uploaded_by_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [hr_uuid(), $doc['doc_type'], $doc['doc_id'], $title, $path, $original, $size, $recordId, $me['user_id'], $me['name']]
            );
            hr_audit('log1.document.attach', ['doc_no' => $doc['doc_no'], 'title' => $title, 'filed_in_records' => (bool) $recordId]);
            hr_flash('success', 'File attached to ' . $doc['doc_no'] . ($recordId ? ' and filed in ADM Documents and records (kept 10 years).' : '.'));
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($doc ? ['type' => $doc['doc_type'], 'id' => $doc['doc_id']] : []));
}

$type = isset(LOG_DOC_TYPES[hr_get('type')]) ? hr_get('type') : '';
$q = mb_substr(hr_get('q'), 0, 80);
[$where, $params] = log_doc_scope();
$view = $type !== '' && hr_get('id') !== '' ? log_doc_find($type, hr_get('id')) : null;
if (!$view && $q !== '') {
    // An exact document number opens it straight away (links from PR and PO pages).
    $exact = hr_one('SELECT * FROM (' . log_doc_union() . ") d WHERE d.doc_no = ? AND $where", [$q, ...$params]);
    $view = $exact ?: null;
}
$filters = [$where];
$filterParams = $params;
if ($type !== '') {
    $filters[] = 'd.doc_type = ?';
    $filterParams[] = $type;
}
if ($q !== '') {
    $filters[] = '(d.doc_no LIKE ? OR d.about LIKE ?)';
    array_push($filterParams, "%$q%", "%$q%");
}
$docs = $view ? [] : hr_all('SELECT d.*, dep.name AS department_name, (SELECT COUNT(*) FROM log_attachments a WHERE a.ref_type = d.doc_type AND a.ref_id = d.doc_id) AS files
                               FROM (' . log_doc_union() . ') d LEFT JOIN departments dep ON dep.department_id = d.department_id
                              WHERE ' . implode(' AND ', $filters) . ' ORDER BY d.doc_date DESC', $filterParams);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($view ? $view['doc_no'] : 'Logistics documents'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Logistics Documents'); ?>

<?php if ($view): $chain = log_doc_chain($view);
    $files = log_attachments($view['doc_type'], $view['doc_id']); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← All documents</a></p>
  <div class="hr-split hr-split-form">
    <div>
      <section class="hr-card">
        <div class="hr-card-title"><span><?= hr_e(LOG_DOC_TYPES[$view['doc_type']]) ?> <?= hr_e($view['doc_no']) ?> <?= hr_badge($view['status']) ?></span>
          <small><a class="hr-link" href="<?= hr_e(erp_doc_url($view['doc_type'], $view['doc_id'])) ?>">Open the document</a></small></div>
        <p style="margin-top:0"><?= hr_e($view['about']) ?><?= $view['amount'] !== null ? ' · ' . hr_money($view['amount']) : '' ?> · <?= hr_datetime($view['doc_date']) ?></p>
        <?php if ($chain): ?>
          <div class="hr-section-title">From request to payment</div>
          <ol class="hr-timeline">
          <?php foreach ($chain as $c): $label = $c['t'] === 'fin_vouchers' ? 'Payment voucher' : LOG_DOC_TYPES[$c['t']];
              $mine = $c['id'] === $view['doc_id']; ?>
            <li><?= $mine ? '<strong>' : '' ?><?= hr_e($label) ?> <a class="hr-link" href="<?= hr_e($c['t'] === 'fin_vouchers' ? erp_doc_url('fin_vouchers', $c['id']) : hr_self(['type' => $c['t'], 'id' => $c['id']])) ?>"><?= hr_e($c['no']) ?></a><?= $mine ? '</strong>' : '' ?>
              <?= hr_badge($c['status']) ?> <?= $c['amount'] !== null ? hr_money($c['amount']) : '' ?><time><?= hr_datetime($c['at']) ?></time></li>
          <?php endforeach; ?>
          </ol>
        <?php endif; ?>
      </section>
      <section class="hr-card">
        <div class="hr-card-title">Attachments</div>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>File</th><th>Uploaded</th><th>ADM records</th></tr></thead><tbody>
        <?php foreach ($files as $f): ?>
          <tr><td data-label="File"><a class="hr-link" href="<?= hr_e(hr_self(['download' => $f['attachment_id']])) ?>"><?= hr_e($f['title']) ?></a><br><small class="hr-muted"><?= hr_e($f['original_name']) ?> · <?= round($f['file_size'] / 1024) ?> KB</small></td>
            <td data-label="Uploaded"><?= hr_e($f['uploaded_by_name']) ?><br><small class="hr-muted"><?= hr_datetime($f['created_at']) ?></small></td>
            <td data-label="ADM records"><?= $f['record_document_id'] ? (hr_can('records.view') ? '<a class="hr-link" href="' . hr_e(app_url('/administrative/records.php?id=' . rawurlencode($f['record_document_id']))) . '">Filed</a>' : 'Filed') : '—' ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$files) {
            echo hr_empty(3, 'No files attached.');
        } ?>
        </tbody></table></div>
      </section>
    </div>
    <aside class="hr-card">
      <div class="hr-card-title">Attach a file</div>
      <form method="post" enctype="multipart/form-data" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="attach">
        <input type="hidden" name="doc_type" value="<?= hr_e($view['doc_type']) ?>"><input type="hidden" name="doc_id" value="<?= hr_e($view['doc_id']) ?>">
        <label class="hr-field"><span>Title</span><input name="title" maxlength="200" placeholder="Supplier quotation, delivery receipt, signed PO…"></label>
        <label class="hr-field"><span>File (PDF, image or Word, up to 10 MB)</span><input type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"></label>
        <label class="hr-check"><input type="checkbox" name="file_in_records" value="1"> Also file a copy in ADM Documents and records</label>
        <button class="ui-button ui-button-primary" type="submit">Attach</button>
      </form>
    </aside>
  </div>

<?php else: ?>
  <section class="hr-card">
    <div class="hr-card-title">Logistics documents <small><?= hr_scope('logistics.documents.view') === 'all' ? 'All departments' : 'Your department' ?></small></div>
    <form method="get" class="hr-filters" style="margin-bottom:12px">
      <select class="hr-input" name="type" onchange="this.form.submit()" aria-label="Document type"><?= hr_options_map(LOG_DOC_TYPES, $type, true, 'All documents') ?></select>
      <input class="hr-input" type="search" name="q" value="<?= hr_e($q) ?>" placeholder="Document number or description" aria-label="Search documents">
    </form>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Document</th><th>Department</th><th>About</th><th class="hr-num">Amount</th><th>Status</th><th class="hr-num">Files</th></tr></thead><tbody>
    <?php foreach ($docs as $d): ?>
      <tr><td data-label="Document"><a class="hr-link" href="<?= hr_e(hr_self(['type' => $d['doc_type'], 'id' => $d['doc_id']])) ?>"><strong><?= hr_e($d['doc_no']) ?></strong></a><br><small class="hr-muted"><?= hr_e(LOG_DOC_TYPES[$d['doc_type']]) ?> · <?= hr_date($d['doc_date']) ?></small></td>
        <td data-label="Department"><?= hr_e($d['department_name'] ?? '—') ?></td><td data-label="About"><?= hr_e($d['about']) ?></td>
        <td data-label="Amount" class="hr-num"><?= $d['amount'] !== null ? hr_money($d['amount']) : '—' ?></td><td data-label="Status"><?= hr_badge($d['status']) ?></td>
        <td data-label="Files" class="hr-num"><?= (int) $d['files'] ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$docs) {
        echo hr_empty(6, 'No documents match.');
    } ?>
    </tbody></table></div>
  </section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
