<?php
/**
 * log1/logistics/documents.php, drawn by app/Http/Controllers/Log1/Logistics/DocumentsController.php.
 *
 * Values from the controller: $docs, $q, $type, $view.
 */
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
            <td data-label="ADM records"><?= $f['record_document_id'] ? (hr_can('records.view') ? '<a class="hr-link" href="' . hr_e(app_url('/adm/administrative/records.php?id=' . rawurlencode($f['record_document_id']))) . '">Filed</a>' : 'Filed') : '—' ?></td></tr>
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
