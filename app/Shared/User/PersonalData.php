<?php

namespace App\Shared\User;

use App\Hr2\Ess\ProfileRequestService;
use App\Models\User;
use App\Shared\Employee\EmployeeRecords;
use App\Support\Access;
use App\Support\Db;
use App\Support\Me;
use Illuminate\Support\Facades\DB as Query;

final class PersonalData
{
    public function __construct(private Access $access, private ProfileService $profiles) {}

    /** @return array<string,string> */
    public function sections(User $user): array
    {
        $sections = ['personal' => 'Personal information'];
        $me = Me::of($user);
        if (! $me['employee_id']) {
            return $sections;
        }
        $sections['employment'] = 'Employment information';
        foreach ([
            'attendance' => ['Attendance', 'attendance.view'],
            'leave' => ['Leave history', 'leave.request', 'leave.approve'],
            'pay' => ['Released payslip summaries', 'payslip.view'],
            'training' => ['Training sessions', 'ess.profile.update', 'training.session.manage', 'training.attendance.mark'],
            'courses' => ['Completed courses and certificate numbers', 'learning.course.enroll'],
        ] as $key => $permissions) {
            $label = array_shift($permissions);
            foreach ($permissions as $permission) {
                if ($this->access->can($user, $permission, $me)) {
                    $sections[$key] = $label;
                    break;
                }
            }
        }

        return $sections;
    }

