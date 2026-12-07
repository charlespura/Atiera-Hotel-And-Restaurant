<?php

/**
 * LOG1 Logistics documents: one register of every logistics document with its status, the whole chain
 * from purchase request to payment (PR → PO → receiving report → supplier bill → payment voucher), and
 * file attachments (quotation, delivery receipt, invoice scan). An attachment can also be filed in
 * ADM Documents and records, where retention and access levels apply.
 *   logistics.documents.view: department scope sees its department's documents; all scope sees everything.
 * (/log1/logistics/documents.php through public/router.php, which signs the user in first.)
 * The rules are in app/Log1/Logistics/DocumentService.php; the page is resources/views/log1/logistics/documents.php.
 */

use Atiera\Log1\Logistics\DocumentService;

require_once APP_ROOT . '/app/Support/log1/log1.php';
hr_require('logistics.documents.view');

const LOG_DOC_TYPES = DocumentService::TYPES;
$me = hr_me();
$documents = new DocumentService(hr_scope('logistics.documents.view') === 'all' ? null : ($_SESSION['department_id'] ?? ''));

/** The purchasing chain around a document (used by the view). */
function log_doc_chain(array $doc): array
{
    return (new DocumentService(null))->chain($doc);
}

if (hr_get('download') !== '') {
    $file = $documents->download(hr_get('download'));
    if (!$file) {
        hr_forbidden('You cannot open this file.');
    }
    hr_send_private_file($file['file_path'], preg_replace('/\s+/', '-', $file['title']));
}

if (hr_is_post()) {
    hr_csrf_check();
    $doc = $documents->find(hr_in('doc_type'), hr_in('doc_id'));
    try {
        if (!$doc) {
            throw new RuntimeException('Document not found.');
        }
        if (hr_in('action') === 'attach') {
            $filed = $documents->attach($doc, hr_in('title'), $_FILES['file'] ?? null, !empty($_POST['file_in_records']), $me);
            hr_flash('success', 'File attached to ' . $doc['doc_no'] . ($filed ? ' and filed in ADM Documents and records (kept 10 years).' : '.'));
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($doc ? ['type' => $doc['doc_type'], 'id' => $doc['doc_id']] : []));
}

$type = isset(LOG_DOC_TYPES[hr_get('type')]) ? hr_get('type') : '';
$q = mb_substr(hr_get('q'), 0, 80);
$view = $type !== '' && hr_get('id') !== '' ? $documents->find($type, hr_get('id')) : null;
if (!$view && $q !== '') {
    // An exact document number opens it straight away (links from PR and PO pages).
    $view = $documents->findByNo($q);
}
$docs = $view ? [] : $documents->list($type, $q);

require APP_ROOT . '/resources/views/log1/logistics/documents.php';
