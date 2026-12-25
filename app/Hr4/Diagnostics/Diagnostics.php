<?php

namespace App\Hr4\Diagnostics;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Db;
use App\Support\Notifications\Notifier;
use App\Support\Target;
use DateTime;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Throwable;

/**
 * HR4 Diagnostic Scheduling rules (legacy app/Hr4/Diagnostics/diagnostics.php): annual physical exam / executive
 * check-up requests.
 *
 *   1 Submitted            the employee files the request                                         → For Approval
 *   2 Approved & Referred  HR approves; the referral slip PDF is made and emailed to the clinic  → Approved - Pending Confirmation
 *                          (HR may instead return it with remarks → Returned; the employee edits and resubmits, or cancels)
 *   3 Endorsed             the clinic confirms (or HR reschedules / moves it to another clinic)   → Confirmed / Endorsed
 *   4 Check-up Completed   the employee enters the check-up date and uploads the routing slip     → Completed
 *   5 HR Billed            HR encodes the clinic's statement of account (SOA)                     → Billed / Closed
 *
 * Tables: diag_branches, diag_packages, diag_requests, diag_request_events; settings in erp_settings (diag_*).
 */
final class Diagnostics
{
    public const FOR_APPROVAL = 'For Approval';

    public const PENDING = 'Approved - Pending Confirmation';

    public const ENDORSED = 'Confirmed / Endorsed';

    public const COMPLETED = 'Completed';

    public const BILLED = 'Billed / Closed';

    public const RETURNED = 'Returned';

    public const CANCELLED = 'Cancelled';

    /** Statuses in process order (the status filter lists them like this). */
    public const STATUSES = [self::FOR_APPROVAL, self::PENDING, self::ENDORSED, self::COMPLETED, self::BILLED, self::RETURNED, self::CANCELLED];

    /** Requests still in progress: an employee may have only one of these at a time. */
    public const OPEN_STATUSES = [self::FOR_APPROVAL, self::PENDING, self::ENDORSED, self::RETURNED];

    /** The progress tracker on the request page. */
    public const STEPS = ['Submitted', 'Approved & Referred', 'Endorsed', 'Check-up Completed', 'HR Billed'];

