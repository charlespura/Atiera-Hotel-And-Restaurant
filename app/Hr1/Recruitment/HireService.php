<?php

namespace App\Hr1\Recruitment;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\FieldCrypto;
use App\Support\Mail\SendGuestEmail;
use App\Support\Mail\StaffNote;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Converts an accepted applicant into a complete employee record in one transaction. */
final class HireService
{
    public const REQUIRED_DOCUMENTS = [
        'NBI' => 'NBI clearance',
        'SSS' => 'SSS number / E-1 form',
        'PhilHealth' => 'PhilHealth number / MDR',
        'PagIBIG' => 'Pag-IBIG MID number',
        'TIN' => 'TIN (BIR Form 1902 or ID)',
        'BirthCertificate' => 'PSA birth certificate',
        'Medical' => 'Medical certificate',
        'Photo' => '2x2 ID photo',
    ];

    private const GOVERNMENT_IDS = [
        'SSS' => 'sss_no',
        'PhilHealth' => 'philhealth_no',
        'PagIBIG' => 'pagibig_no',
        'TIN' => 'tin',
    ];

    public function __construct(
        private FieldCrypto $crypto,
        private AuditTrail $audit,
        private Notifier $notifier,
    ) {}

    /** @return array{found: bool, already_hired: bool, offer_accepted: bool, stage_open: bool, missing_requirements: list<string>, ready: bool} */
    public function readiness(string $applicationId): array
    {
        $application = LaravelDB::table('applications')
            ->select(['employee_id', 'stage'])
            ->where('application_id', $applicationId)
            ->first();
        if (! $application) {
            return [
                'found' => false,
                'already_hired' => false,
                'offer_accepted' => false,
                'stage_open' => false,
                'missing_requirements' => array_values(self::REQUIRED_DOCUMENTS),
                'ready' => false,
            ];
        }

        $accepted = LaravelDB::table('job_offers')
            ->where('application_id', $applicationId)
            ->where('status', 'Accepted')
            ->exists();
        $documents = LaravelDB::table('applicant_documents')
            ->where('application_id', $applicationId)
            ->get(['doc_type', 'status'])
            ->keyBy('doc_type');
        $missing = [];
        foreach (self::REQUIRED_DOCUMENTS as $type => $label) {
            if (! in_array((string) ($documents->get($type)->status ?? 'Pending'), ['Verified', 'Waived'], true)) {
                $missing[] = $label;
            }
        }
        $alreadyHired = ! empty($application->employee_id);
        $stageOpen = in_array((string) $application->stage, ApplicationService::OPEN_STAGES, true);

        return [
            'found' => true,
            'already_hired' => $alreadyHired,
            'offer_accepted' => $accepted,
            'stage_open' => $stageOpen,
            'missing_requirements' => $missing,
            'ready' => ! $alreadyHired && $stageOpen && $accepted && $missing === [],
        ];
    }

