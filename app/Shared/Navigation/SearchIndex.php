<?php

namespace App\Shared\Navigation;

use App\Models\User;
use App\Support\Access;
use App\Support\Navigation\Shell;

/**
 * The header search (legacy public/include/search.php and search-index.php): a fixed list of pages, never a folder scan.
 * A page is found when its title or a keyword contains the search and this person may open it: its own "permission" or
 * "access" rule, else the page-access rule of its address.
 */
final class SearchIndex
{
    /** @var list<array{title: string, keywords: list<string>, url: string, access?: array, permission?: string}> */
    public const PAGES = [
        0 => [
            'title' => 'Dashboard',
            'keywords' => [
                0 => 'dashboard',
                1 => 'home',
            ],
            'url' => Shell::DASHBOARD,
        ],
        1 => [
            'title' => 'Employee MasterList',
            'keywords' => [
                0 => 'employee',
                1 => 'employees',
                2 => 'staff',
                3 => 'list',
            ],
            'url' => '/shared/employee/employee.php',
        ],
        2 => [
            'title' => 'Add Employee',
            'keywords' => [
                0 => 'add employee',
                1 => 'new employee',
                2 => 'create employee',
            ],
            'url' => '/shared/employee/addemployee.php',
        ],
        3 => [
            'title' => 'Create Employee Account',
            'keywords' => [
                0 => 'create account',
                1 => 'create acc',
                2 => 'create user',
                3 => 'new user account',
                4 => 'create employee account',
                5 => 'user account',
            ],
            'url' => '/shared/user/create-user.php',
        ],
        4 => [
            'title' => 'User Profile',
            'keywords' => [
                0 => 'user',
                1 => 'profile',
                2 => 'account',
            ],
            'url' => '/shared/user/user-profile.php',
        ],
        5 => [
            'title' => 'User Log',
            'keywords' => [
                0 => 'user log',
                1 => 'login history',
                2 => 'sign in log',
            ],
            'url' => '/shared/user/user-log.php',
        ],
        6 => [
            'title' => 'Attendance Log',
            'keywords' => [
                0 => 'attendance',
                1 => 'time log',
                2 => 'clock',
            ],
            'url' => '/hr3/time-attendance/time.php',
        ],
        7 => [
            'title' => 'Attendance Exceptions',
            'keywords' => [
                0 => 'exception',
                1 => 'anomaly',
                2 => 'attendance anomaly',
                3 => 'missing clock-out',
                4 => 'absent',
                5 => 'late pattern',
            ],
            'url' => '/hr3/time-attendance/exceptions.php',
        ],
        8 => [
            'title' => 'Attendance Corrections',
            'keywords' => [
                0 => 'correction',
                1 => 'missed clock-out',
                2 => 'forgot to clock out',
                3 => 'wrong time',
                4 => 'certificate of attendance',
            ],
            'url' => '/hr3/time-attendance/corrections.php',
            'access' => [
                'any' => [
                    0 => [
                        0 => 'attendance.correction.request',
                        1 => 'own',
                    ],
                    1 => [
                        0 => 'attendance.correction.approve',
                        1 => 'own',
                    ],
                ],
            ],
        ],
        9 => [
            'title' => 'Close the Cut-off',
            'keywords' => [
                0 => 'cut-off',
                1 => 'cutoff',
                2 => 'close period',
                3 => 'payroll hand-off',
                4 => 'timesheet checklist',
            ],
            'url' => '/hr3/timesheet/cutoff.php',
            'access' => [
                'any' => [
                    0 => [
                        0 => 'timesheet.approve',
                        1 => 'department',
                    ],
                    1 => [
                        0 => 'payroll.run',
                        1 => 'all',
                    ],
                ],
            ],
        ],
        10 => [
            'title' => 'Publish Roster',
            'keywords' => [
                0 => 'publish',
                1 => 'roster',
                2 => 'schedule draft',
                3 => 'publish schedule',
            ],
            'url' => '/hr3/shift/publish.php',
        ],
        11 => [
            'title' => 'Leave Calendar',
            'keywords' => [
                0 => 'leave calendar',
                1 => 'who is off',
                2 => 'on leave',
                3 => 'coverage',
            ],
            'url' => '/hr3/leave/calendar.php',
        ],
        12 => [
            'title' => 'Face Recognition',
            'keywords' => [
                0 => 'face',
                1 => 'camera',
                2 => 'clock in',
                3 => 'clock out',
                4 => 'time clock',
                5 => 'python',
            ],
            'url' => '/hr3/time-check/clockin-python.php',
            'access' => [
                0 => 'attendance.view',
                1 => 'all',
            ],
        ],
        13 => [
            'title' => 'Office Location and Kiosks',
            'keywords' => [
                0 => 'location',
                1 => 'manage location',
                2 => 'allowed location',
                3 => 'office location',
                4 => 'kiosk',
            ],
            'url' => '/hr3/time-check/set-office-location.php',
        ],
        14 => [
            'title' => 'Assign Shift',
            'keywords' => [
                0 => 'assign shift',
                1 => 'shift',
            ],
            'url' => '/hr3/shift/assign-shift.php',
        ],
        15 => [
            'title' => 'My Shift',
            'keywords' => [
                0 => 'my shift',
                1 => 'shift',
            ],
            'url' => '/hr3/shift/assign-shift.php',
        ],
        16 => [
            'title' => 'View Shift',
            'keywords' => [
                0 => 'view shift',
                1 => 'shift list',
            ],
            'url' => '/hr3/shift/view-shift.php',
        ],
        17 => [
            'title' => 'No Shift Employee',
            'keywords' => [
                0 => 'no shift',
                1 => 'unassigned',
            ],
            'url' => '/hr3/shift/no-shift.php',
        ],
        18 => [
            'title' => 'Shift Auto Balance',
            'keywords' => [
                0 => 'auto balance',
                1 => 'shift balance',
            ],
            'url' => '/hr3/shift/shift-auto-balance.php',
        ],
        19 => [
            'title' => 'Request Shift',
            'keywords' => [
                0 => 'request shift',
            ],
            'url' => '/hr3/shift/req-shift.php',
        ],
        20 => [
            'title' => 'Add Shift',
            'keywords' => [
                0 => 'add shift',
            ],
            'url' => '/hr3/shift/add-shift.php',
        ],
        21 => [
            'title' => 'Shift Request Type',
            'keywords' => [
                0 => 'request type',
            ],
            'url' => '/shared/settings/configurable-types.php?group=shift_request_type',
        ],
        22 => [
            'title' => 'Shift Status Type',
            'keywords' => [
                0 => 'status type',
            ],
            'url' => '/hr3/shift/status-type.php',
        ],
        23 => [
            'title' => 'Timesheet',
            'keywords' => [
                0 => 'timesheet',
            ],
            'url' => '/hr3/timesheet/timesheet.php',
        ],
        24 => [
            'title' => 'Timesheet Report',
            'keywords' => [
                0 => 'timesheet report',
            ],
            'url' => '/hr3/timesheet/timesheet-report.php',
        ],
        25 => [
            'title' => 'Timesheet 15 Days',
            'keywords' => [
                0 => '15 days',
                1 => 'half month',
            ],
            'url' => '/hr3/timesheet/timesheet15day.php',
        ],
        26 => [
            'title' => 'Assign Leave',
            'keywords' => [
                0 => 'assign leave',
            ],
            'url' => '/hr3/leave/assign-leave.php',
        ],
        27 => [
            'title' => 'Request Leave',
            'keywords' => [
                0 => 'request leave',
            ],
            'url' => '/hr3/leave/assign-leave.php',
        ],
        28 => [
            'title' => 'Leave Balance',
            'keywords' => [
                0 => 'leave balance',
            ],
            'url' => '/hr3/leave/leave-balance.php',
        ],
        29 => [
            'title' => 'Employee Leave Balance',
            'keywords' => [
                0 => 'employee leave',
            ],
            'url' => '/hr3/leave/employee-leave-balance.php',
        ],
        30 => [
            'title' => 'Leave Type',
            'keywords' => [
                0 => 'leave type',
            ],
            'url' => '/hr3/leave/leave-type.php',
        ],
        31 => [
            'title' => 'Employee Claims',
            'keywords' => [
                0 => 'claims',
                1 => 'employee claims',
            ],
            'url' => '/hr3/claims/view-assign-claim.php',
        ],
        32 => [
            'title' => 'My Claims',
            'keywords' => [
                0 => 'my claims',
            ],
            'url' => '/hr3/claims/view-assign-claim.php',
        ],
        33 => [
            'title' => 'Assign Claims',
            'keywords' => [
                0 => 'assign claims',
            ],
            'url' => '/hr3/claims/claims.php',
        ],
        34 => [
            'title' => 'Submit Claims',
            'keywords' => [
                0 => 'submit claims',
            ],
            'url' => '/hr3/claims/claims.php',
        ],
        35 => [
            'title' => 'Event Type',
            'keywords' => [
                0 => 'event type',
            ],
            'url' => '/shared/settings/configurable-types.php?group=claim_event_type',
        ],
        36 => [
            'title' => 'Expenses Type',
            'keywords' => [
                0 => 'expenses type',
            ],
            'url' => '/hr3/claims/expenses-type.php',
        ],
        37 => [
            'title' => ' Claims Budget Summary',
            'keywords' => [
                0 => 'expenses type',
            ],
            'url' => '/hr3/claims/claims-view.php',
        ],
        38 => [
            'title' => 'Export Protection (PDF / Excel passwords)',
            'keywords' => [
                0 => 'pdf password',
                1 => 'export password',
                2 => 'excel password',
                3 => 'report password',
                4 => 'export',
            ],
            'url' => '/shared/user/pdf-report-password.php',
        ],
        39 => [
            'title' => 'Session Timeout (auto sign-out)',
            'keywords' => [
                0 => 'session timeout',
                1 => 'idle',
                2 => 'logout timer',
                3 => 'auto logout',
                4 => 'inactivity',
            ],
            'url' => '/shared/settings/session-timeout.php',
            'permission' => 'user.manage',
        ],
        40 => [
            'title' => 'ATIERAbot Review (answers marked Incorrect)',
            'keywords' => [
                0 => 'chatbot review',
                1 => 'atierabot',
                2 => 'incorrect answers',
                3 => 'chatbot feedback',
                4 => 'test cases',
            ],
            'url' => '/shared/settings/chatbot-review.php',
            'permission' => 'chatbot.review',
        ],
        41 => [
            'title' => 'Notification Management',
            'keywords' => [
                0 => 'notification',
            ],
            'url' => '/shared/settings/notification-management.php',
        ],
        42 => [
            'title' => 'System Health',
            'keywords' => [
                0 => 'system health',
                1 => 'monitoring',
            ],
            'url' => '/shared/settings/system-health.php',
        ],
        43 => [
            'title' => 'System Status',
            'keywords' => [
                0 => 'system status',
                1 => 'module status',
                2 => 'departments',
                3 => 'setup',
                4 => 'migration',
                5 => 'email delivery',
            ],
            'url' => '/shared/settings/module-name.php',
        ],
        44 => [
            'title' => 'Approve a sign-in',
            'keywords' => [
                0 => 'quick sign in',
                1 => 'qr',
                2 => 'scan',
                3 => 'approve',
                4 => 'code',
            ],
            'url' => '/shared/user/quick-signin.php',
        ],
        45 => [
            'title' => 'Sign-in & security',
            'keywords' => [
                0 => '2fa',
                1 => 'two-factor',
                2 => 'authenticator',
                3 => 'passkey',
                4 => 'sessions',
                5 => 'devices',
                6 => 'sign out',
                7 => 'security',
                8 => 'recovery codes',
            ],
            'url' => '/shared/user/security.php',
        ],
        46 => [
            'title' => 'Manpower requisitions',
            'keywords' => [
                0 => 'requisition',
                1 => 'manpower',
                2 => 'headcount',
                3 => 'hiring request',
            ],
            'url' => '/hr1/recruitment/requisitions.php',
            'permission' => 'recruitment.requisition.create',
        ],
        47 => [
            'title' => 'Job postings',
            'keywords' => [
                0 => 'job',
                1 => 'posting',
                2 => 'vacancy',
                3 => 'hiring',
                4 => 'recruitment',
            ],
            'url' => '/hr1/recruitment/postings.php',
            'permission' => 'recruitment.job.manage',
        ],
        48 => [
            'title' => 'Applicant pipeline',
            'keywords' => [
                0 => 'applicant',
                1 => 'application',
                2 => 'candidate',
                3 => 'pipeline',
                4 => 'screening',
            ],
            'url' => '/hr1/applicants/pipeline.php',
            'permission' => 'recruitment.application.view',
        ],
        49 => [
            'title' => 'Interviews',
            'keywords' => [
                0 => 'interview',
                1 => 'scorecard',
                2 => 'panel',
            ],
            'url' => '/hr1/applicants/interviews.php',
            'permission' => 'recruitment.interview.feedback',
        ],
        50 => [
            'title' => 'Job offers',
            'keywords' => [
                0 => 'offer',
                1 => 'job offer',
            ],
            'url' => '/hr1/applicants/offers.php',
            'permission' => 'recruitment.offer.create',
        ],
        51 => [
            'title' => 'Onboarding tasks',
            'keywords' => [
                0 => 'onboarding',
                1 => 'new hire',
                2 => 'checklist',
            ],
            'url' => '/hr1/onboarding/tasks.php',
            'permission' => 'onboarding.task.view',
        ],
        52 => [
            'title' => 'Pre-employment requirements',
            'keywords' => [
                0 => 'requirements',
                1 => 'nbi',
                2 => 'sss',
                3 => 'philhealth',
                4 => 'pagibig',
                5 => 'tin',
                6 => 'documents',
            ],
            'url' => '/hr1/onboarding/requirements.php',
            'permission' => 'onboarding.document.verify',
        ],
        53 => [
            'title' => 'Performance appraisals',
            'keywords' => [
                0 => 'appraisal',
                1 => 'performance',
                2 => 'evaluation',
                3 => 'kpi',
                4 => 'goals',
                5 => 'rating',
            ],
            'url' => '/hr1/performance/appraisals.php',
            'permission' => 'performance.review',
        ],
        54 => [
            'title' => 'My appraisal (self-review)',
            'keywords' => [
                0 => 'my appraisal',
                1 => 'self review',
                2 => 'self-evaluation',
                3 => 'my performance',
                4 => 'my rating',
            ],
            'url' => '/hr1/performance/my-appraisal.php',
            'permission' => 'performance.self',
        ],
        55 => [
            'title' => 'Probation reviews',
            'keywords' => [
                0 => 'probation',
                1 => 'regularization',
                2 => 'evaluation',
            ],
            'url' => '/hr1/performance/probation.php',
            'permission' => 'probation.review.submit',
        ],
        56 => [
            'title' => 'Recognition wall',
            'keywords' => [
                0 => 'recognition',
                1 => 'kudos',
                2 => 'award',
                3 => 'thanks',
            ],
            'url' => '/hr1/recognition/wall.php',
            'permission' => 'recognition.post',
        ],
        57 => [
            'title' => 'Competencies',
            'keywords' => [
                0 => 'competency',
                1 => 'skills',
                2 => 'gap',
            ],
            'url' => '/hr2/competency/assessments.php',
            'permission' => 'competency.assess',
        ],
        58 => [
            'title' => 'Courses (LMS)',
            'keywords' => [
                0 => 'course',
                1 => 'learning',
                2 => 'lms',
                3 => 'quiz',
                4 => 'certificate',
            ],
            'url' => '/hr2/learning/courses.php',
            'permission' => 'learning.course.enroll',
        ],
        59 => [
            'title' => 'My learning',
            'keywords' => [
                0 => 'my courses',
                1 => 'my training',
                2 => 'certificate',
            ],
            'url' => '/hr2/learning/my-learning.php',
            'permission' => 'learning.course.enroll',
        ],
        60 => [
            'title' => 'Training sessions',
            'keywords' => [
                0 => 'training',
                1 => 'seminar',
                2 => 'session',
            ],
            'url' => '/hr2/training/sessions.php',
            'permission' => 'training.session.manage',
        ],
        61 => [
            'title' => 'Succession plans',
            'keywords' => [
                0 => 'succession',
                1 => 'successor',
                2 => 'key position',
            ],
            'url' => '/hr2/succession/plans.php',
            'permission' => 'succession.plan.view',
        ],
        62 => [
            'title' => 'Self-Service home',
            'keywords' => [
                0 => 'self service',
                1 => 'ess',
                2 => 'my info',
            ],
            'url' => '/hr2/ess/home.php',
            'permission' => 'ess.profile.update',
        ],
        63 => [
            'title' => 'Document requests (COE, BIR 2316, payslip copy)',
            'keywords' => [
                0 => 'coe',
                1 => 'certificate of employment',
                2 => '2316',
                3 => 'bir',
                4 => 'payslip copy',
                5 => 'document',
            ],
            'url' => '/hr2/ess/documents.php',
            'permission' => 'document.request',
        ],
        64 => [
            'title' => 'Profile change requests',
            'keywords' => [
                0 => 'profile change',
                1 => 'update my info',
                2 => 'change address',
            ],
            'url' => '/hr2/ess/profile-requests.php',
            'permission' => 'ess.profile.update',
        ],
        65 => [
            'title' => 'Overtime requests',
            'keywords' => [
                0 => 'overtime',
                1 => 'ot',
                2 => 'obertaym',
                3 => 'extra hours',
                4 => 'file overtime',
            ],
            'url' => '/hr3/overtime/requests.php',
            'permission' => 'overtime.request',
        ],
        66 => [
            'title' => 'Official business',
            'keywords' => [
                0 => 'official business',
                1 => 'ob',
                2 => 'field work',
                3 => 'out of office',
            ],
            'url' => '/hr3/overtime/official-business.php',
            'permission' => 'ob.request',
        ],
        67 => [
            'title' => 'Staffing planner (staff needed from occupancy and banquets)',
            'keywords' => [
                0 => 'staffing',
                1 => 'manpower plan',
                2 => 'how many staff',
                3 => 'occupancy',
                4 => 'short staff',
            ],
            'url' => '/hr3/staffing/planner.php',
            'permission' => 'schedule.manage',
        ],
        68 => [
            'title' => 'Owner / GM dashboard (all departments)',
            'keywords' => [
                0 => 'gm',
                1 => 'general manager',
                2 => 'owner',
                3 => 'occupancy',
                4 => 'adr',
                5 => 'revpar',
                6 => 'executive',
                7 => 'kpi',
            ],
            'url' => '/shared/executive/dashboard.php',
            'permission' => 'executive.dashboard.view',
        ],
        69 => [
            'title' => 'Live Office (3D staff and department activity)',
            'keywords' => [
                0 => 'live office',
                1 => '3d office',
                2 => 'staff activity',
                3 => 'department activity',
                4 => 'workflow',
            ],
            'url' => '/shared/executive/live-office.php',
            'permission' => 'executive.dashboard.view',
        ],
        70 => [
            'title' => 'My approvals (everything waiting for my decision)',
            'keywords' => [
                0 => 'approval',
                1 => 'approve',
                2 => 'inbox',
                3 => 'pending',
                4 => 'backup approver',
                5 => 'delegate',
            ],
            'url' => '/shared/approvals/inbox.php',
            'permission' => 'ess.profile.update',
        ],
        71 => [
            'title' => 'Announcements and policies',
            'keywords' => [
                0 => 'announcement',
                1 => 'memo',
                2 => 'policy',
                3 => 'handbook',
                4 => 'acknowledge',
            ],
            'url' => '/shared/announcements/board.php',
            'permission' => 'ess.profile.update',
        ],
        72 => [
            'title' => 'My payslips',
            'keywords' => [
                0 => 'payslip',
                1 => 'salary',
                2 => 'pay',
            ],
            'url' => '/hr2/ess/payslips.php',
            'permission' => 'payslip.view',
        ],
        73 => [
            'title' => 'My loans and cash advances',
            'keywords' => [
                0 => 'loan',
                1 => 'cash advance',
                2 => 'vale',
                3 => 'salary loan',
                4 => 'borrow',
            ],
            'url' => '/hr4/loans/my-loans.php',
            'permission' => 'loan.request',
        ],
        74 => [
            'title' => 'Loans and cash advances (HR)',
            'keywords' => [
                0 => 'loan',
                1 => 'cash advance',
                2 => 'sss loan',
                3 => 'pag-ibig loan',
                4 => 'amortization',
            ],
            'url' => '/hr4/loans/requests.php',
            'permission' => 'loan.manage',
        ],
        75 => [
            'title' => 'Resignation',
            'keywords' => [
                0 => 'resign',
                1 => 'resignation',
                2 => 'quit',
            ],
            'url' => '/hr2/ess/resign.php',
            'permission' => 'separation.request',
        ],
        76 => [
            'title' => 'My benefits',
            'keywords' => [
                0 => 'benefits',
                1 => 'hmo',
                2 => 'insurance',
            ],
            'url' => '/hr4/benefits/my-benefits.php',
            'permission' => 'benefits.enroll',
        ],
        77 => [
            'title' => '201 file and job history',
            'keywords' => [
                0 => '201',
                1 => 'job history',
                2 => 'transfer',
                3 => 'promotion',
            ],
            'url' => '/shared/employee/job-history.php',
            'permission' => 'employee.status.change',
        ],
        78 => [
            'title' => 'Government IDs',
            'keywords' => [
                0 => 'government id',
                1 => 'sss',
                2 => 'philhealth',
                3 => 'pag-ibig',
                4 => 'tin',
                5 => 'bank',
            ],
            'url' => '/shared/employee/government-ids.php',
            'permission' => 'employee.sensitive.view',
        ],
        79 => [
            'title' => 'Payroll periods',
            'keywords' => [
                0 => 'payroll',
                1 => 'payrun',
                2 => 'compute pay',
            ],
            'url' => '/hr4/payroll/periods.php',
            'permission' => 'payroll.run',
        ],
        80 => [
            'title' => 'Service charge sharing (RA 11360)',
            'keywords' => [
                0 => 'service charge',
                1 => 'ra 11360',
                2 => 'tip',
                3 => 'sc share',
            ],
            'url' => '/hr4/payroll/service-charge.php',
            'permission' => 'payroll.run',
        ],
        81 => [
            'title' => 'Government remittances (SSS R3, PhilHealth RF-1, Pag-IBIG MCRF, BIR 1601-C, alphalist)',
            'keywords' => [
                0 => 'remittance',
                1 => 'r3',
                2 => 'rf-1',
                3 => 'mcrf',
                4 => '1601-c',
                5 => 'alphalist',
                6 => 'contribution report',
            ],
            'url' => '/hr4/payroll/remittances.php',
            'permission' => 'payroll.run',
        ],
        82 => [
            'title' => 'Payroll rates and tax table',
            'keywords' => [
                0 => 'tax',
                1 => 'contribution',
                2 => 'sss rate',
                3 => 'withholding',
            ],
            'url' => '/hr4/payroll/contributions.php',
            'permission' => 'payroll.run',
        ],
        83 => [
            'title' => 'Salary grades',
            'keywords' => [
                0 => 'salary grade',
                1 => 'pay scale',
                2 => 'compensation',
            ],
            'url' => '/hr4/compensation/grades.php',
            'permission' => 'compensation.manage',
        ],
        84 => [
            'title' => 'Salary adjustments',
            'keywords' => [
                0 => 'raise',
                1 => 'increase',
                2 => 'salary adjustment',
            ],
            'url' => '/hr4/compensation/adjustments.php',
            'permission' => 'compensation.manage',
        ],
        85 => [
            'title' => 'Benefit plans',
            'keywords' => [
                0 => 'hmo plan',
                1 => 'benefit plan',
                2 => 'enrollment',
            ],
            'url' => '/hr4/benefits/plans.php',
            'permission' => 'benefits.manage',
        ],
        86 => [
            'title' => 'Digital diagnostic scheduling (check-up requests)',
            'keywords' => [
                0 => 'diagnostic',
                1 => 'check-up',
                2 => 'checkup',
                3 => 'medical exam',
                4 => 'ape',
                5 => 'annual physical',
                6 => 'laboratory',
                7 => 'x-ray',
                8 => 'referral slip',
            ],
            'url' => '/hr4/diagnostics/requests.php',
            'permission' => 'diagnostic.request',
        ],
        87 => [
            'title' => 'New diagnostic scheduling form',
            'keywords' => [
                0 => 'schedule check-up',
                1 => 'book check-up',
                2 => 'scheduling form',
                3 => 'new diagnostic',
            ],
            'url' => '/hr4/diagnostics/new.php',
            'permission' => 'diagnostic.request',
        ],
        88 => [
            'title' => 'Diagnostic clinic setup (branches and packages)',
            'keywords' => [
                0 => 'clinic',
                1 => 'diagnostic center',
                2 => 'clinic branch',
                3 => 'diagnostic package',
            ],
            'url' => '/hr4/diagnostics/setup.php',
            'permission' => 'diagnostic.setup',
        ],
        89 => [
            'title' => 'Diagnostic reports and billing (SOA)',
            'keywords' => [
                0 => 'soa',
                1 => 'statement of account',
                2 => 'clinic billing',
                3 => 'diagnostic billing',
            ],
            'url' => '/hr4/diagnostics/reports.php',
            'permission' => 'diagnostic.bill',
        ],
        90 => [
            'title' => 'Separations and clearance',
            'keywords' => [
                0 => 'separation',
                1 => 'clearance',
                2 => 'final pay',
                3 => 'offboarding',
                4 => 'exit',
            ],
            'url' => '/hr4/separation/requests.php',
            'permission' => 'separation.clearance.sign',
        ],
        91 => [
            'title' => 'HR analytics',
            'keywords' => [
                0 => 'analytics',
                1 => 'turnover',
                2 => 'headcount',
                3 => 'time to hire',
            ],
            'url' => '/hr4/analytics/overview.php',
            'permission' => 'analytics.view',
        ],
        92 => [
            'title' => 'Facilities reservation',
            'keywords' => [
                0 => 'facility',
                1 => 'meeting room',
                2 => 'function hall',
                3 => 'reserve',
                4 => 'training room',
                5 => 'projector',
            ],
            'url' => '/adm/administrative/facilities.php',
            'permission' => 'facility.reserve',
        ],
        93 => [
            'title' => 'Documents and records',
            'keywords' => [
                0 => 'records',
                1 => 'archive',
                2 => 'document management',
                3 => 'file',
                4 => 'permit copy',
            ],
            'url' => '/adm/administrative/records.php',
            'permission' => 'records.view',
        ],
        94 => [
            'title' => 'Legal: contracts, permits and cases',
            'keywords' => [
                0 => 'legal',
                1 => 'contract',
                2 => 'permit',
                3 => 'license',
                4 => 'case',
                5 => 'complaint',
            ],
            'url' => '/adm/administrative/legal.php',
            'permission' => 'legal.view',
        ],
        95 => [
            'title' => 'Visitor management',
            'keywords' => [
                0 => 'visitor',
                1 => 'guest pass',
                2 => 'front desk',
                3 => 'check in visitor',
            ],
            'url' => '/adm/administrative/visitors.php',
            'permission' => 'visitor.register',
        ],
        96 => [
            'title' => 'Purchase requests (PR)',
            'keywords' => [
                0 => 'purchase request',
                1 => 'pr',
                2 => 'buy',
                3 => 'order supplies',
                4 => 'requisition of supplies',
            ],
            'url' => '/log1/logistics/requests.php',
            'permission' => 'purchase.request',
        ],
        97 => [
            'title' => 'Purchase orders and receiving',
            'keywords' => [
                0 => 'purchase order',
                1 => 'po',
                2 => 'quotation',
                3 => 'canvass',
                4 => 'delivery',
                5 => 'receiving',
            ],
            'url' => '/log1/logistics/orders.php',
            'permission' => 'purchase.order',
        ],
        98 => [
            'title' => 'Suppliers',
            'keywords' => [
                0 => 'supplier',
                1 => 'vendor',
                2 => 'accreditation',
                3 => 'blacklist',
            ],
            'url' => '/log1/logistics/suppliers.php',
            'permission' => 'supplier.manage',
        ],
        99 => [
            'title' => 'Inventory and storeroom requests',
            'keywords' => [
                0 => 'inventory',
                1 => 'stock',
                2 => 'storeroom',
                3 => 'warehouse',
                4 => 'issue slip',
                5 => 'reorder',
                6 => 'request items',
                7 => 'supplies',
                8 => 'amenities',
            ],
            'url' => '/log1/logistics/inventory.php',
            'permission' => 'inventory.view',
        ],
        100 => [
            'title' => 'Assets and maintenance',
            'keywords' => [
                0 => 'asset',
                1 => 'equipment',
                2 => 'repair',
                3 => 'maintenance',
                4 => 'work order',
                5 => 'broken',
                6 => 'aircon',
            ],
            'url' => '/log1/logistics/assets.php',
            'permission' => 'maintenance.request',
        ],
        101 => [
            'title' => 'Logistics documents',
            'keywords' => [
                0 => 'document tracking',
                1 => 'delivery receipt',
                2 => 'receiving report',
                3 => 'attachment',
            ],
            'url' => '/log1/logistics/documents.php',
            'permission' => 'logistics.documents.view',
        ],
        102 => [
            'title' => 'Front desk: check-in, folio, check-out',
            'keywords' => [
                0 => 'check in',
                1 => 'check out',
                2 => 'folio',
                3 => 'night audit',
                4 => 'front desk',
                5 => 'in house',
            ],
            'url' => '/core1/hotel/frontdesk.php',
            'permission' => 'frontdesk.manage',
        ],
        103 => [
            'title' => 'Hotel reservations and online booking requests',
            'keywords' => [
                0 => 'reservation',
                1 => 'booking',
                2 => 'availability',
                3 => 'room booking',
                4 => 'deposit',
            ],
            'url' => '/core1/hotel/reservations.php',
            'permission' => 'reservation.manage',
        ],
        104 => [
            'title' => 'Rooms and rates',
            'keywords' => [
                0 => 'room status',
                1 => 'room rate',
                2 => 'room type',
                3 => 'occupancy',
            ],
            'url' => '/core1/hotel/rooms.php',
            'permission' => 'room.view',
        ],
        105 => [
            'title' => 'Housekeeping',
            'keywords' => [
                0 => 'housekeeping',
                1 => 'room cleaning',
                2 => 'dirty room',
                3 => 'out of order',
                4 => 'inspection',
            ],
            'url' => '/core1/hotel/housekeeping.php',
            'permission' => 'housekeeping.view',
        ],
        106 => [
            'title' => 'Lost & Found: report a found item, guest inquiries',
            'keywords' => [
                0 => 'lost and found',
                1 => 'lost item',
                2 => 'found item',
                3 => 'naiwan',
                4 => 'nawala',
                5 => 'left behind',
                6 => 'forgotten item',
                7 => 'claim item',
            ],
            'url' => '/core1/hotel/lost-found.php',
            'permission' => 'lostfound.report',
        ],
        107 => [
            'title' => 'Guest website: hotel details and photos',
            'keywords' => [
                0 => 'website',
                1 => 'landing page',
                2 => 'booking page',
                3 => 'photos',
                4 => 'hotel address',
                5 => 'contact details',
            ],
            'url' => '/core1/hotel/website.php',
            'permission' => 'room.manage',
        ],
        108 => [
            'title' => 'Guests and feedback',
            'keywords' => [
                0 => 'guest',
                1 => 'guest profile',
                2 => 'vip',
                3 => 'blacklist',
                4 => 'feedback',
                5 => 'rating',
            ],
            'url' => '/core1/hotel/guests.php',
            'permission' => 'guest.manage',
        ],
        109 => [
            'title' => 'Restaurant POS',
            'keywords' => [
                0 => 'pos',
                1 => 'order',
                2 => 'bill',
                3 => 'table order',
                4 => 'room service',
                5 => 'charge to room',
            ],
            'url' => '/core2/restaurant/pos.php',
            'permission' => 'pos.use',
        ],
        110 => [
            'title' => 'Kitchen display',
            'keywords' => [
                0 => 'kitchen',
                1 => 'kds',
                2 => 'orders to cook',
            ],
            'url' => '/core2/restaurant/kitchen.php',
            'permission' => 'kitchen.view',
        ],
        111 => [
            'title' => 'QR orders: digital room service and QR table ordering',
            'keywords' => [
                0 => 'qr',
                1 => 'qr code',
                2 => 'qr order',
                3 => 'scan to order',
                4 => 'digital menu',
                5 => 'room service order',
                6 => 'table ordering',
            ],
            'url' => '/core2/restaurant/qr.php',
            'permission' => 'pos.use',
        ],
        112 => [
            'title' => 'Restaurant tables and bookings',
            'keywords' => [
                0 => 'table booking',
                1 => 'table reservation',
                2 => 'tables',
            ],
            'url' => '/core2/restaurant/tables.php',
            'permission' => 'table.manage',
        ],
        113 => [
            'title' => 'Menu and recipes',
            'keywords' => [
                0 => 'menu',
                1 => 'recipe',
                2 => 'food cost',
                3 => 'price',
                4 => 'dish',
            ],
            'url' => '/core2/restaurant/menu.php',
            'permission' => 'menu.manage',
        ],
        114 => [
            'title' => 'Banquets and events',
            'keywords' => [
                0 => 'banquet',
                1 => 'event',
                2 => 'wedding',
                3 => 'debut',
                4 => 'catering',
                5 => 'function',
            ],
            'url' => '/core2/restaurant/banquets.php',
            'permission' => 'banquet.manage',
        ],
        115 => [
            'title' => 'Vehicle trips (request a van or driver)',
            'keywords' => [
                0 => 'vehicle',
                1 => 'van',
                2 => 'driver',
                3 => 'trip',
                4 => 'airport pickup',
                5 => 'transfer',
                6 => 'service vehicle',
            ],
            'url' => '/log2/fleet/trips.php',
            'permission' => 'trip.request',
        ],
        116 => [
            'title' => 'Vehicles and drivers',
            'keywords' => [
                0 => 'fleet',
                1 => 'vehicle',
                2 => 'plate',
                3 => 'registration',
                4 => 'insurance',
                5 => 'license',
            ],
            'url' => '/log2/fleet/vehicles.php',
            'permission' => 'vehicle.manage',
        ],
        117 => [
            'title' => 'Fuel and transport costs',
            'keywords' => [
                0 => 'fuel',
                1 => 'gas',
                2 => 'diesel',
                3 => 'transport cost',
                4 => 'mileage',
            ],
            'url' => '/log2/fleet/costs.php',
            'permission' => 'fuel.manage',
        ],
        118 => [
            'title' => 'Payments to release (disbursement)',
            'keywords' => [
                0 => 'payment',
                1 => 'disbursement',
                2 => 'voucher',
                3 => 'release payroll',
                4 => 'pay claim',
                5 => 'final pay',
            ],
            'url' => '/fin/financials/payables.php',
            'permission' => 'disbursement.release',
        ],
        119 => [
            'title' => 'Supplier bills (accounts payable)',
            'keywords' => [
                0 => 'bill',
                1 => 'supplier invoice',
                2 => 'accounts payable',
                3 => '3-way match',
            ],
            'url' => '/fin/financials/payables.php',
            'permission' => 'payables.manage',
        ],
        120 => [
            'title' => 'Receivables and collections',
            'keywords' => [
                0 => 'receivable',
                1 => 'invoice',
                2 => 'collection',
                3 => 'official receipt',
                4 => 'city ledger',
                5 => 'deposit',
            ],
            'url' => '/fin/financials/receivables.php',
            'permission' => 'receivables.manage',
        ],
        121 => [
            'title' => 'General ledger and chart of accounts',
            'keywords' => [
                0 => 'ledger',
                1 => 'journal entry',
                2 => 'chart of accounts',
                3 => 'gl',
            ],
            'url' => '/fin/financials/ledger.php',
            'permission' => 'ledger.view',
        ],
        122 => [
            'title' => 'Budgets',
            'keywords' => [
                0 => 'budget',
                1 => 'over budget',
                2 => 'budget left',
            ],
            'url' => '/fin/financials/budgets.php',
            'permission' => 'budget.view',
        ],
        123 => [
            'title' => 'Financial reports',
            'keywords' => [
                0 => 'income statement',
                1 => 'balance sheet',
                2 => 'trial balance',
                3 => 'aging',
                4 => 'vat',
                5 => '2307',
            ],
            'url' => '/fin/financials/reports.php',
            'permission' => 'fin.reports.view',
        ],
        124 => [
            'title' => 'Roles and permissions',
            'keywords' => [
                0 => 'rbac',
                1 => 'role',
                2 => 'permission',
                3 => 'access',
            ],
            'url' => '/shared/rbac/assignments.php',
            'permission' => 'role.assign',
        ],
        125 => [
            'title' => 'Audit trail (user activity log)',
            'keywords' => [
                0 => 'audit',
                1 => 'audit trail',
                2 => 'activity log',
                3 => 'who approved',
                4 => 'who deleted',
                5 => 'user actions',
                6 => 'history',
            ],
            'url' => '/shared/rbac/audit-trail.php',
            'permission' => 'audit.view',
        ],
    ];

    public function __construct(private Access $access, private PageAccess $pages) {}

    /** @return list<array{title: string, url: string}> */
    public function search(User $user, string $q): array
    {
        $q = mb_strtolower(trim($q));
        if ($q === '') {
            return [];
        }
        $results = [];
        $seen = [];
        foreach (self::PAGES as $page) {
            $match = str_contains(mb_strtolower($page['title']), $q) || array_filter($page['keywords'], static fn (string $k): bool => str_contains($k, $q));
            // Two entries can open the same page (Assign Shift, My Shift): show it once.
            if ($match && ! isset($seen[$page['url']]) && $this->allows($user, $page)) {
                $seen[$page['url']] = true;
                $results[] = ['title' => $page['title'], 'url' => $page['url']];
            }
        }

        return $results;
    }

    private function allows(User $user, array $page): bool
    {
        if (isset($page['permission'])) {
            return $this->access->can($user, (string) $page['permission']);
        }
        if (isset($page['access'])) {
            return $this->pages->ruleAllows($user, $page['access']);
        }

        return $this->pages->allowed($user, (string) strtok((string) $page['url'], '?'));
    }
}
