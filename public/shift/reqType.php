<?php

/** Compatibility route: shift request types are managed in the shared dropdown editor. */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';

$target = app_url('/settings/configurableTypes.php?group=shift_request_type');
$edit = hr_get('edit');
if ($edit !== '') {
    $target .= '&edit=' . rawurlencode($edit);
}
hr_redirect($target);
