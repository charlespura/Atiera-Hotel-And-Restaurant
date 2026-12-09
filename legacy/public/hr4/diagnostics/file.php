<?php

/**
 * HR4 Diagnostic Scheduling files, served from private storage after a permission check:
 *   ?id=<request>&f=referral   the referral slip PDF   (the employee, HR approvers and HR billing)
 *   ?id=<request>&f=routing    the uploaded routing slip
 *   ?sig=main | alt            a signatory's e-signature image (Clinic setup only)
 */
require_once __DIR__ . '/../../../bootstrap/app.php';
require_once APP_ROOT . '/app/Hr4/Diagnostics/diagnostics.php';
hr_require_any('diagnostic.request', 'diagnostic.approve', 'diagnostic.bill', 'diagnostic.setup');

$signature = hr_get('sig');
if ($signature !== '') {
    hr_require('diagnostic.setup');
    $relative = diag_setting($signature === 'alt' ? 'alt_signature' : 'signatory_signature');
    if (!diag_signature_path($relative)) {
        http_response_code(404);
        exit('No signature uploaded.');
    }
    hr_send_private_file($relative, 'signature');
}

$request = diag_request(hr_get('id'));
if (!$request || !diag_can_view($request)) {
    http_response_code(404);
    exit('File not found.');
}
if (hr_get('f') === 'routing') {
    $relative = (string) $request['routing_slip_file'];
    $name = 'Routing-slip-' . $request['ref_no'];
} else {
    $relative = (string) $request['referral_file'];
    $name = 'REF-' . $request['ref_no'];
}
if ($relative === '') {
    http_response_code(404);
    exit('This file is not available yet.');
}
hr_send_private_file($relative, $name);
