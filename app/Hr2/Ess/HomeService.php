<?php

namespace App\Hr2\Ess;

use App\Support\Db;

/** Employee self-service dashboard data. Every result is scoped to one employee and their department. */
final class HomeService
{
    private const PUBLISHED_ROSTER = "(es.work_date < COALESCE((SELECT rp_s.value FROM erp_settings rp_s WHERE rp_s.setting_key = 'roster_publish_from'), '9999-12-31')
        OR EXISTS (SELECT 1 FROM employees rp_e JOIN schedule_publications rp ON rp.department_id = rp_e.department_id
            WHERE rp_e.employee_id = es.employee_id AND rp.week_start = DATE_SUB(es.work_date, INTERVAL WEEKDAY(es.work_date) DAY))
        OR EXISTS (SELECT 1 FROM employees rp_n WHERE rp_n.employee_id = es.employee_id AND (rp_n.department_id IS NULL OR rp_n.department_id = '')))";

    /**
     * Everything visible on the home page, keyed by name.
     *
     * @return array<string, mixed>
     */
    public function summary(string $employeeId, string $departmentId): array
    {
        return [
            'balances' => Db::all('SELECT t.leave_name, b.total_days, b.used_days FROM employee_leave_balance b JOIN leave_types t ON t.leave_type_id = b.leave_type_id
                WHERE b.employee_id = ? AND b.year = YEAR(CURDATE()) AND b.total_days > 0 ORDER BY t.leave_type_id', [$employeeId]),
            'shifts' => Db::all('SELECT es.work_date, s.name, s.start_time, s.end_time FROM employee_schedules es JOIN shifts s ON s.shift_id = es.shift_id
                WHERE es.employee_id = ? AND es.work_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) AND '.self::PUBLISHED_ROSTER.'
                ORDER BY es.work_date LIMIT 7', [$employeeId]),
            'payslip' => Db::one("SELECT ps.payslip_id, ps.net_pay, pp.name, pp.pay_date FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                WHERE ps.employee_id = ? AND pp.status = 'Released' ORDER BY pp.end_date DESC LIMIT 1", [$employeeId]),
            'tasks' => Db::all('SELECT title, due_date, action_url FROM onboarding_tasks WHERE employee_id = ? AND completed_at IS NULL ORDER BY due_date LIMIT 5', [$employeeId]),
            'courses' => Db::all("SELECT x.status, c.course_id, c.title, c.is_mandatory FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id
                WHERE x.employee_id = ? AND x.status <> 'Completed' ORDER BY c.is_mandatory DESC LIMIT 5", [$employeeId]),
            'sessions' => Db::all("SELECT s.title, s.starts_at, s.location FROM training_participants p JOIN training_sessions s ON s.session_id = p.session_id
                WHERE p.employee_id = ? AND s.status = 'Scheduled' AND s.starts_at >= NOW() ORDER BY s.starts_at LIMIT 3", [$employeeId]),
            'probation' => Db::one("SELECT review_month, due_date, status FROM probation_reviews WHERE employee_id = ? AND status <> 'Approved' ORDER BY due_date LIMIT 1", [$employeeId]),
            'kudos' => (int) Db::val('SELECT COUNT(*) FROM recognitions WHERE to_employee_id = ? AND is_hidden = 0', [$employeeId]),
            'benefits' => Db::all("SELECT p.name, b.status FROM benefit_enrollments b JOIN benefit_plans p ON p.plan_id = b.plan_id WHERE b.employee_id = ? AND b.status IN ('Active','Pending')", [$employeeId]),
            'separation' => Db::one("SELECT status, last_day FROM separations WHERE employee_id = ? AND status IN ('Pending','Clearance') LIMIT 1", [$employeeId]),
            'toAcknowledge' => (int) Db::val("SELECT COUNT(*) FROM announcements a
                LEFT JOIN announcement_acknowledgments k ON k.announcement_id = a.announcement_id AND k.employee_id = ?
                WHERE a.status = 'Published' AND a.requires_ack = 1 AND k.employee_id IS NULL
                AND (a.expires_on IS NULL OR a.expires_on >= CURDATE()) AND (a.department_id IS NULL OR a.department_id = ?)",
                [$employeeId, $departmentId]),
        ];
    }

    /** @return array<string, mixed>|null */
    public function employee(?string $employeeId): ?array
    {
        if (! $employeeId) {
            return null;
        }

        return Db::one("SELECT e.*, CONCAT(e.first_name, ' ', e.last_name) AS full_name, d.name AS department_name,
            p.title AS position_title, p.grade AS position_grade, c.name AS contract_name, s.name AS status_name,
            u.email AS user_email, u.is_active AS user_active
            FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
            LEFT JOIN positions p ON p.position_id = e.position_id LEFT JOIN contract_types c ON c.contract_type_id = e.contract_type_id
            LEFT JOIN employee_statuses s ON s.status_id = e.status LEFT JOIN users u ON u.user_id = e.user_id
            WHERE e.employee_id = ?", [$employeeId]);
    }

    /**
     * The employee's released payslips, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function releasedPayslips(string $employeeId): array
    {
        return Db::all("SELECT ps.payslip_id, ps.gross_pay, ps.total_deductions, ps.net_pay, pp.name, pp.pay_date
            FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
            WHERE ps.employee_id = ? AND pp.status = 'Released' ORDER BY pp.end_date DESC", [$employeeId]);
    }
}
