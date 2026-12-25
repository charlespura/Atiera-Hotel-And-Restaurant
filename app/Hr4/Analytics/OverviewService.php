<?php

namespace App\Hr4\Analytics;

use App\Support\Db;

/**
 * HR analytics overview (legacy app/Hr4/Analytics/OverviewService.php): headcount and turnover, recruitment,
 * attendance, training and payroll figures for the last $days days, for one department or the whole company.
 * The queries use MariaDB (the feature test swaps in a stub, so the class is not final).
 */
class OverviewService
{
    public const PERIODS = [30, 90, 365];

    public const STAGES = ['New', 'Screening', 'Shortlisted', 'Assessment', 'Interview', 'Offer', 'Hired', 'Rejected', 'Withdrawn'];

    /**
     * Every figure on the page. With $deptOnly, only department $dept counts. Returns headcount, newHires,
     * separated, turnover, openPostings, stageCounts, timeToHire, acceptance, byDept, attendance30, anomalies30,
     * late30, leave30, completion, mandatoryGap and payroll (oldest first).
     *
     * @return array<string, mixed>
     */
    public function figures(bool $deptOnly, string $dept, int $days): array
    {
        $e = $deptOnly ? ' AND e.department_id = ?' : '';
        $p = $deptOnly ? [$dept] : [];

        $headcount = (int) Db::val("SELECT COUNT(*) FROM employees e WHERE e.status IN (1, 2)$e", $p);
        $newHires = (int) Db::val("SELECT COUNT(*) FROM employees e WHERE e.hire_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)$e", [$days, ...$p]);
        $separated = (int) Db::val("SELECT COUNT(*) FROM separations s JOIN employees e ON e.employee_id = s.employee_id WHERE s.status = 'Completed' AND s.completed_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)$e", [$days, ...$p]);
        $turnover = $headcount > 0 ? round($separated / ($headcount + $separated) * 100, 1) : 0;

        $rq = $deptOnly ? ' AND jr.department_id = ?' : '';
        $openPostings = (int) Db::val("SELECT COUNT(*) FROM job_postings jp JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id WHERE jp.status = 'Published'$rq", $p);
        $stages = Db::all("SELECT a.stage, COUNT(*) n FROM applications a JOIN job_postings jp ON jp.posting_id = a.posting_id JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
                           WHERE a.created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)$rq GROUP BY a.stage", [$days, ...$p]);
        $stageCounts = array_column($stages, 'n', 'stage');
        $timeToHire = Db::val("SELECT ROUND(AVG(DATEDIFF(h.changed_at, a.created_at)), 1) FROM applications a JOIN application_stage_history h ON h.application_id = a.application_id AND h.to_stage = 'Hired'
                               JOIN job_postings jp ON jp.posting_id = a.posting_id JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id WHERE h.changed_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)$rq", [$days, ...$p]);
        $offers = Db::one("SELECT SUM(o.status = 'Accepted') accepted, SUM(o.status IN ('Accepted', 'Declined')) answered FROM job_offers o JOIN applications a ON a.application_id = o.application_id
                           JOIN job_postings jp ON jp.posting_id = a.posting_id JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id WHERE o.created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)$rq", [$days, ...$p]);
        $acceptance = $offers && $offers['answered'] ? round($offers['accepted'] / $offers['answered'] * 100) : null;

        $byDept = Db::all("SELECT COALESCE(d.name, 'No department') AS label, COUNT(*) n FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
                           WHERE e.status IN (1, 2)$e GROUP BY d.name ORDER BY n DESC LIMIT 12", $p);

        $attendance30 = (int) Db::val("SELECT COUNT(*) FROM attendance a JOIN employees e ON e.user_id = a.user_id WHERE a.clock_in >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)$e", $p);
        $anomalies30 = (int) Db::val("SELECT COUNT(*) FROM attendance_anomalies x JOIN employees e ON e.employee_id = x.employee_id WHERE x.work_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)$e", $p);
        $late30 = (int) Db::val("SELECT COALESCE(SUM(t.late_minutes), 0) FROM timesheet t JOIN employees e ON e.user_id = t.user_id WHERE t.period_start >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)$e", $p);
        $leave30 = (float) Db::val("SELECT COALESCE(SUM(l.total_days), 0) FROM leave_requests l JOIN employees e ON e.employee_id = l.employee_id WHERE l.status = 'Approved' AND l.start_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)$e", $p);

        $training = Db::one("SELECT COUNT(*) total, SUM(x.status = 'Completed') done FROM course_enrollments x JOIN employees e ON e.employee_id = x.employee_id WHERE e.status IN (1, 2)$e", $p);
        $completion = $training && $training['total'] ? round($training['done'] / $training['total'] * 100) : null;
        $mandatoryGap = (int) Db::val("SELECT COUNT(*) FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id JOIN employees e ON e.employee_id = x.employee_id
                                       WHERE c.is_mandatory = 1 AND x.status <> 'Completed' AND e.status IN (1, 2)$e", $p);
        $payroll = Db::all("SELECT pp.period_id, pp.name AS label, SUM(ps.gross_pay) AS gross_pay,
                                   SUM(ps.net_pay) AS net_pay, SUM(ps.total_deductions) AS total_deductions
                            FROM payroll_periods pp JOIN payslips ps ON ps.period_id = pp.period_id JOIN employees e ON e.employee_id = ps.employee_id
                            WHERE pp.status = 'Released'$e GROUP BY pp.period_id, pp.name, pp.end_date ORDER BY pp.end_date DESC, pp.period_id DESC LIMIT 6", $p);
        $payroll = array_reverse($payroll);

        return compact(
            'headcount',
            'newHires',
            'separated',
            'turnover',
            'openPostings',
            'stageCounts',
            'timeToHire',
            'acceptance',
            'byDept',
            'attendance30',
            'anomalies30',
            'late30',
            'leave30',
            'completion',
            'mandatoryGap',
            'payroll'
        );
    }

    /**
     * The three charts: application stages, headcount by department and released payroll totals.
     *
     * @param array<string, mixed> $figures
     * @return array<string, array<mixed>>
     */
    public static function charts(array $figures): array
    {
        $stageCounts = $figures['stageCounts'];

        return [
            'stages' => ['type' => 'bar', 'labels' => self::STAGES, 'values' => array_map(static fn ($s) => (int) ($stageCounts[$s] ?? 0), self::STAGES), 'unit' => 'applications'],
            'departments' => ['type' => 'hbar', 'labels' => array_column($figures['byDept'], 'label'), 'values' => array_map('intval', array_column($figures['byDept'], 'n')), 'unit' => 'employees'],
            'payroll' => array_map(static fn (array $period): array => [
                'id' => $period['period_id'],
                'label' => $period['label'],
                'gross' => (float) $period['gross_pay'],
                'net' => (float) $period['net_pay'],
                'deductions' => (float) $period['total_deductions'],
            ], $figures['payroll']),
        ];
    }
}
