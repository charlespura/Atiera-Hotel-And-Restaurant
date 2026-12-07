<?php

/**
 * HR1 Job postings (/hr1/recruitment/postings.php through public/router.php, which signs the user in first): write a posting for an
 * approved manpower request, publish it on the careers page, close it or move it back to draft. The rules are in
 * app/Hr1/Recruitment/PostingService.php; the page is resources/views/hr1/recruitment/postings.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr1\Recruitment\PostingService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('recruitment.job.manage');

$me = hr_me();
$postingService = new PostingService();

/** The saved screening questions as the form's text (one per line). */
function postings_questions_text(?string $json): string
{
    return PostingService::questionsText($json);
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $postingId = hr_in('posting_id');

    if ($action === 'save') {
        try {
            [, $message] = $postingService->save($me, $postingId, [
                'requisition_id' => hr_in('requisition_id'),
                'title' => hr_in('title'),
                'description' => hr_in('description'),
                'qualifications' => hr_in('qualifications'),
                'screening_questions' => hr_in('screening_questions'),
                'location' => hr_in('location'),
                'show_salary' => isset($_POST['show_salary']),
                'opens_at' => hr_date_in('opens_at'),
                'closes_at' => hr_date_in('closes_at'),
            ], hr_in('publish') === '1');
            hr_flash('success', $message);
            hr_redirect(hr_self());
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
        }
        hr_redirect(hr_self(['requisition' => hr_in('requisition_id'), 'edit' => $postingId]));
    }

    if (isset(PostingService::TRANSITIONS[$action])) {
        $status = $postingService->transition($postingId, $action);
        if ($status !== null) {
            hr_flash('success', 'Posting is now ' . $status . '.');
        }
        hr_redirect(hr_self());
    }
    hr_redirect(hr_self());
}

$editing = hr_get('edit') !== '' ? $postingService->find(hr_get('edit')) : null;
$requisitionId = $editing['requisition_id'] ?? hr_get('requisition');
$approved = $postingService->approvedRequests();
$prefill = null;
foreach ($approved as $row) {
    if ($row['requisition_id'] === $requisitionId) {
        $prefill = $row;
    }
}
$postings = $postingService->all();

require APP_ROOT . '/resources/views/hr1/recruitment/postings.php';
