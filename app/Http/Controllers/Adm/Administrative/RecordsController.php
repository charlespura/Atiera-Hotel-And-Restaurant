<?php

/**
 * ADM Documents and records (archiving).
 *   Access level per document:  All staff · Department (its department) · Restricted (records staff only).
 *   records.view  own = "All staff" documents; department = also its department's; all = everything.
 *   records.manage: upload, new versions, archive/restore, and dispose after the retention period
 *   (disposal deletes the stored files; the register entry stays as proof of disposal).
 * Files live in private storage; every download is checked and written to the audit log.
 * (/adm/administrative/records.php through public/router.php, which signs the user in first.)
 * The rules are in app/Adm/Administrative/RecordService.php; the page is resources/views/adm/administrative/records.php.
 */

use Atiera\Adm\Administrative\RecordService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require_any('records.view', 'records.manage');

const RECORD_ACCESS = RecordService::ACCESS;
$me = hr_me();
$canManage = hr_can('records.manage');

$records = new RecordService();

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('records.manage');
    $action = hr_in('action');
    try {
        if ($action === 'upload') {
            $id = $records->upload(['title' => hr_in('title'), 'category' => hr_in('category'), 'access' => hr_in('access'), 'department_id' => hr_in('department_id'),
                'retention_years' => hr_in('retention_years'), 'description' => hr_in('description')], $me);
            hr_flash('success', 'Document saved to the records.');
            hr_redirect(hr_self(['id' => $id]));
        }

        $doc = $records->find(hr_in('document_id'));
        if (!$doc) {
            throw new RuntimeException('Document not found.');
        }
        if ($action === 'version') {
            $next = $records->addVersion($doc, hr_in('note'), $me);
            hr_flash('success', "Version $next saved.");
        }
        if (in_array($action, ['archive', 'restore'], true)) {
            $records->setArchived($doc['document_id'], $action === 'archive');
            hr_flash('info', $action === 'archive' ? 'Archived. It stays in the records but is marked inactive.' : 'Restored.');
        }
        if ($action === 'dispose') {
            $records->dispose($doc);
            hr_flash('success', 'Disposed. The files were deleted; the register keeps the record of disposal.');
        }
        hr_redirect(hr_self(['id' => $doc['document_id']]));
    } catch (RuntimeException $error) {
        // The service's refusals, and upload problems reported by hr_store_upload.
        hr_flash('danger', $error->getMessage());
        hr_redirect(hr_self(hr_in('document_id') !== '' ? ['id' => hr_in('document_id')] : []));
    }
}

// Download one version (access checked, logged).
if (hr_get('download') !== '') {
    $download = $records->downloadable(hr_get('download'));
    if (!$download) {
        hr_forbidden('Document not available.');
    }
    [$version, $doc] = $download;
    hr_audit('adm.records.download', ['document_id' => $doc['document_id'], 'version' => (int) $version['version_no']]);
    hr_send_private_file($version['file_path'], preg_replace('/\s+/', '-', $doc['title']) . '-v' . (int) $version['version_no']);
}

$view = hr_get('id') !== '' ? $records->find(hr_get('id')) : null;
if (hr_get('id') !== '' && !$view) {
    hr_forbidden('Document not found or not shared with you.');
}
$q = hr_get('q');
$recordCategories = hr_configurable_type_values('record_category', hr_get('category') ?: null);
$category = in_array(hr_get('category'), $recordCategories, true) ? hr_get('category') : '';
$status = in_array(hr_get('status'), ['Active', 'Archived', 'Disposed'], true) ? hr_get('status') : 'Active';
$list = $records->list($status, $category, $q);
$due = $canManage ? $records->dueForDisposal() : [];
$versions = $view ? $records->versions($view['document_id']) : [];
$linked = $view ? $records->legalItems($view['document_id']) : [];
$departments = array_column(hr_all('SELECT department_id, name FROM departments ORDER BY name'), 'name', 'department_id');

require APP_ROOT . '/resources/views/adm/administrative/records.php';
