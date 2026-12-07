<?php

/**
 * Self-Service document requests: Certificate of Employment (COE), BIR Form 2316 and payslip copies.
 *   Employee:  requests a document (document.request, own).
 *   HR:        issues or rejects it (document.manage). A COE and a payslip copy are generated with a
 *              verification code that anyone can check at /verify/document.php. BIR 2316 is uploaded
 *              by HR as the signed PDF (year-end tax adjustment is not computed by this system).
 * (/hr2/ess/documents.php through public/router.php, which signs the user in first.)
 * The rules are in app/Hr2/Ess/DocumentRequestService.php; the page is resources/views/hr2/ess/documents.php.
 */

use Atiera\Hr2\Ess\DocumentRequestService;

require_once APP_ROOT . '/app/Support/hr4/hr4.php';
hr_require_any('document.request', 'document.manage');

const DOC_TYPES = DocumentRequestService::TYPES;
$me = hr_me();
$documents = new DocumentRequestService();

/** Owner or document staff with scope over the employee. */
function doc_can_see(array $request, array $me): bool
{
    return $request['employee_id'] === $me['employee_id'] || hr_can('document.manage', hr_target($request));
}

/** The released payslip a payslip-copy request points to (used by the view). */
function doc_payslip(array $request): ?array
{
    return (new DocumentRequestService())->payslip($request);
}

function doc_verify_line(array $request): string
{
    return '<p style="margin-top:28px;font-size:12px;color:#555">Verification code <strong>' . hr_e($request['verification_code']) . '</strong> · check at '
        . hr_e(hr_absolute_url('/verify/document.php')) . '</p>';
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    if ($action === 'request') {
        hr_require('document.request');
        $type = hr_in('doc_type');
        try {
            $documents->request($me, $type, hr_in('purpose'), hr_in('tax_year'), hr_in('period_id'), hr_in('include_salary'));
            hr_flash('success', DOC_TYPES[$type] . ' requested. You will get a notification when it is ready.');
        } catch (RuntimeException $error) {
            hr_flash('danger', $error->getMessage());
        }
    }

    if ($action === 'cancel') {
        if ($documents->cancel(hr_in('request_id'), $me['employee_id'] ?? null)) {
            hr_flash('info', 'Request cancelled.');
        } else {
            hr_flash('warning', 'Only your own pending requests can be cancelled.');
        }
    }

    if (in_array($action, ['issue', 'reject'], true)) {
        $request = $documents->find(hr_in('request_id'));
        if (!$request || $request['status'] !== 'Pending') {
            hr_flash('warning', 'This request is no longer pending.');
            hr_redirect(hr_self());
        }
        hr_require('document.manage', hr_target($request));
        try {
            $documents->decide($request, $action === 'issue', hr_in('note'), $_FILES['file'] ?? null, $me);
        } catch (RuntimeException $error) {
            hr_flash('danger', $error->getMessage());
            hr_redirect(hr_self());
        }
        hr_flash('success', DOC_TYPES[$request['doc_type']] . ($action === 'issue' ? ' issued to ' : ' rejected for ') . $request['name'] . '.');
    }
    hr_redirect(hr_self());
}

// Download the uploaded BIR 2316.
if (hr_get('download') !== '') {
    $request = $documents->find(hr_get('download'));
    if (!$request || !doc_can_see($request, $me) || $request['status'] !== 'Ready' || !$request['file_path']) {
        hr_forbidden('Document not available.');
    }
    hr_send_private_file($request['file_path'], 'BIR-2316-' . $request['tax_year']);
}

// View a ready COE or payslip copy.
$view = null;
if (hr_get('view') !== '') {
    $view = $documents->find(hr_get('view'));
    if (!$view || !doc_can_see($view, $me) || $view['status'] !== 'Ready' || $view['doc_type'] === 'BIR2316') {
        hr_forbidden('Document not available.');
    }
}

$mine = $documents->mine($me['employee_id'] ?? '');
$periods = $documents->periods($me['employee_id'] ?? '');
$queue = [];
if (hr_can('document.manage')) {
    [$where, $params] = hr_scope_filter('document.manage');
    $queue = $documents->queue($me['employee_id'] ?? '', $where, $params);
}
$detail = static fn (array $r) => DOC_TYPES[$r['doc_type']]
    . ($r['doc_type'] === 'BIR2316' ? ' · ' . (int) $r['tax_year'] : '')
    . ($r['doc_type'] === 'PayslipCopy' ? ' · ' . ($r['period_name'] ?? '') : '')
    . ($r['doc_type'] === 'COE' && $r['include_salary'] ? ' · with salary' : '');

require APP_ROOT . '/resources/views/hr2/ess/documents.php';
