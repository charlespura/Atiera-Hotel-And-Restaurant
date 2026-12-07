<?php

/**
 * Permission-checked download of private HR files (never under public/).
 *   ?application=ID   resume (&file=cover: cover letter file)  needs recruitment.application.view on that application
 *   ?document=ID      pre-employment requirement  needs onboarding.document.verify
 *   ?employee_doc=ID  201-file document           needs employee.sensitive.view on that employee
 */
require_once __DIR__ . '/../../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr1/hr1.php';

if (hr_get('application') !== '') {
    $app = hr1_application(hr_get('application'));
    if (!$app) {
        http_response_code(404);
        exit('Not found.');
    }
    hr_require('recruitment.application.view', hr1_application_target($app));
    if (hr_get('file') === 'cover') {
        if (empty($app['cover_letter_path'])) {
            http_response_code(404);
            exit('Not found.');
        }
        hr_send_private_file($app['cover_letter_path'], 'Cover-letter-' . $app['reference_no']);
    }
    hr_send_private_file($app['resume_path'], 'Resume-' . $app['reference_no']);
}

if (hr_get('document') !== '') {
    hr_require('onboarding.document.verify');
    $doc = hr_one('SELECT d.*, a.reference_no FROM applicant_documents d JOIN applications a ON a.application_id = d.application_id WHERE d.document_id = ?', [hr_get('document')]);
    if (!$doc || !$doc['file_path']) {
        http_response_code(404);
        exit('Not found.');
    }
    hr_send_private_file($doc['file_path'], $doc['doc_type'] . '-' . $doc['reference_no']);
}

if (hr_get('employee_doc') !== '') {
    $doc = hr_one('SELECT d.*, e.department_id FROM employee_documents d JOIN employees e ON e.employee_id = d.employee_id WHERE d.doc_id = ?', [hr_get('employee_doc')]);
    if (!$doc || !str_starts_with((string) $doc['file_reference'], 'private:')) {
        http_response_code(404);
        exit('Not found.');
    }
    hr_require('employee.sensitive.view', hr_target($doc));
    hr_send_private_file(substr($doc['file_reference'], 8), preg_replace('/\s+/', '-', (string) $doc['doc_type']));
}

http_response_code(400);
exit('Missing file reference.');