    /**
     * @param  list<'personal'|'employment'|'attendance'|'leave'|'pay'|'training'|'courses'>  $sections
     * @return list<array<int,mixed>>
     */
    public function rows(User $user, array $sections, string $from, string $to): array
    {
        $me = Me::of($user);
        $id = $me['employee_id'];
        $uid = $me['user_id'];
        $allowed = $this->sections($user);
        abort_if(array_diff($sections, array_keys($allowed)) !== [], 403);
        $rows = [];
        foreach ($sections as $section) {
            $start = count($rows);
            if ($section === 'personal' || $section === 'employment') {
                $employee ??= EmployeeRecords::find($id) ?? [];
                $account = $this->profiles->account($uid);
                $fields = $section === 'personal' ? [
                    'Name' => $employee['full_name'] ?? trim(($account['first_name'] ?? '').' '.($account['last_name'] ?? '')),
                    'Username' => $account['username'], 'Email' => $account['email'],
                    'Phone' => $id ? ($employee['phone'] ?? '') : $account['phone'],
                    'Address' => $account['address'], 'Timezone' => $account['timezone'], 'Language' => $account['locale'],
                    'Date of birth' => $employee['dob'] ?? '', 'Personal email' => $employee['personal_email'] ?? '',
                ] : [
                    'Employee code' => $employee['employee_code'], 'Department' => $employee['department_name'],
                    'Position' => $employee['position_title'], 'Contract' => $employee['contract_name'],
                    'Status' => $employee['status_name'], 'Hire date' => $employee['hire_date'], 'End date' => $employee['end_date'],
                ];
                foreach ($fields as $label => $value) {
                    $rows[] = [__(ucfirst($section)), '', __($label), $value ?? ''];
                }

                continue;
            }

            $records = match ($section) {
                'attendance' => Db::all('SELECT s.work_date, a.clock_in, a.clock_out FROM attendance a
                    JOIN employee_schedules s ON s.schedule_id = a.schedule_id
                    WHERE s.employee_id = ? AND a.user_id = ? AND s.work_date BETWEEN ? AND ? ORDER BY s.work_date', [$id, $uid, $from, $to]),
                'leave' => Db::all('SELECT r.start_date, r.end_date, t.leave_name, r.total_days, r.status FROM leave_requests r
                    JOIN leave_types t ON t.leave_type_id = r.leave_type_id WHERE r.employee_id = ? AND r.end_date >= ? AND r.start_date <= ? ORDER BY r.start_date', [$id, $from, $to]),
                'pay' => Db::all("SELECT p.pay_date, p.name, s.gross_pay, s.total_deductions, s.net_pay FROM payslips s
                    JOIN payroll_periods p ON p.period_id = s.period_id WHERE s.employee_id = ? AND p.status = 'Released' AND p.pay_date BETWEEN ? AND ? ORDER BY p.pay_date", [$id, $from, $to]),
                'training' => Db::all('SELECT s.starts_at, s.title, p.attendance FROM training_participants p JOIN training_sessions s ON s.session_id = p.session_id
                    WHERE p.employee_id = ? AND DATE(s.starts_at) BETWEEN ? AND ? ORDER BY s.starts_at', [$id, $from, $to]),
                'courses' => Db::all("SELECT x.completed_at, c.title, x.certificate_no FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id
                    WHERE x.employee_id = ? AND x.status = 'Completed' AND DATE(x.completed_at) BETWEEN ? AND ? ORDER BY x.completed_at", [$id, $from, $to]),
            };
            foreach ($records as $r) {
                $rows[] = match ($section) {
                    'attendance' => [__('Attendance'), $r['work_date'], __('Clock in').' · '.($r['clock_in'] ?? '—'), __('Clock out').' · '.($r['clock_out'] ?? '—')],
                    'leave' => [__('Leave'), $r['start_date'], $r['leave_name'], "{$r['end_date']} · {$r['total_days']} days · {$r['status']}"],
                    'pay' => [__('Payslip'), $r['pay_date'], $r['name'], "Gross {$r['gross_pay']} · Deductions {$r['total_deductions']} · Net {$r['net_pay']}"],
                    'training' => [__('Training'), $r['starts_at'], $r['title'], $r['attendance']],
                    'courses' => [__('Course'), $r['completed_at'], $r['title'], $r['certificate_no']],
                };
            }
            if ($start === count($rows)) {
                $rows[] = [__($allowed[$section]), '', __('No records in this period'), ''];
            }
        }

        return $rows;
    }

    private static function label(string $key): string
    {
        $translated = __($key);

        return is_string($translated) ? $translated : $key;
    }

    /** @return array{changes: list<array<int,string>>, activity: list<array<int,string>>} */
    public function history(User $user): array
    {
        $me = Me::of($user);
        $events = [
            'auth.login' => 'Signed in', 'auth.login.failed' => 'Failed sign-in', 'auth.login.locked' => 'Sign-in blocked',
            'auth.logout' => 'Signed out', 'user.password.one_time' => 'One-time password issued',
            'export.my_data.pdf' => 'Personal data exported (PDF)', 'export.my_data.xlsx' => 'Personal data exported (Excel)',
        ];
        $audit = Query::table('user_audit_logs')->orderByDesc('created_at')->limit(20);
        $activity = (clone $audit)->whereIn('action', array_keys($events))
            ->where(function ($query) use ($me) {
                $query->where('target_user_id', $me['user_id'])->orWhere(function ($query) use ($me) {
                    $query->whereNull('target_user_id')->where('actor_user_id', $me['user_id']);
                });
            })->get(['action', 'created_at'])->map(fn ($row) => [$row->created_at, self::label($events[$row->action])]);
        $changes = $audit->where('actor_user_id', $me['user_id'])->where('action', 'user.profile.self_update')
            ->get(['details', 'created_at'])->map(function ($row) {
                $details = json_decode($row->details ?? '{}', true);
                $fields = array_intersect_key(['address' => 'Address', 'phone' => 'Phone', 'timezone' => 'Timezone', 'locale' => 'Language'], is_array($details['changes'] ?? null) ? $details['changes'] : []);

                return [$row->created_at, implode(', ', array_map(fn ($field) => self::label($field), $fields)) ?: self::label('Profile'), self::label('Updated')];
            });
        if ($me['employee_id']) {
            foreach (Db::all('SELECT field_name, status, created_at FROM ess_change_requests WHERE employee_id = ? ORDER BY created_at DESC LIMIT 20', [$me['employee_id']]) as $request) {
                $changes->push([$request['created_at'], self::label(ProfileRequestService::label($request['field_name'])), self::label($request['status'])]);
            }
        }

        return ['changes' => array_values($changes->sortByDesc(0)->take(20)->all()), 'activity' => array_values($activity->all())];
    }
}
