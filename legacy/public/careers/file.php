<?php

/**
 * Applicants open their own files only (stored under storage/private/hr, never public).
 *   ?saved=resume|cover                         the resume / cover letter saved on My profile
 *   ?application=ID&file=resume|cover           what was sent with one of their applications
 */
require_once dirname(__DIR__, 2) . '/app/Hr1/Recruitment/careers.php';

$applicant = careers_require_login();
$file = hr_get('saved') !== '' ? hr_get('saved') : hr_get('file');
$column = match ($file) {
    'resume' => 'resume_path', 'cover' => 'cover_letter_path', default => null
};
if (!$column) {
    http_response_code(400);
    exit('Missing file reference.');
}
$label = $file === 'resume' ? 'Resume' : 'Cover-letter';

if (hr_get('saved') !== '') {
    if (!careers_is_private_path($applicant[$column])) {
        http_response_code(404);
        exit('Not found.');
    }
    hr_send_private_file($applicant[$column], $label);
}

$application = hr_one(
    'SELECT reference_no, ' . $column . ' AS path FROM applications WHERE application_id = ? AND applicant_id = ?',
    [hr_get('application'), $applicant['applicant_id']]
);
if (!$application || !careers_is_private_path($application['path'])) {
    http_response_code(404);
    exit('Not found.');
}
hr_send_private_file($application['path'], $label . '-' . $application['reference_no']);
