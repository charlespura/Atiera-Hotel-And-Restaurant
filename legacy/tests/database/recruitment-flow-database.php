<?php

/**
 * HR1 recruitment with the demo manager, recruiter, interviewer and admin: manpower request (never approved by the
 * requester, checked against the FIN salaries budget) → job posting → an application (as the careers portal saves
 * it) → screening → interview and panel scores → job offer (approved by someone else) → requirements → hiring
 * (employee record and staff account in one step, only once). Everything is rolled back.
 *
 *   ATIERA_DB_TEST=1 php tests/database/recruitment-flow-database.php
 */
require_once dirname(__DIR__) . '/support/database-test.php';
require_once APP_ROOT . '/app/Fin/fin.php';
require_once APP_ROOT . '/app/Hr1/hr1.php';
require_once APP_ROOT . '/app/Hr1/Recruitment/careers.php';

use Atiera\Fin\Financials\BudgetService;
use Atiera\Hr1\Recruitment\ApplicationService;
use Atiera\Hr1\Recruitment\InterviewService;
use Atiera\Hr1\Recruitment\PostingService;
use Atiera\Hr1\Recruitment\RequisitionService;

db_test_run('HR1 recruitment', static function (): void {
    $requisitions = new RequisitionService();
    $postings = new PostingService();
    $applications = new ApplicationService();
    $interviews = new InterviewService();
    $position = hr_one('SELECT position_id, title FROM positions ORDER BY title LIMIT 1');
    $contract = hr_one('SELECT contract_type_id FROM contract_types WHERE is_active = 1 ORDER BY name LIMIT 1');
    db_check($position && $contract, 'the demo has a position and an employment type');

    // Finance makes room in the department's salaries budget (5100) for this test.
    $manager = db_as('demo.manager');
    $department = $manager['department_id'];
    db_as('demo.finmanager');
    $year = (int) date('Y');
    $current = (float) hr_val("SELECT amount FROM fin_budgets WHERE fiscal_year = ? AND department_id = ? AND account_code = '5100'", [$year, $department]);
    (new BudgetService())->save($year, $department, '5100', $current + 5000000, 'test', hr_me()['user_id']);

    // 1. Manpower request: filed by the manager, approved by someone else.
    $manager = db_as('demo.manager');
    $request = ['position_id' => $position['position_id'], 'slots' => '1', 'reason' => 'New', 'salary_min' => '15000', 'salary_max' => '18000',
        'contract_type_id' => '', 'needed_by' => date('Y-m-d', strtotime('+30 days')), 'justification' => 'Test: busy season'];
    db_check(db_refuses(fn () => $requisitions->create($manager, $department, ['salary_min' => '20000'] + $request)), 'the minimum salary cannot be above the maximum');
    $requisitions->create($manager, $department, $request);
    $reqId = hr_val("SELECT requisition_id FROM job_requisitions WHERE requested_by = ? AND justification = 'Test: busy season'", [$manager['user_id']]);
    $req = $requisitions->find($reqId);
    db_check($req['status'] === 'Pending', 'the manpower request waits for approval');
    db_check(db_refuses(fn () => $requisitions->decide($manager, $req, 'approve', '', '')), 'the requester cannot approve their own request');
    $admin = db_as('demo.admin');
    $requisitions->decide($admin, $req, 'approve', '', '');
    db_check($requisitions->find($reqId)['status'] === 'Approved', 'another approver approves it within the salaries budget');

    // 2. The recruiter posts the job.
    $recruiter = db_as('demo.recruiter');
    $posting = ['requisition_id' => $reqId, 'title' => 'Test Kitchen Helper', 'description' => 'Helps the kitchen.', 'qualifications' => 'Willing to learn.',
        'screening_questions' => '', 'location' => '', 'show_salary' => false, 'opens_at' => date('Y-m-d'), 'closes_at' => null];
    db_check(db_refuses(fn () => $postings->save($recruiter, '', ['title' => ''] + $posting, true)), 'a posting needs a title');
    db_check(db_refuses(fn () => $postings->save($recruiter, '', ['closes_at' => date('Y-m-d', strtotime('-1 day'))] + $posting, true)), 'it cannot close before it opens');
    [$postingId] = $postings->save($recruiter, '', $posting, true);
    db_check($postings->find($postingId)['status'] === 'Published', 'the job is published on the careers page');

    // 3. An application, as the careers portal saves it.
    $applicantId = hr_uuid();
    $appId = hr_uuid();
    $email = 'test.applicant.' . bin2hex(random_bytes(3)) . '@example.com';
    hr_exec(
        'INSERT INTO applicants (applicant_id, email, password_hash, email_verified_at, first_name, last_name, phone, consent_accepted_at) VALUES (?, ?, ?, NOW(), ?, ?, ?, NOW())',
        [$applicantId, $email, password_hash('x', PASSWORD_DEFAULT), 'Testa', 'Aplikante', '09170000000']
    );
    hr_exec(
        "INSERT INTO applications (application_id, reference_no, posting_id, applicant_id, resume_path) VALUES (?, ?, ?, ?, 'resumes/test.pdf')",
        [$appId, careers_next_reference(), $postingId, $applicantId]
    );
    $app = hr1_application($appId);
    db_check($app['stage'] === 'New', 'the application starts as New');

    // 4. Screening and the interview.
    db_check(db_refuses(fn () => $applications->move($app, 'Hired', '', null)), 'Hired is only set by hiring');
    $applications->move($app, 'Shortlisted', 'Good fit', null);
    $app = hr1_application($appId);
    $interviewer = hr_one("SELECT e.employee_id FROM employees e JOIN users u ON u.user_id = e.user_id WHERE u.username = 'demo.interviewer'");
    $when = new DateTime('+2 days 10:00');
    db_check(db_refuses(fn () => $applications->scheduleInterview($app, $recruiter, $when, [], 'Initial', 'Onsite', 'HR office')), 'an interview needs a panel');
    $applications->scheduleInterview($app, $recruiter, $when, [$interviewer['employee_id']], 'Initial', 'Onsite', 'HR office');
    $app = hr1_application($appId);
    $interviewId = hr_val('SELECT interview_id FROM interviews WHERE application_id = ?', [$appId]);
    db_check($app['stage'] === 'Interview', 'scheduling moves the application to Interview');
    db_check((bool) hr_val("SELECT 1 FROM visitors WHERE source = 'Interview' AND source_id = ?", [$interviewId]), 'an on-site interview pre-registers the applicant at the front desk (ADM)');
    db_as('demo.interviewer');
    db_check(db_refuses(fn () => $interviews->submitScore($interviewId, $recruiter['employee_id'], 4, 'Hire', '')), 'only the panel can score');
    db_check(db_refuses(fn () => $interviews->submitScore($interviewId, $interviewer['employee_id'], 6, 'Hire', '')), 'the score is 1 to 5');
    $interviews->submitScore($interviewId, $interviewer['employee_id'], 4, 'Hire', 'Good attitude');
    db_check(hr_val('SELECT status FROM interviews WHERE interview_id = ?', [$interviewId]) === 'Done', 'the interview is done once the whole panel scored');

    // 5. The offer: prepared by the recruiter, approved by someone else, accepted on the portal.
    $recruiter = db_as('demo.recruiter');
    $offer = ['position_id' => $position['position_id'], 'contract_type_id' => $contract['contract_type_id'], 'salary_amount' => 16000.0,
        'start_date' => date('Y-m-d', strtotime('+14 days')), 'expires_at' => date('Y-m-d', strtotime('+7 days')), 'notes' => ''];
    db_check(db_refuses(fn () => $applications->createOffer($app, $recruiter, ['expires_at' => date('Y-m-d', strtotime('-1 day'))] + $offer)), 'the answer-by date cannot be past');
    $applications->createOffer($app, $recruiter, $offer);
    db_check(db_refuses(fn () => $applications->createOffer(hr1_application($appId), $recruiter, $offer)), 'only one active offer at a time');
    $app = hr1_application($appId);
    $offerId = hr_val('SELECT offer_id FROM job_offers WHERE application_id = ?', [$appId]);
    db_check(db_refuses(fn () => $applications->decideOffer($app, $recruiter, $offerId, true, '')), 'the recruiter cannot approve their own offer');
    $admin = db_as('demo.admin');
    $applications->decideOffer($app, $admin, $offerId, true, '');
    db_check(hr_val('SELECT status FROM job_offers WHERE offer_id = ?', [$offerId]) === 'Sent', 'the approved offer is sent to the applicant');
    hr_exec("UPDATE job_offers SET status = 'Accepted' WHERE offer_id = ?", [$offerId]); // the applicant accepts on the careers portal

    // 6. Requirements, then hiring.
    db_as('demo.recruiter');
    db_check(db_refuses(fn () => hr1_hire($appId)), 'no hiring before the requirements are complete');
    foreach (array_keys(CAREERS_REQUIRED_DOCS) as $type) {
        hr_exec("INSERT INTO applicant_documents (document_id, application_id, doc_type, file_path, status) VALUES (?, ?, ?, 'docs/test.pdf', 'Submitted')", [hr_uuid(), $appId, $type]);
    }
    $docs = hr_all('SELECT document_id FROM applicant_documents WHERE application_id = ?', [$appId]);
    db_check(db_refuses(fn () => $applications->reviewDocument($appId, $docs[0]['document_id'], 'reject', '')), 'a rejected document needs a reason for the applicant');
    foreach ($docs as $doc) {
        $applications->reviewDocument($appId, $doc['document_id'], 'verify', '');
    }
    $hired = hr1_hire($appId);
    $employee = hr_employee($hired['employee_id']);
    db_check(!$hired['already'] && $employee && $employee['user_id'] === $hired['user_id'], 'hiring makes the employee record and the staff account');
    db_check(hr1_application($appId)['stage'] === 'Hired', 'the application is Hired');
    db_check((bool) hr_val("SELECT 1 FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = ? AND r.name = 'Employee'", [$hired['user_id']]), 'the new hire gets the Employee role');
    db_check(hr1_hire($appId)['already'] === true && (int) hr_val('SELECT COUNT(*) FROM users WHERE email = ?', [$email]) === 1, 'hiring twice does not make a second account');
});
