<?php
/**
 * HR1 / HR2 / HR4 pages and the RBAC permission each one needs.
 * Shared by the global search (public/include/search_index.php) and the chatbot's
 * verified links (ChatbotNavigation), so both offer the same pages to the same people.
 *
 * key => [title, search keywords, path under public/, permission]
 */
function hr_module_pages(): array
{
    return [
        // HR1: talent acquisition and onboarding
        'requisitions' => ['Manpower requisitions', ['requisition', 'manpower', 'headcount', 'hiring request'], '/recruitment/requisitions.php', 'recruitment.requisition.create'],
        'job_postings' => ['Job postings', ['job', 'posting', 'vacancy', 'hiring', 'recruitment'], '/recruitment/postings.php', 'recruitment.job.manage'],
        'applicant_pipeline' => ['Applicant pipeline', ['applicant', 'application', 'candidate', 'pipeline', 'screening'], '/applicants/pipeline.php', 'recruitment.application.view'],
        'interviews' => ['Interviews', ['interview', 'scorecard', 'panel'], '/applicants/interviews.php', 'recruitment.interview.feedback'],
        'job_offers' => ['Job offers', ['offer', 'job offer'], '/applicants/offers.php', 'recruitment.offer.create'],
        'onboarding_tasks' => ['Onboarding tasks', ['onboarding', 'new hire', 'checklist'], '/onboarding/tasks.php', 'onboarding.task.view'],
        'pre_employment' => ['Pre-employment requirements', ['requirements', 'nbi', 'sss', 'philhealth', 'pagibig', 'tin', 'documents'], '/onboarding/requirements.php', 'onboarding.document.verify'],
        'appraisals' => ['Performance appraisals', ['appraisal', 'performance', 'evaluation', 'kpi', 'goals', 'rating'], '/performance/appraisals.php', 'performance.review'],
        'my_appraisal' => ['My appraisal (self-review)', ['my appraisal', 'self review', 'self-evaluation', 'my performance', 'my rating'], '/performance/myAppraisal.php', 'performance.self'],
        'probation' => ['Probation reviews', ['probation', 'regularization', 'evaluation'], '/performance/probation.php', 'probation.review.submit'],
        'recognition' => ['Recognition wall', ['recognition', 'kudos', 'award', 'thanks'], '/recognition/wall.php', 'recognition.post'],
        // HR2: talent development and self-service
        'competencies' => ['Competencies', ['competency', 'skills', 'gap'], '/competency/assessments.php', 'competency.assess'],
        'courses' => ['Courses (LMS)', ['course', 'learning', 'lms', 'quiz', 'certificate'], '/learning/courses.php', 'learning.course.enroll'],
        'my_learning' => ['My learning', ['my courses', 'my training', 'certificate'], '/learning/myLearning.php', 'learning.course.enroll'],
        'training_sessions' => ['Training sessions', ['training', 'seminar', 'session'], '/training/sessions.php', 'training.session.manage'],
        'succession' => ['Succession plans', ['succession', 'successor', 'key position'], '/succession/plans.php', 'succession.plan.view'],
        'self_service' => ['Self-Service home', ['self service', 'ess', 'my info'], '/ess/home.php', 'ess.profile.update'],
        'documents' => ['Document requests (COE, BIR 2316, payslip copy)', ['coe', 'certificate of employment', '2316', 'bir', 'payslip copy', 'document'], '/ess/documents.php', 'document.request'],
        'profile_requests' => ['Profile change requests', ['profile change', 'update my info', 'change address'], '/ess/profileRequests.php', 'ess.profile.update'],
        // HR3: overtime (the other HR3 pages are in the search index and chatbot catalog already)
        'overtime' => ['Overtime requests', ['overtime', 'ot', 'obertaym', 'extra hours', 'file overtime'], '/overtime/requests.php', 'overtime.request'],
        'official_business' => ['Official business', ['official business', 'ob', 'field work', 'out of office'], '/overtime/officialBusiness.php', 'ob.request'],
        'announcements' => ['Announcements and policies', ['announcement', 'memo', 'policy', 'handbook', 'acknowledge'], '/announcements/board.php', 'ess.profile.update'],
        // HR4: compensation, payroll, benefits and separation
        'payslips' => ['My payslips', ['payslip', 'salary', 'pay'], '/ess/payslips.php', 'payslip.view'],
        'resignation' => ['Resignation', ['resign', 'resignation', 'quit'], '/ess/resign.php', 'separation.request'],
        'my_benefits' => ['My benefits', ['benefits', 'hmo', 'insurance'], '/benefits/myBenefits.php', 'benefits.enroll'],
        'job_history' => ['201 file and job history', ['201', 'job history', 'transfer', 'promotion'], '/employee/jobHistory.php', 'employee.status.change'],
        'government_ids' => ['Government IDs', ['government id', 'sss', 'philhealth', 'pag-ibig', 'tin', 'bank'], '/employee/governmentIds.php', 'employee.sensitive.view'],
        'payroll_periods' => ['Payroll periods', ['payroll', 'payrun', 'compute pay'], '/payroll/periods.php', 'payroll.run'],
        'payroll_rates' => ['Payroll rates and tax table', ['tax', 'contribution', 'sss rate', 'withholding'], '/payroll/contributions.php', 'payroll.run'],
        'salary_grades' => ['Salary grades', ['salary grade', 'pay scale', 'compensation'], '/compensation/grades.php', 'compensation.manage'],
        'salary_adjustments' => ['Salary adjustments', ['raise', 'increase', 'salary adjustment'], '/compensation/adjustments.php', 'compensation.manage'],
        'benefit_plans' => ['Benefit plans', ['hmo plan', 'benefit plan', 'enrollment'], '/benefits/plans.php', 'benefits.manage'],
        'separations' => ['Separations and clearance', ['separation', 'clearance', 'final pay', 'offboarding', 'exit'], '/separation/requests.php', 'separation.clearance.sign'],
        'analytics' => ['HR analytics', ['analytics', 'turnover', 'headcount', 'time to hire'], '/analytics/overview.php', 'analytics.view'],
        // ADM: Administrative department
        'facilities' => ['Facilities reservation', ['facility', 'room', 'function hall', 'reserve', 'book a room', 'van'], '/administrative/facilities.php', 'facility.reserve'],
        'records' => ['Documents and records', ['records', 'archive', 'document management', 'file', 'permit copy'], '/administrative/records.php', 'records.view'],
        'legal' => ['Legal: contracts, permits and cases', ['legal', 'contract', 'permit', 'license', 'case', 'complaint'], '/administrative/legal.php', 'legal.view'],
        'visitors' => ['Visitor management', ['visitor', 'guest pass', 'front desk', 'check in visitor'], '/administrative/visitors.php', 'visitor.register'],
        'roles' => ['Roles and permissions', ['rbac', 'role', 'permission', 'access'], '/rbac/assignments.php', 'role.assign'],
        'audit_trail' => ['Audit trail (user activity log)', ['audit', 'audit trail', 'activity log', 'who approved', 'who deleted', 'user actions', 'history'], '/rbac/auditTrail.php', 'audit.view'],
    ];
}