    /**
     * @return array{employee_id: string, user_id: ?string, employee_code: string, reset_url: ?string, already: bool}
     */
    public function hire(string $applicationId, User $actor): array
    {
        $result = LaravelDB::transaction(function () use ($applicationId, $actor): array {
            $locked = LaravelDB::table('applications')
                ->where('application_id', $applicationId)
                ->lockForUpdate()
                ->first(['application_id']);
            if (! $locked) {
                throw new RuleViolation(__('Application not found.'));
            }

            $application = Db::one(
                'SELECT a.*, ap.first_name, ap.middle_name, ap.last_name, ap.email, ap.phone, ap.dob, ap.gender,
                        jp.requisition_id, jr.department_id, jr.slots
                   FROM applications a
                   JOIN applicants ap ON ap.applicant_id = a.applicant_id
                   JOIN job_postings jp ON jp.posting_id = a.posting_id
                   JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
                  WHERE a.application_id = ?',
                [$applicationId],
            );
            if (! $application) {
                throw new RuleViolation(__('Application not found.'));
            }

            if (! empty($application['employee_id'])) {
                $existing = LaravelDB::table('employees')
                    ->where('employee_id', $application['employee_id'])
                    ->first(['user_id', 'employee_code']);

                return [
                    'employee_id' => (string) $application['employee_id'],
                    'user_id' => $existing?->user_id ? (string) $existing->user_id : null,
                    'employee_code' => (string) ($existing->employee_code ?? ''),
                    'reset_url' => null,
                    'already' => true,
                    'email' => (string) ($application['email'] ?? ''),
                    'name' => trim($application['first_name'].' '.$application['last_name']),
                    'department_id' => (string) $application['department_id'],
                ];
            }

            if (! in_array($application['stage'], ApplicationService::OPEN_STAGES, true)) {
                throw new RuleViolation(__('This application is closed (:value1).', ['value1' => $application['stage']]));
            }

            $offer = Db::one(
                "SELECT * FROM job_offers
                  WHERE application_id = ? AND status = 'Accepted'
                  ORDER BY created_at DESC LIMIT 1",
                [$applicationId],
            );
            if (! $offer) {
                throw new RuleViolation(__('The applicant has not accepted a job offer yet.'));
            }

            $documents = LaravelDB::table('applicant_documents')
                ->where('application_id', $applicationId)
                ->get()
                ->keyBy('doc_type');
            $missing = [];
            foreach (self::REQUIRED_DOCUMENTS as $type => $label) {
                if (! in_array((string) ($documents->get($type)->status ?? 'Pending'), ['Verified', 'Waived'], true)) {
                    $missing[] = $label;
                }
            }
            if ($missing !== []) {
                throw new RuleViolation(__('Requirements not complete: :value1. Verify or waive each one first.', ['value1' => implode(', ', $missing)]));
            }

            $email = trim((string) ($application['email'] ?? ''));
            if ($email === '') {
                throw new RuleViolation(__('The applicant needs an email address before hiring.'));
            }
            if (LaravelDB::table('users')->where('email', $email)->exists()) {
                throw new RuleViolation(__('A staff account with the email :value1 already exists.', ['value1' => $email]));
            }

            $employeeId = (string) Str::uuid();
            $userId = (string) Str::uuid();
            $employeeCode = $this->nextEmployeeCode();
            $username = $this->availableUsername($application['first_name'], $application['last_name']);
            $now = now();
            $actorId = (string) $actor->user_id;

            LaravelDB::table('users')->insert([
                'user_id' => $userId,
                'username' => $username,
                'email' => $email,
                'password_hash' => Hash::make(bin2hex(random_bytes(24))),
                'is_active' => 1,
                'is_verified' => 1,
                'created_at' => $now,
                'created_by' => $actorId,
            ]);
            LaravelDB::table('user_profiles')->insert([
                'user_id' => $userId,
                'first_name' => $application['first_name'],
                'last_name' => $application['last_name'],
                'phone' => $application['phone'],
            ]);

            $employeeRoleId = LaravelDB::table('roles')->where('name', 'Employee')->value('role_id');
            if ($employeeRoleId !== null) {
                LaravelDB::table('user_roles')->insertOrIgnore([
                    'user_id' => $userId,
                    'role_id' => $employeeRoleId,
                    'assigned_by' => $actorId,
                ]);
            }

            LaravelDB::table('employees')->insert([
                'employee_id' => $employeeId,
                'employee_code' => $employeeCode,
                'first_name' => $application['first_name'],
                'middle_name' => $application['middle_name'],
                'last_name' => $application['last_name'],
                'dob' => $application['dob'],
                'gender' => in_array($application['gender'], ['Male', 'Female'], true) ? $application['gender'] : null,
                'personal_email' => $email,
                'phone' => $application['phone'],
                'hire_date' => $offer['start_date'],
                'department_id' => $application['department_id'],
                'position_id' => $offer['position_id'],
                'contract_type_id' => $offer['contract_type_id'],
                'status' => 1,
                'salary_currency' => 'PHP',
                'salary_amount' => (float) $offer['salary_amount'],
                'user_id' => $userId,
            ]);

            $governmentIds = array_fill_keys(array_values(self::GOVERNMENT_IDS), null);
            foreach (self::GOVERNMENT_IDS as $type => $column) {
                $plain = $this->crypto->decrypt($documents->get($type)->id_number ?? null);
                $governmentIds[$column] = $this->crypto->encrypt($plain);
            }
            LaravelDB::table('employee_government_ids')->insert(['employee_id' => $employeeId] + $governmentIds);

            $resumePath = trim((string) ($application['resume_path'] ?? ''));
            if ($resumePath !== '') {
                LaravelDB::table('employee_documents')->insert([
                    'doc_id' => (string) Str::uuid(),
                    'employee_id' => $employeeId,
                    'doc_type' => 'Resume',
                    'doc_name' => 'Resume ('.$application['reference_no'].')',
                    'file_reference' => 'private:'.$resumePath,
                    'uploaded_at' => $now,
                ]);
            }
            foreach ($documents as $type => $document) {
                if ($document->status === 'Verified' && ! empty($document->file_path)) {
                    LaravelDB::table('employee_documents')->insert([
                        'doc_id' => (string) Str::uuid(),
                        'employee_id' => $employeeId,
                        'doc_type' => (string) $type,
                        'doc_name' => self::REQUIRED_DOCUMENTS[$type] ?? (string) $type,
                        'file_reference' => 'private:'.$document->file_path,
                        'uploaded_at' => $now,
                    ]);
                }
            }

            $gender = (string) ($application['gender'] ?? '');
            $leaveTypes = LaravelDB::table('leave_types')
                ->where('balance_rule', 'yearly')
                ->where('min_service_months', 0)
                ->where(function ($query) use ($gender): void {
                    $query->where('gender', 'Both')->orWhere('gender', $gender);
                })
                ->get(['leave_type_id', 'max_days_per_year']);
            foreach ($leaveTypes as $leaveType) {
                LaravelDB::table('employee_leave_balance')->insertOrIgnore([
                    'employee_id' => $employeeId,
                    'leave_type_id' => $leaveType->leave_type_id,
                    'year' => (int) $now->format('Y'),
                    'total_days' => (float) ($leaveType->max_days_per_year ?? 0),
                    'used_days' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $templates = LaravelDB::table('onboarding_templates')
                ->where('is_active', 1)
                ->where(function ($query) use ($application): void {
                    $query->where('department_id', '')->orWhere('department_id', $application['department_id']);
                })
                ->orderBy('sort_order')
                ->get();
            foreach ($templates as $template) {
                LaravelDB::table('onboarding_tasks')->insert([
                    'task_id' => (string) Str::uuid(),
                    'employee_id' => $employeeId,
                    'template_id' => $template->template_id,
                    'title' => $template->title,
                    'owner_area' => $template->owner_area,
                    'action_url' => $template->action_url,
                    'due_date' => $template->days_after_hire === null
                        ? $offer['start_date']
                        : Carbon::parse($offer['start_date'])->addDays((int) $template->days_after_hire)->toDateString(),
                ]);
            }

            $mandatoryCourses = LaravelDB::table('courses')
                ->where('is_mandatory', 1)
                ->where('status', 'Published')
                ->get(['course_id']);
            foreach ($mandatoryCourses as $course) {
                LaravelDB::table('course_enrollments')->insertOrIgnore([
                    'enrollment_id' => (string) Str::uuid(),
                    'course_id' => $course->course_id,
                    'employee_id' => $employeeId,
                    'status' => 'Enrolled',
                    'enrolled_at' => $now,
                ]);
            }

            $isProbationary = LaravelDB::table('contract_types')
                ->where('contract_type_id', $offer['contract_type_id'])
                ->value('is_probationary');
            if ((bool) $isProbationary) {
                foreach ([3, 5] as $month) {
                    LaravelDB::table('probation_reviews')->insert([
                        'review_id' => (string) Str::uuid(),
                        'employee_id' => $employeeId,
                        'review_month' => $month,
                        'due_date' => Carbon::parse($offer['start_date'])->addMonthsNoOverflow($month)->toDateString(),
                    ]);
                }
            }

            LaravelDB::table('employee_job_history')->insert([
                'history_id' => (string) Str::uuid(),
                'employee_id' => $employeeId,
                'change_type' => 'Hire',
                'to_department_id' => $application['department_id'],
                'to_position_id' => $offer['position_id'],
                'to_salary' => (float) $offer['salary_amount'],
                'effective_date' => $offer['start_date'],
                'remarks' => 'Hired from '.$application['reference_no'],
                'changed_by' => $actorId,
            ]);

            LaravelDB::table('applications')
                ->where('application_id', $applicationId)
                ->update(['stage' => 'Hired', 'employee_id' => $employeeId]);
            LaravelDB::table('application_stage_history')->insert([
                'id' => (string) Str::uuid(),
                'application_id' => $applicationId,
                'from_stage' => $application['stage'],
                'to_stage' => 'Hired',
                'note' => 'Employee '.$employeeCode.' created',
                'changed_by' => $actorId,
                'changed_at' => $now,
            ]);

            $hired = LaravelDB::table('applications as a')
                ->join('job_postings as p', 'p.posting_id', '=', 'a.posting_id')
                ->where('p.requisition_id', $application['requisition_id'])
                ->where('a.stage', 'Hired')
                ->count();
            if ($hired >= (int) $application['slots']) {
                LaravelDB::table('job_postings')
                    ->where('requisition_id', $application['requisition_id'])
                    ->whereIn('status', ['Published', 'Closed', 'Draft'])
                    ->update(['status' => 'Filled']);
            }

            $token = bin2hex(random_bytes(32));
            LaravelDB::table('password_resets')->insert([
                'user_id' => $userId,
                'token' => hash('sha256', $token),
                'expires_at' => $now->copy()->addDays(3),
            ]);

            return [
                'employee_id' => $employeeId,
                'user_id' => $userId,
                'employee_code' => $employeeCode,
                'reset_url' => url('/shared/user/reset-password.php?token='.rawurlencode($token)),
                'already' => false,
                'email' => $email,
                'name' => trim($application['first_name'].' '.$application['last_name']),
                'department_id' => (string) $application['department_id'],
            ];
        });

        if (! $result['already']) {
            $this->audit->log('hr1.hire', [
                'application_id' => $applicationId,
                'employee_id' => $result['employee_id'],
                'employee_code' => $result['employee_code'],
            ]);
            $this->notifier->permission(
                'schedule.manage',
                $result['department_id'],
                'employees',
                $result['employee_id'],
                'New hire ready for HR3 setup',
                $result['name'].' ('.$result['employee_code'].') was hired. Enroll their face for the time clock and assign a first shift.',
            );
            $this->notifyOnboardingTasks($result['employee_id'], $result['department_id'], $result['name']);
            $this->sendWelcomeEmail($result);
        }

        return [
            'employee_id' => $result['employee_id'],
            'user_id' => $result['user_id'],
            'employee_code' => $result['employee_code'],
            'reset_url' => $result['reset_url'],
            'already' => $result['already'],
        ];
    }

    private function nextEmployeeCode(): string
    {
        $year = now()->format('Y');
        $number = (int) LaravelDB::table('employees')
            ->where('employee_code', 'like', 'EMP'.$year.'%')
            ->count();

        do {
            $number++;
            $code = sprintf('EMP%s%03d', $year, $number);
        } while (LaravelDB::table('employees')->where('employee_code', $code)->exists());

        return $code;
    }

    private function availableUsername(string $firstName, string $lastName): string
    {
        $base = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $firstName.'.'.$lastName)) ?: 'employee';
        $username = $base;
        for ($number = 2; LaravelDB::table('users')->where('username', $username)->exists(); $number++) {
            $username = $base.$number;
        }

        return $username;
    }

    private function notifyOnboardingTasks(string $employeeId, string $departmentId, string $employeeName): void
    {
        $owners = [
            'HR1' => ['recruitment.hire', []],
            'HR2' => ['learning.course.manage', []],
            'HR3' => ['schedule.manage', []],
            'HR4' => ['payroll.run', []],
            'IT' => ['user.manage', []],
            'Department' => ['onboarding.task.complete', ['scope' => 'department']],
        ];
        $tasksByArea = [];
        foreach (LaravelDB::table('onboarding_tasks')
            ->where('employee_id', $employeeId)
            ->whereNull('completed_at')
            ->orderBy('due_date')
            ->orderBy('title')
            ->get(['title', 'owner_area', 'due_date']) as $task) {
            if ($task->owner_area === 'HR3') {
                continue;
            }
            $label = (string) $task->title;
            if ($task->due_date) {
                $label .= ' (due '.Carbon::parse($task->due_date)->format('M j').')';
            }
            $tasksByArea[$task->owner_area][] = $label;
        }

        foreach ($tasksByArea as $area => $labels) {
            [$permission, $options] = $owners[$area] ?? ['onboarding.task.complete', ['scope' => 'department']];
            $shown = array_slice($labels, 0, 3);
            $more = count($labels) - count($shown);
            $list = implode(', ', $shown);
            if ($more > 0) {
                $list .= ' and '.$more.' more';
            } elseif (count($shown) > 1) {
                $last = array_pop($shown);
                $list = implode(', ', $shown).' and '.$last;
            }
            $department = LaravelDB::table('departments')->where('department_id', $departmentId)->value('name');
            $who = $employeeName.($department ? ' ('.$department.')' : '');
            $this->notifier->permission(
                $permission,
                $departmentId,
                'onboarding_tasks',
                $employeeId,
                count($labels).(count($labels) === 1 ? ' new onboarding task' : ' new onboarding tasks'),
                'Onboarding for '.$who.': '.$list.'.',
                $options,
            );
        }
    }

    /** @param array<string, mixed> $hired */
    private function sendWelcomeEmail(array $hired): void
    {
        $body = '<p>Welcome to the team! Set your password to sign in to the ATIERA staff portal. '
            .'The link expires in 3 days.</p><p><a href="'.e($hired['reset_url']).'">Set my password</a></p>';
        SendGuestEmail::later(
            (string) $hired['email'],
            'Welcome to ATIERA: set your password',
            $body,
            new StaffNote('recruitment.hire', (string) $hired['department_id'], 'employees', (string) $hired['employee_id'], 'Welcome email not sent',
                'The email with the link to set a password could not be sent to '.$hired['name'].' ('.$hired['email'].'). Ask an administrator to use Resend invite in User accounts.'),
            'Welcome to the team! Set your password here: '.$hired['reset_url'].'. The link expires in 3 days.',
        );
    }
}