    /** Routing slips: the clinic's signed form, usually a scan or a phone photo. */
    public const ROUTING_TYPES = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];

    private const REQUEST_SELECT = 'SELECT r.*, b.code AS branch_code, b.name AS branch_name, b.email AS branch_email, b.address AS branch_address,
            b.contact_no AS branch_contact, p.code AS package_code, p.name AS package_name, p.tests AS package_tests,
            e.user_id, d.code AS department_code
       FROM diag_requests r
       JOIN diag_branches b ON b.branch_id = r.branch_id
       JOIN employees e ON e.employee_id = r.employee_id
       LEFT JOIN diag_packages p ON p.package_id = r.package_id
       LEFT JOIN departments d ON d.department_id = r.department_id';

    /** @var list<array{text: string, url: string}> emails that were not sent, with the slip to open instead */
    private array $notices = [];

    public function __construct(private Access $access, private Notifier $notifier) {}

    /** Which tracker step a status has reached (1–5). Returned and Cancelled stay on step 1. */
    public static function step(string $status): int
    {
        return match ($status) {
            self::PENDING => 2,
            self::ENDORSED => 3,
            self::COMPLETED => 4,
            self::BILLED => 5,
            default => 1,
        };
    }

    /** What a status means, in one line (shown under the status filter). */
    public static function statusHelp(string $status): string
    {
        return match ($status) {
            self::FOR_APPROVAL => 'Waiting for HR to review it.',
            self::PENDING => 'Approved; the referral slip was sent and the clinic has not confirmed yet.',
            self::ENDORSED => 'The clinic confirmed the schedule. The employee goes for the check-up.',
            self::COMPLETED => 'Check-up done and routing slip uploaded. Waiting for the clinic\'s billing.',
            self::BILLED => 'HR encoded the clinic\'s statement of account. Closed.',
            self::RETURNED => 'Sent back to the employee with remarks or a new proposed date.',
            self::CANCELLED => 'The employee cancelled a returned request.',
            default => '',
        };
    }

    /* Settings (erp_settings, keys diag_*) */

    public function setting(string $key, string $default = ''): string
    {
        $value = Db::val('SELECT value FROM erp_settings WHERE setting_key = ?', ['diag_'.$key]);

        return $value === null ? $default : (string) $value;
    }

    public function saveSetting(string $key, string $value, string $description = ''): void
    {
        \Illuminate\Support\Facades\DB::table('erp_settings')->upsert(
            [['setting_key' => 'diag_'.$key, 'value' => mb_substr($value, 0, 255), 'description' => $description]],
            ['setting_key'],
            ['value'],
        );
    }

    /**
     * Valid addresses from a comma- or semicolon-separated list.
     *
     * @return list<string>
     */
    public static function emailList(string $value): array
    {
        $emails = [];
        foreach (preg_split('/[,;\s]+/', $value) ?: [] as $email) {
            $email = strtolower(trim($email));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $emails[$email] = $email;
            }
        }

        return array_values($emails);
    }

    /* Rules: Ref #, patient details, package and signatory */

    /**
     * Ref #: DS + YYMMDD + department code + 7-digit running number, e.g. DS261129HR0000001.
     * The department code is the last part of the department's code ("DEMO-FRO" → "FRO"), letters and digits only.
     */
    public static function refNo(int $seq, ?string $departmentCode, ?string $date = null): string
    {
        $parts = explode('-', strtoupper((string) $departmentCode));
        $code = substr((string) preg_replace('/[^A-Z0-9]/', '', (string) end($parts)), 0, 5);

        return 'DS'.date('ymd', $date ? (int) strtotime($date) : time()).($code !== '' ? $code : 'GEN').str_pad((string) $seq, 7, '0', STR_PAD_LEFT);
    }

    /**
     * "Dela Cruz, Juan A." (last name, first name, middle initial).
     *
     * @param array<string, mixed> $employee
     */
    public static function patientName(array $employee): string
    {
        $middle = trim((string) ($employee['middle_name'] ?? ''));

        return trim((string) $employee['last_name']).', '.trim((string) $employee['first_name'])
            .($middle !== '' ? ' '.mb_strtoupper(mb_substr($middle, 0, 1)).'.' : '');
    }

    /** Whole years between the date of birth and $on (today by default). */
    public static function age(?string $dob, ?string $on = null): ?int
    {
        if (! $dob || str_starts_with($dob, '0000')) {
            return null;
        }
        try {
            $age = (new DateTime($dob))->diff(new DateTime($on ?? 'today'))->y;
        } catch (Exception) {
            return null;
        }

        return $age > 0 && $age < 120 ? $age : null;
    }

    /**
     * Package tier from the position: salary grade SG-4 and up or a manager title → Manager, SG-3 or a supervisor
     * title → Supervisor, everyone else Staff; the higher of the two wins.
     */
    public static function tier(?string $grade, ?string $title): string
    {
        $rank = 0;
        if (preg_match('/(\d+)/', (string) $grade, $match)) {
            $number = (int) $match[1];
            $rank = $number >= 4 ? 2 : ($number === 3 ? 1 : 0);
        }
        $title = (string) $title;
        if (preg_match('/\b(manager|director|head|chief|president|executive|general manager)\b/i', $title)) {
            $rank = max($rank, 2);
        } elseif (preg_match('/\b(supervisor|sous chef|captain|team leader|lead)\b/i', $title)) {
            $rank = max($rank, 1);
        }

        return ['Staff', 'Supervisor', 'Manager'][$rank];
    }

    /**
     * Active package for a tier (falls back to the Staff package, then any active one).
     *
     * @return array<string, mixed>|null
     */
    public function packageForTier(string $tier): ?array
    {
        return Db::one("SELECT * FROM diag_packages WHERE is_active = 1 ORDER BY tier = ? DESC, tier = 'Staff' DESC, code LIMIT 1", [$tier]);
    }

    /** @return list<array<string, mixed>> */
    public function packages(bool $activeOnly = true): array
    {
        return Db::all('SELECT * FROM diag_packages'.($activeOnly ? ' WHERE is_active = 1' : '').' ORDER BY code');
    }

    /**
     * Tests of a package, one per line.
     *
     * @return list<string>
     */
    public static function tests(?string $tests): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $tests) ?: [])));
    }

    /**
     * hr_employee(): the employee with department, position and account email.
     *
     * @return array<string, mixed>|null
     */
    public function employee(?string $employeeId): ?array
    {
        return $employeeId ? Db::one(
            "SELECT e.*, CONCAT(e.first_name, ' ', e.last_name) AS full_name, d.name AS department_name,
                    p.title AS position_title, p.grade AS position_grade, u.email AS user_email
               FROM employees e
               LEFT JOIN departments d ON d.department_id = e.department_id
               LEFT JOIN positions p ON p.position_id = e.position_id
               LEFT JOIN users u ON u.user_id = e.user_id
              WHERE e.employee_id = ?",
            [$employeeId],
        ) : null;
    }

    /**
     * Everything the scheduling form fills in from the employee profile, plus what is missing; null without an employee record.
     *
     * @return array<string, mixed>|null
     */
    public function profile(?string $employeeId): ?array
    {
        $employee = $this->employee($employeeId);
        if (! $employee) {
            return null;
        }
        $department = $employee['department_id'] ? Db::one('SELECT code, name FROM departments WHERE department_id = ?', [$employee['department_id']]) : null;
        $profile = [
            'employee_id' => $employee['employee_id'],
            'user_id' => $employee['user_id'],
            'department_id' => $employee['department_id'],
            'department_code' => $department['code'] ?? null,
            'patient_name' => self::patientName($employee),
            'age' => self::age($employee['dob'] ?? null),
            'gender' => (string) ($employee['gender'] ?? ''),
            'position_title' => (string) ($employee['position_title'] ?? ''),
            'position_grade' => (string) ($employee['position_grade'] ?? ''),
            'cost_center' => (string) ($department['name'] ?? ''),
            'mobile' => (string) ($employee['phone'] ?? ''),
            'email' => (string) (($employee['user_email'] ?? '') ?: ($employee['personal_email'] ?? '')),
        ];
        $profile['tier'] = self::tier($profile['position_grade'], $profile['position_title']);
        $missing = [];
        foreach (['age' => 'date of birth', 'gender' => 'gender', 'position_title' => 'position', 'cost_center' => 'department'] as $field => $label) {
            if ($profile[$field] === null || $profile[$field] === '') {
                $missing[] = $label;
            }
        }
        $profile['missing'] = $missing;

        return $profile;
    }

    /**
     * Who signs the referral slip: the HR Manager set in Setup, or the alternate (General Manager) when the HR Manager is the patient.
     *
     * @param array<string, mixed> $request
     * @return array<string, bool|string>
     */
    public function signatory(array $request): array
    {
        $signatoryId = $this->setting('signatory_employee');
        $employee = $signatoryId !== '' ? $this->employee($signatoryId) : null;
        if ($employee && $employee['employee_id'] !== $request['employee_id']) {
            return [
                'name' => trim($employee['first_name'].' '.$employee['last_name']),
                'title' => (string) ($employee['position_title'] ?: 'HR Manager'),
                'signature' => $this->setting('signatory_signature'),
                'alternate' => false,
            ];
        }

        return [
            'name' => $this->setting('alt_signatory_name', 'General Manager'),
            'title' => $this->setting('alt_signatory_title', 'General Manager'),
            'signature' => $this->setting('alt_signature'),
            'alternate' => (bool) $employee,
        ];
    }

    /* Reading requests and access */

    /** @return array<string, mixed>|null */
    public function request(?string $requestId): ?array
    {
        return $requestId ? Db::one(self::REQUEST_SELECT.' WHERE r.request_id = ?', [$requestId]) : null;
    }

    /** @return array<string, mixed>|null */
    public function requestByRef(string $ref): ?array
    {
        return Db::one(self::REQUEST_SELECT.' WHERE r.ref_no = ?', [strtoupper($ref)]);
    }

    /**
     * The employee's own request, or one their approver / billing permission covers.
     *
     * @param array<string, mixed> $request
     */
    public function canView(User $user, array $request): bool
    {
        $target = Target::of($request);

        return ($this->isMine($user, $request) && $this->access->can($user, 'diagnostic.request'))
            || $this->access->can($user, 'diagnostic.approve', $target) || $this->access->can($user, 'diagnostic.bill', $target);
    }

    /** @param array<string, mixed> $request */
    public function isMine(User $user, array $request): bool
    {
        $employeeId = $this->access->for($user)['employee_id'] ?? null;

        return ! empty($employeeId) && $request['employee_id'] === $employeeId;
    }

    /**
     * SQL condition for the requests list: own requests plus what the approve / bill scopes cover. Alias r.
     *
     * @return array{string, list<mixed>}
     */
    public function listScope(User $user): array
    {
        $conditions = ['r.employee_id = ?'];
        $params = [$this->access->for($user)['employee_id'] ?? ''];
        foreach (['diagnostic.approve', 'diagnostic.bill'] as $permission) {
            if ($this->access->can($user, $permission)) {
                [$where, $more] = $this->access->scopeWhere($user, $permission, 'r');
                $conditions[] = $where;
                array_push($params, ...$more);
            }
        }

        return ['('.implode(' OR ', $conditions).')', $params];
    }

    /** @return list<array<string, mixed>> */
    public function events(string $requestId): array
    {
        return Db::all("SELECT ev.*, COALESCE(NULLIF(TRIM(CONCAT(e.first_name, ' ', e.last_name)), ''), u.username) AS actor
                          FROM diag_request_events ev
                          LEFT JOIN employees e ON e.user_id = ev.actor_id
                          LEFT JOIN users u ON u.user_id = ev.actor_id
                         WHERE ev.request_id = ? ORDER BY ev.created_at, ev.event_id", [$requestId]);
    }

    /** One history line, and the "Latest remarks / audit note" when $latest is true. */
    public function log(string $requestId, string $action, ?string $note, bool $latest = true): void
    {
        $note = $note !== null ? mb_substr($note, 0, 500) : null;
        Db::exec(
            'INSERT INTO diag_request_events (event_id, request_id, action, note, actor_id) VALUES (?, ?, ?, ?, ?)',
            [(string) Str::uuid(), $requestId, $action, $note, Auth::id()],
        );
        if ($latest && $note !== null && $note !== '') {
            Db::exec('UPDATE diag_requests SET latest_note = ? WHERE request_id = ?', [$note, $requestId]);
        }
    }

    /**
     * Bell (and email, per the person's preferences) message to the employee who filed the request.
     *
     * @param array<string, mixed> $request
     */
    public function notifyPatient(array $request, string $title, string $message, bool $needsAction = false): void
    {
        if (! empty($request['user_id'])) {
            $this->notifier->user('employee', $request['user_id'], null, 'diag_requests', $request['request_id'], $title, $message, true, $needsAction);
        }
    }

    /**
     * Link to a stored file of a request (referral slip or routing slip), checked by the file endpoint.
     *
     * @param array<string, mixed> $request
     */
    public static function fileUrl(array $request, string $which): string
    {
        return '/hr4/diagnostics/file?'.http_build_query(['id' => $request['request_id'], 'f' => $which]);
    }

    /* Private files */

    public function privatePath(string $relative): string
    {
        return rtrim((string) config('filesystems.disks.private_files.root', storage_path('private/hr')), DIRECTORY_SEPARATOR)
            .DIRECTORY_SEPARATOR.str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($relative, '/\\'));
    }

    /** Removes a stored file the request no longer uses (missing files are fine). */
    public function forget(?string $relative): void
    {
        if (! $relative) {
            return;
        }
        try {
            Storage::disk('private_files')->delete($relative);
        } catch (Throwable $exception) {
            // The request's own change is already saved; a leftover file must not undo it, but it is reported.
            Log::warning('An old diagnostics file could not be deleted.', ['path' => $relative, 'exception' => $exception]);
        }
    }

    /** Absolute path of a stored signature image, or null. */
    public function signaturePath(string $relative): ?string
    {
        if (! preg_match('~^diagnostics/\d{4}/[a-f0-9]{32}\.(jpe?g|png)$~', $relative)) {
            return null;
        }
        $path = $this->privatePath($relative);

        return is_file($path) ? $path : null;
    }

    /* Referral slip (PDF) and the email to the clinic */

    /**
     * HTML of the referral slip.
     *
     * @param array<string, bool|string> $signatory
     * @param array<string, mixed> $request
     */
    public function referralHtml(array $request, array $signatory): string
    {
        $e = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $logo = public_path('picture/logo2.png');
        $signature = $this->signaturePath((string) $signatory['signature']);
        $tests = '';
        foreach (self::tests($request['package_tests'] ?? '') as $test) {
            $tests .= '<li>'.$e($test).'</li>';
        }
        $billTo = $this->setting('bill_to', 'ATIERA Hotel & Restaurant');

        return '<style>
        body { font-family: dejavusans, sans-serif; color: #111; font-size: 9.5pt; }
        .head { text-align: center; border-bottom: 2px solid #1f3a63; padding-bottom: 6px; margin-bottom: 10px; }
        .head h1 { font-size: 13pt; margin: 2px 0 0; letter-spacing: 1px; }
        .head p { margin: 0; font-size: 9pt; color: #1f3a63; font-weight: bold; letter-spacing: 2px; }
        table.info { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        table.info td { padding: 3px 2px; vertical-align: bottom; }
        .line { border-bottom: 1px solid #333; font-weight: bold; }
        .label { color: #444; white-space: nowrap; padding-left: 6px; }
        .package { margin: 6px 0 4px; font-weight: bold; font-size: 10.5pt; }
        ul { margin: 0 0 6px 0; padding-left: 16px; }
        li { margin: 1px 0; }
        .note { font-size: 8.5pt; color: #333; border: 1px solid #ccc; padding: 6px; margin-top: 8px; }
        .sign { margin-top: 14px; text-align: right; }
        .sign img { height: 38px; }
        .sign-line { border-top: 1px solid #333; width: 55%; margin-left: 45%; padding-top: 3px; }
        .small { font-size: 7.5pt; color: #666; }
      </style>
      <div class="head">'.(is_file($logo) ? '<img src="'.$e($logo).'" style="height:34px"><br>' : '')
            .'<h1>'.$e(strtoupper($billTo)).'</h1><p>DIAGNOSTIC CHECK-UP REFERRAL SLIP</p></div>
      <table class="info">
        <tr><td class="label" width="16%">Ref #</td><td class="line" width="44%">'.$e($request['ref_no']).'</td><td class="label" width="12%">Date</td><td class="line" width="28%">'.$e(date('M j, Y', (int) strtotime($request['schedule_date']))).'</td></tr>
        <tr><td class="label">Branch</td><td class="line" colspan="3">'.$e($request['branch_name']).'</td></tr>
        <tr><td class="label">Name</td><td class="line">'.$e($request['patient_name']).'</td><td class="label">Age</td><td class="line">'.(int) $request['age'].'</td></tr>
        <tr><td class="label">Gender</td><td class="line">'.$e($request['gender']).'</td><td class="label">Position</td><td class="line">'.$e($request['position_title']).'</td></tr>
        <tr><td class="label">Cost center</td><td class="line" colspan="3">'.$e($request['cost_center']).'</td></tr>
      </table>
      <div class="package">[X] '.$e(strtoupper((string) $request['package_name'])).'</div>
      <ul>'.$tests.'</ul>
      <div class="note">Kindly bill to <strong>'.$e($billTo).'</strong>, quoting Ref # '.$e($request['ref_no'])
            .'. The employee presents this slip and a company ID. Please return the signed routing slip to the employee after the check-up.</div>
      <div class="sign">Referred by:<br>'.($signature ? '<img src="'.$e($signature).'">' : '<br><br>')
            .'<div class="sign-line"><strong>'.$e($signatory['name']).'</strong><br>'.$e($signatory['title']).'<br><span class="small">Signature / '.$e(date('M j, Y')).'</span></div></div>
      <p class="small">Issued by ATIERA HR on '.$e(date('M j, Y g:i A')).'. Questions: '.$e(implode(', ', self::emailList($this->setting('cc_emails')))).'</p>';
    }

    /**
     * Makes the referral slip PDF for a request and stores it privately; returns [relative path, signatory].
     *
     * @param array<string, mixed> $request
     * @return array{string, array<string, bool|string>}
     */
    public function makeReferral(array $request): array
    {
        $signatory = $this->signatory($request);
        try {
            $mpdf = new Mpdf([
                'mode' => 'utf-8', 'format' => 'A5', 'default_font_size' => 9,
                'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 10, 'margin_bottom' => 10,
                'tempDir' => $this->pdfTempDirectory(),
            ]);
            $mpdf->SetTitle('Referral slip '.$request['ref_no']);
            $mpdf->SetAuthor('ATIERA HR');
            $mpdf->WriteHTML($this->referralHtml($request, $signatory));
            $relative = 'diagnostics/'.date('Y').'/'.bin2hex(random_bytes(16)).'.pdf';
            $target = $this->privatePath($relative);
            if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0775, true) && ! is_dir(dirname($target))) {
                throw new RuleViolation(__('storage/private/hr is not writable'));
            }
            $mpdf->Output($target, Destination::FILE);
        } catch (Throwable $error) {
            Log::error('Referral slip failed for '.($request['ref_no'] ?? '?').': '.$error->getMessage());
            throw new RuleViolation(__('The referral slip could not be made. Please try again, or ask the administrator to check storage/private/hr.'));
        }

        return [$relative, $signatory];
    }

    /**
     * Recipients of the referral email: the clinic branch (+ the clinic's corporate inbox), CC HR and the employee.
     *
     * @param array<string, mixed> $request
     * @return array{list<string>, list<string>}
     */
    public function recipients(array $request): array
    {
        $to = self::emailList($request['branch_email'].','.$this->setting('clinic_inbox'));
        $cc = array_values(array_diff(self::emailList($this->setting('cc_emails').','.$request['email']), $to));

        return [$to, $cc];
    }

    /**
     * Emails the referral slip to the clinic. $why: 'new' (just approved), 'date' (rescheduled), 'branch' (moved here).
     * In local mode nothing is sent; a notice links to the slip instead (see notices()). Returns [sent, to, cc].
     *
     * @param array<string, mixed> $request
     * @return array{bool, mixed, mixed}
     */
    public function emailReferral(array $request, string $relative, string $why = 'new'): array
    {
        [$to, $cc] = $this->recipients($request);
        $billTo = $this->setting('bill_to', 'ATIERA Hotel & Restaurant');
        $signatory = $this->signatory($request);
        $e = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $intro = match ($why) {
            'date' => 'The check-up schedule below has been moved to a new date. The updated referral slip is attached and replaces the earlier one.',
            'branch' => 'The check-up below has been transferred to your branch. Please see the attached referral slip.',
            default => 'Please see the attached referral slip under <strong>'.$e($request['package_name']).'</strong> for your reference.',
        };
        $subject = 'For '.$request['package_name'].' - '.mb_strtoupper($request['patient_name']).' ('.$billTo.') · '.$request['ref_no'];
        $html = '<p>Good day.</p><p>'.$intro.'</p>
        <table style="border-collapse:collapse;font-size:14px">
          <tr><td style="padding:3px 12px 3px 0;color:#555">Ref #</td><td><strong>'.$e($request['ref_no']).'</strong></td></tr>
          <tr><td style="padding:3px 12px 3px 0;color:#555">Employee</td><td>'.$e($request['patient_name']).' · '.$e($request['position_title']).'</td></tr>
          <tr><td style="padding:3px 12px 3px 0;color:#555">Schedule</td><td>'.$e(date('l, F j, Y', (int) strtotime($request['schedule_date']))).'</td></tr>
          <tr><td style="padding:3px 12px 3px 0;color:#555">Branch</td><td>'.$e($request['branch_name']).'</td></tr>
        </table>
        <p>You can contact '.$e($request['patient_name']).' at '.$e($request['mobile']).'.</p>
        <p>Kindly bill to <strong><u>'.$e(strtoupper($billTo)).'</u></strong> and quote the Ref # on your statement of account.</p>
        <p>Thank you.</p><p>Warm regards,<br><strong>'.$e($signatory['name']).'</strong><br>'.$e($signatory['title']).'<br>'.$e($billTo).'</p>';
        $sent = false;
        if ($to && ! app()->isLocal()) {
            try {
                $path = $this->privatePath($relative);
                $name = 'REF-'.$request['ref_no'].'.pdf';
                Mail::html($html, static function ($message) use ($to, $cc, $subject, $path, $name): void {
                    $message->to($to)->subject($subject)->attach($path, ['as' => $name, 'mime' => 'application/pdf']);
                    if ($cc) {
                        $message->cc($cc);
                    }
                });
                $sent = true;
            } catch (Throwable $error) {
                Log::warning('Diagnostic referral email failed: '.$error->getMessage());
            }
        }
        if (! $sent) {
            Log::info('Diagnostic referral email not sent for '.$request['ref_no'].' to '.implode(', ', $to));
            $this->notices[] = [
                'text' => 'Email to '.(implode(', ', $to) ?: 'the clinic').' was not sent'.(app()->isLocal() ? ' (local mode)' : '').'. Open the referral slip instead:',
                'url' => self::fileUrl($request, 'referral'),
            ];
        }

        return [$sent, $to, $cc];
    }

    /**
     * Emails that were not sent during this request, each with the slip to open instead.
     *
     * @return list<array<string, string>>
     */
    public function notices(): array
    {
        return $this->notices;
    }

    private function pdfTempDirectory(): string
    {
        $directory = storage_path('framework/cache/mpdf');
        if (! is_dir($directory) && ! @mkdir($directory, 0770, true) && ! is_dir($directory)) {
            throw new RuleViolation(__('The PDF cache directory could not be created.'));
        }

        return $directory;
    }
}
