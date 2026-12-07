<?php

/**
 * HR1 One application (/hr1/applicants/application.php?id=, which signs the user in first): move it through the
 * stages, schedule interviews, prepare and approve the job offer, review the pre-employment documents and hire.
 * The rules are in app/Hr1/Recruitment/ApplicationService.php and app/Support/hr1/hr1.php; the page is
 * resources/views/hr1/applicants/application.php.
 */

use Atiera\Hr1\Recruitment\ApplicationService;

require_once APP_ROOT . '/app/Support/hr1/hr1.php';
hr_require('recruitment.application.view');

$me = hr_me();
$app = hr1_application(hr_in('id'));
if (!$app) {
    hr_flash('warning', 'Application not found.');
    hr_redirect(app_url('/hr1/applicants/pipeline.php'));
}
$target = hr1_application_target($app);
hr_require('recruitment.application.view', $target);
$appId = $app['application_id'];
$self = hr_self(['id' => $appId]);
$closed = !in_array($app['stage'], HR1_OPEN_STAGES, true);
$applications = new ApplicationService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    try {
        if ($closed && $action !== 'review_doc') {
            throw new RuntimeException('This application is closed (' . $app['stage'] . ').');
        }
        switch ($action) {
            case 'move':
                hr_require('recruitment.application.move', $target);
                hr_flash('success', $applications->move($app, hr_in('stage'), hr_in('note'), hr_in('assessment_score') !== '' ? hr_num('assessment_score') : null));
                break;

            case 'schedule_interview':
                hr_require('recruitment.interview.schedule', $target);
                $when = DateTime::createFromFormat('Y-m-d\TH:i', hr_in('scheduled_at'));
                $panel = array_values(array_unique(array_filter((array) ($_POST['panel'] ?? []), 'is_string')));
                hr_flash('success', $applications->scheduleInterview($app, $me, $when ?: null, $panel, hr_in('round'), hr_in('mode'), hr_in('location')));
                break;

            case 'interview_status':
                hr_require('recruitment.interview.schedule', $target);
                hr_flash('success', $applications->setInterviewStatus($appId, hr_in('interview_id'), hr_in('status')));
                break;

            case 'create_offer':
                hr_require('recruitment.offer.create', $target);
                hr_flash('success', $applications->createOffer($app, $me, [
                    'position_id' => hr_in('position_id'),
                    'contract_type_id' => hr_in('contract_type_id'),
                    'salary_amount' => hr_num('salary_amount'),
                    'start_date' => hr_date_in('start_date'),
                    'expires_at' => hr_date_in('expires_at'),
                    'notes' => hr_in('notes'),
                ]));
                break;

            case 'approve_offer':
            case 'reject_offer':
                hr_require('recruitment.offer.approve', $target);
                [$type, $message] = $applications->decideOffer($app, $me, hr_in('offer_id'), $action === 'approve_offer', hr_in('note'));
                hr_flash($type, $message);
                break;

            case 'withdraw_offer':
                hr_require('recruitment.offer.create', $target);
                $applications->withdrawOffer($appId, hr_in('offer_id'));
                hr_flash('info', 'Offer withdrawn.');
                break;

            case 'review_doc':
                hr_require('onboarding.document.verify');
                $status = $applications->reviewDocument($appId, hr_in('document_id'), hr_in('decision'), hr_in('remarks'));
                hr_flash('success', "Document marked $status.");
                break;

            case 'hire':
                hr_require('recruitment.hire', $target);
                $result = hr1_hire($appId);
                if ($result['already']) {
                    hr_flash('info', 'This applicant was already hired.');
                } else {
                    hr_flash('success', 'Hired! ' . $result['employee_code'] . ' now appears in HR3 (Employee list, shifts, leave) with onboarding tasks and probation reviews.');
                }
                hr_redirect(app_url('/hr1/onboarding/tasks.php?employee=' . rawurlencode($result['employee_id'])));
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect($self);
}

$answers = json_decode((string) $app['answers'], true) ?: [];
$interviews = $applications->interviews($appId);
$panelByInterview = $applications->panels($appId);
$offers = $applications->offers($appId);
$activeOffer = ApplicationService::activeOffer($offers);
$docs = $applications->documents($appId);
$history = $applications->history($appId);
$docsDone = ApplicationService::documentsDone($docs);
$offerAccepted = $activeOffer && $activeOffer['status'] === 'Accepted';
$isPanelOnly = hr_scope('recruitment.application.view') === 'own';
$contracts = $applications->contracts();
$employeeName = $app['employee_id'] ? $applications->employeeName($app['employee_id']) : null;

require APP_ROOT . '/resources/views/hr1/applicants/application.php';
