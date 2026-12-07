<?php

/**
 * HR1 Pre-employment requirements (/hr1/onboarding/requirements.php through public/router.php, which signs the user in first): verify,
 * reject or waive the documents applicants send. The list is in app/Hr1/Onboarding/RequirementService.php and the
 * review in app/Support/hr1/hr1.php; the page is resources/views/hr1/onboarding/requirements.php.
 */

use Atiera\Hr1\Onboarding\RequirementService;

require_once APP_ROOT . '/app/Support/hr1/hr1.php';
hr_require('onboarding.document.verify');

if (hr_is_post()) {
    hr_csrf_check();
    try {
        $status = hr1_review_document(hr_in('document_id'), hr_in('decision'), hr_in('remarks'));
        hr_flash('success', "Document marked $status.");
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self(['status' => hr_get('status')]));
}

$requirements = new RequirementService();
$status = in_array(hr_get('status'), RequirementService::STATUSES, true) ? hr_get('status') : 'Submitted';
$counts = $requirements->counts();
$docs = $requirements->documents($status);

require APP_ROOT . '/resources/views/hr1/onboarding/requirements.php';
