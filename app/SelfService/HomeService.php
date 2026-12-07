<?php

namespace Atiera\SelfService;

/**
 * Self-Service home: what an employee sees first (leave balances, next shifts, latest payslip, onboarding
 * tasks, courses, training, probation review, recognitions, benefits, separation, announcements to read).
 */
final class HomeService
{
    /** Everything on the home page for the employee, keyed by name. */
    public function summary(string $employeeId, string $departmentId): array
    {
        return [
            'balances' => hr_all("SELECT t.leave_name, b.total_days, b.used_days FROM employee_leave_balance b JOIN leave_types t ON t.leave_type_id = b.leave_type_id
                     WHERE b.employee_id = ? AND b.year = YEAR(CURDATE()) AND b.total_days > 0 ORDER BY t.leave_type_id", [$employeeId]),
            'shifts' => hr_all("SELECT es.work_date, s.name, s.start_time, s.end_time FROM employee_schedules es JOIN shifts s ON s.shift_id = es.shift_id
                   WHERE es.employee_id = ? AND es.work_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) AND " . hr3_roster_published_sql('es') . "
                   ORDER BY es.work_date LIMIT 7", [$employeeId]),
            'payslip' => hr_one("SELECT ps.payslip_id, ps.net_pay, pp.name, pp.pay_date FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                    WHERE ps.employee_id = ? AND pp.status = 'Released' ORDER BY pp.end_date DESC LIMIT 1", [$employeeId]),
            'tasks' => hr_all('SELECT title, due_date, action_url FROM onboarding_tasks WHERE employee_id = ? AND completed_at IS NULL ORDER BY due_date LIMIT 5', [$employeeId]),
            'courses' => hr_all("SELECT x.status, c.course_id, c.title, c.is_mandatory FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id
                    WHERE x.employee_id = ? AND x.status <> 'Completed' ORDER BY c.is_mandatory DESC LIMIT 5", [$employeeId]),
            'sessions' => hr_all("SELECT s.title, s.starts_at, s.location FROM training_participants p JOIN training_sessions s ON s.session_id = p.session_id
                     WHERE p.employee_id = ? AND s.status = 'Scheduled' AND s.starts_at >= NOW() ORDER BY s.starts_at LIMIT 3", [$employeeId]),
            'probation' => hr_one("SELECT review_month, due_date, status FROM probation_reviews WHERE employee_id = ? AND status <> 'Approved' ORDER BY due_date LIMIT 1", [$employeeId]),
            'kudos' => (int) hr_val('SELECT COUNT(*) FROM recognitions WHERE to_employee_id = ? AND is_hidden = 0', [$employeeId]),
            'benefits' => hr_all("SELECT p.name, b.status FROM benefit_enrollments b JOIN benefit_plans p ON p.plan_id = b.plan_id WHERE b.employee_id = ? AND b.status IN ('Active','Pending')", [$employeeId]),
            'separation' => hr_one("SELECT status, last_day FROM separations WHERE employee_id = ? AND status IN ('Pending','Clearance') LIMIT 1", [$employeeId]),
            // Announcements and policies waiting for this person's "I have read this".
            'toAcknowledge' => (int) hr_val(
                "SELECT COUNT(*) FROM announcements a
                                 LEFT JOIN announcement_acknowledgments k ON k.announcement_id = a.announcement_id AND k.employee_id = ?
                                WHERE a.status = 'Published' AND a.requires_ack = 1 AND k.employee_id IS NULL
                                  AND (a.expires_on IS NULL OR a.expires_on >= CURDATE()) AND (a.department_id IS NULL OR a.department_id = ?)",
                [$employeeId, $departmentId]
            ),
        ];
    }

    /** The employee's released payslips, newest first. */
    public function releasedPayslips(string $employeeId): array
    {
        return hr_all("SELECT ps.payslip_id, ps.gross_pay, ps.total_deductions, ps.net_pay, pp.name, pp.pay_date FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                 WHERE ps.employee_id = ? AND pp.status = 'Released' ORDER BY pp.end_date DESC", [$employeeId]);
    }
}
