<?php

namespace Atiera\Hr1\Performance;

use Atiera\Exceptions\ValidationException;

/**
 * HR1 Performance appraisals: HR opens a cycle for the regular employees -> the manager sets KPI goals -> the
 * employee rates themself (SelfReviewService) -> the manager rates each goal -> HR approves (never the reviewer)
 * -> the employee acknowledges. Scores and labels are in app/Support/hr1/hr1.php. Refusals throw
 * ValidationException (code 1 = a warning).
 *
 * Needs app/Support/hr1/hr1.php.
 */
final class AppraisalService
{
    /** List tabs: key => [label, condition]. */
    public const TABS = [
        'goals' => ['Needs goals', "a.status = 'Goal setting'"],
        'self' => ['With employee', "a.status = 'Self-review'"],
        'rate' => ['To rate', "a.status IN ('Manager review','Returned')"],
        'hr' => ['For HR approval', "a.status = 'Submitted'"],
        'done' => ['Approved', "a.status = 'Approved'"],
        'all' => ['All', '1 = 1'],
    ];

    /** What HR does next after approving an appraisal with this recommendation: [text, page]. */
    public const NEXT_STEPS = [
        'Merit increase' => ['Next: file the salary increase in Compensation.', '/hr4/compensation/adjustments.php'],
        'Promotion' => ['Next: file the promotion in Compensation / 201 job history.', '/hr4/compensation/adjustments.php'],
        'Training' => ['Next: enroll the employee in a training session.', '/hr2/training/sessions.php'],
        'Performance improvement plan' => ['Next: set a follow-up with the manager and record competency gaps.', '/hr2/competency/assessments.php'],
    ];

    /**
     * Open a cycle and an appraisal for every regular employee. Returns [cycle id, success message]; throws
     * ValidationException when the cycle is refused.
     */
    public function createCycle(array $me, string $name, string $type, ?string $start, ?string $end, ?string $due): array
    {
        if ($name === '' || !hr_configurable_type_is_active('appraisal_cycle', $type) || !$start || !$end || !$due) {
            throw new ValidationException('Fill in the name, type, period and due date.');
        }
        if ($end < $start || $due < $start) {
            throw new ValidationException('The period end and due date must be after the period start.');
        }
        if (hr_val('SELECT 1 FROM appraisal_cycles WHERE name = ?', [$name])) {
            throw new ValidationException('A cycle with this name already exists.');
        }
        $cycleId = hr_uuid();
        $people = hr1_appraisal_population();
        hr_tx(function () use ($cycleId, $name, $type, $start, $end, $due, $me, $people) {
            hr_exec(
                'INSERT INTO appraisal_cycles (cycle_id, name, cycle_type, period_start, period_end, due_date, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$cycleId, $name, $type, $start, $end, $due, $me['user_id']]
            );
            foreach ($people as $person) {
                hr_exec('INSERT INTO appraisals (appraisal_id, cycle_id, employee_id) VALUES (?, ?, ?)', [hr_uuid(), $cycleId, $person['employee_id']]);
            }
        });
        hr_audit('appraisal_cycle_opened', ['cycle' => $name, 'employees' => count($people)]);
        return [$cycleId, "$name opened for " . count($people) . ' regular employee(s). Managers can now set KPI goals.'];
    }

    /** Close an open cycle; unfinished appraisals are locked. Returns its name, or null when it is not open. */
    public function closeCycle(string $cycleId): ?string
    {
        $cycle = hr_one('SELECT * FROM appraisal_cycles WHERE cycle_id = ?', [$cycleId]);
        if (!$cycle || $cycle['status'] !== 'Open') {
            return null;
        }
        hr_exec("UPDATE appraisal_cycles SET status = 'Closed', closed_at = NOW() WHERE cycle_id = ?", [$cycle['cycle_id']]);
        hr_audit('appraisal_cycle_closed', ['cycle' => $cycle['name']]);
        return $cycle['name'];
    }

    /** Add a KPI goal (weight 5 to 100; all goals at most 100%). */
    public function addGoal(array $appraisal, string $title, string $measure, int $weight): void
    {
        $usedWeight = array_sum(array_column($appraisal['goals'], 'weight'));
        if ($title === '' || $weight < 5 || $weight > 100) {
            throw new ValidationException('Give the goal a title and a weight from 5 to 100%.');
        }
        if ($usedWeight + $weight > 100) {
            throw new ValidationException('Weights cannot go over 100%. ' . (100 - $usedWeight) . '% is left.');
        }
        hr_exec(
            'INSERT INTO appraisal_goals (goal_id, appraisal_id, title, measure, weight, sort_order) VALUES (?, ?, ?, ?, ?, ?)',
            [hr_uuid(), $appraisal['appraisal_id'], mb_substr($title, 0, 150), mb_substr($measure, 0, 300) ?: null, $weight, count($appraisal['goals']) + 1]
        );
    }

    public function deleteGoal(string $appraisalId, string $goalId): void
    {
        hr_exec('DELETE FROM appraisal_goals WHERE goal_id = ? AND appraisal_id = ?', [$goalId, $appraisalId]);
    }

    /** Load the standard hotel KPIs into an appraisal with no goals yet. */
    public function loadStandard(array $appraisal): void
    {
        if ($appraisal['goals']) {
            throw new ValidationException('Remove the existing goals first.', 1);
        }
        foreach (hr1_standard_kpis() as $i => [$title, $measure, $weight]) {
            hr_exec(
                'INSERT INTO appraisal_goals (goal_id, appraisal_id, title, measure, weight, sort_order) VALUES (?, ?, ?, ?, ?, ?)',
                [hr_uuid(), $appraisal['appraisal_id'], $title, $measure, $weight, $i + 1]
            );
        }
    }

    /**
     * Send the goals (exactly 100%) to the employee for self-review; with no staff account the self-review is
     * skipped and the manager rates at once. Returns [flash type, message].
     */
    public function sendToEmployee(array $appraisal, array $employee): array
    {
        $usedWeight = array_sum(array_column($appraisal['goals'], 'weight'));
        if (!$appraisal['goals'] || $usedWeight !== 100) {
            throw new ValidationException("Goal weights must add up to exactly 100% (now $usedWeight%).");
        }
        if ($employee['user_id']) {
            hr_exec("UPDATE appraisals SET status = 'Self-review' WHERE appraisal_id = ?", [$appraisal['appraisal_id']]);
            hr_notify(
                'employee',
                $employee['user_id'],
                null,
                'my_appraisal',
                $appraisal['appraisal_id'],
                'Your self-review is open',
                $appraisal['cycle_name'] . ': rate yourself on your goals before ' . hr_date($appraisal['due_date']) . '.'
            );
            return ['success', 'Sent to ' . $employee['full_name'] . ' for self-review.'];
        }
        // No staff account, so no self-review: go straight to the manager's rating.
        hr_exec("UPDATE appraisals SET status = 'Manager review' WHERE appraisal_id = ?", [$appraisal['appraisal_id']]);
        return ['info', $employee['full_name'] . ' has no staff account, so the self-review was skipped. You can rate now.'];
    }

    /**
     * The manager's rating: $scores is goal_id => 1..5, with a recommendation, strengths and areas to improve.
     * Saves the weighted score and the attendance summary and sends it to HR. Returns the success message.
     */
    public function submitReview(array $appraisal, array $employee, array $me, array $scores, string $recommendation, string $strengths, string $improvements): string
    {
        $goals = $appraisal['goals'];
        foreach ($goals as &$goal) {
            $value = (int) ($scores[$goal['goal_id']] ?? 0);
            $goal['manager_score'] = $value >= 1 && $value <= 5 ? $value : null;
        }
        unset($goal);
        $score = hr1_weighted_score($goals);
        if ($score === null || !in_array($recommendation, HR1_APPRAISAL_RECOMMENDATIONS, true) || $strengths === '' || $improvements === '') {
            throw new ValidationException('Rate every goal and fill in strengths, areas to improve and a recommendation.');
        }
        $summary = hr1_attendance_summary($employee, $appraisal['period_start']);
        hr_tx(function () use ($goals, $appraisal, $score, $recommendation, $summary, $me, $strengths, $improvements) {
            foreach ($goals as $goal) {
                hr_exec('UPDATE appraisal_goals SET manager_score = ? WHERE goal_id = ?', [$goal['manager_score'], $goal['goal_id']]);
            }
            hr_exec(
                "UPDATE appraisals SET final_score = ?, overall_rating = ?, strengths = ?, improvements = ?, recommendation = ?, attendance_summary = ?,
                            reviewed_by = ?, submitted_at = NOW(), return_note = NULL, status = 'Submitted' WHERE appraisal_id = ?",
                [$score, hr1_rating_label($score), mb_substr($strengths, 0, 3000), mb_substr($improvements, 0, 3000), $recommendation,
                 json_encode($summary), $me['user_id'], $appraisal['appraisal_id']]
            );
        });
        hr_notify_permission(
            'performance.manage',
            $appraisal['department_id'],
            'appraisals',
            $appraisal['appraisal_id'],
            'Appraisal ready for approval',
            $employee['full_name'] . ' · ' . $appraisal['cycle_name'] . ' · score ' . number_format($score, 2)
        );
        return 'Rating submitted to HR for approval. Score: ' . number_format($score, 2) . ' (' . hr1_rating_label($score) . ').';
    }

    /** True when $me rated this appraisal or it is their own, so another HR approver must decide it. */
    public static function isOwnDecision(array $appraisal, array $me): bool
    {
        return $appraisal['reviewed_by'] === $me['user_id'] || $appraisal['employee_id'] === $me['employee_id'];
    }

    /** Send the rating back to the manager with $note (required); the manager is told. */
    public function returnToManager(array $appraisal, array $employee, string $note): void
    {
        $note = mb_substr($note, 0, 500);
        if ($note === '') {
            throw new ValidationException('Tell the manager what to fix.');
        }
        hr_exec("UPDATE appraisals SET status = 'Returned', return_note = ? WHERE appraisal_id = ?", [$note, $appraisal['appraisal_id']]);
        if ($appraisal['reviewed_by']) {
            hr_notify('employee', $appraisal['reviewed_by'], null, 'appraisals', $appraisal['appraisal_id'], 'Appraisal returned', $employee['full_name'] . ': ' . $note);
        }
    }

    /** Approve the rating; the employee is told. Returns [message, link to the next step or null]. */
    public function approve(array $appraisal, array $employee, array $me): array
    {
        hr_exec("UPDATE appraisals SET status = 'Approved', approved_by = ?, approved_at = NOW() WHERE appraisal_id = ?", [$me['user_id'], $appraisal['appraisal_id']]);
        hr_audit('appraisal_approved', ['employee' => $employee['employee_code'] ?? $employee['employee_id'], 'cycle' => $appraisal['cycle_name'], 'score' => $appraisal['final_score']], $employee['user_id'] ?: null);
        if ($employee['user_id']) {
            hr_notify(
                'employee',
                $employee['user_id'],
                null,
                'my_appraisal',
                $appraisal['appraisal_id'],
                'Your appraisal result is ready',
                $appraisal['cycle_name'] . ': ' . $appraisal['overall_rating'] . '. Open it to read and acknowledge.'
            );
        }
        $next = self::NEXT_STEPS[$appraisal['recommendation']] ?? null;
        return ['Appraisal approved. ' . ($next[0] ?? ''), $next ? app_url($next[1]) : null];
    }

    /** Every cycle, newest period first. */
    public function cycles(): array
    {
        return hr_all('SELECT * FROM appraisal_cycles ORDER BY period_start DESC, created_at DESC');
    }

    /** The cycle to show: $cycleId, else the first open one, else the newest. */
    public static function pickCycle(array $cycles, string $cycleId): ?array
    {
        $cycle = null;
        foreach ($cycles as $c) {
            if ($c['cycle_id'] === $cycleId || ($cycleId === '' && $c['status'] === 'Open' && !$cycle)) {
                $cycle = $c;
            }
        }
        return $cycle ?? $cycles[0] ?? null;
    }

    /**
     * For $cycle, in the signed-in person's scope: appraisals counted by status, the cycle figures (total,
     * approved, average approved score, approved ratings) and the rows of $tab. Returns [counts, stats, rows].
     */
    public function cycleData(array $cycle, string $tab): array
    {
        [$scopeSql, $scopeParams] = hr_scope('performance.manage') === 'all' ? ['1 = 1', []] : hr_scope_filter('performance.review');
        $counts = [];
        $stats = ['total' => 0, 'approved' => 0, 'avg' => null, 'ratings' => []];
        $base = "FROM appraisals a JOIN employees e ON e.employee_id = a.employee_id WHERE a.cycle_id = ? AND $scopeSql";
        $params = array_merge([$cycle['cycle_id']], $scopeParams);
        foreach (hr_all("SELECT a.status, COUNT(*) n $base GROUP BY a.status", $params) as $r) {
            $counts[$r['status']] = (int) $r['n'];
        }
        $stats['total'] = array_sum($counts);
        $stats['approved'] = $counts['Approved'] ?? 0;
        $stats['avg'] = hr_val("SELECT AVG(a.final_score) $base AND a.status = 'Approved'", $params);
        $stats['ratings'] = array_column(hr_all("SELECT a.overall_rating, COUNT(*) n $base AND a.status = 'Approved' GROUP BY a.overall_rating", $params), 'n', 'overall_rating');
        $rows = hr_all(
            "SELECT a.appraisal_id, a.status, a.final_score, a.overall_rating, a.acknowledged_at, a.employee_id,
                    CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name, p.title AS position_title,
                    (SELECT COUNT(*) FROM appraisal_goals g WHERE g.appraisal_id = a.appraisal_id) AS goal_count
               FROM appraisals a JOIN employees e ON e.employee_id = a.employee_id
               LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN positions p ON p.position_id = e.position_id
              WHERE a.cycle_id = ? AND " . self::TABS[$tab][1] . " AND $scopeSql
              ORDER BY d.name, e.first_name, e.last_name",
            $params
        );
        return [$counts, $stats, $rows];
    }

    /** How many appraisals a list tab holds, from the status counts. */
    public static function tabCount(array $counts, string $key): int
    {
        return match ($key) {
            'goals' => $counts['Goal setting'] ?? 0,
            'self' => $counts['Self-review'] ?? 0,
            'rate' => ($counts['Manager review'] ?? 0) + ($counts['Returned'] ?? 0),
            'hr' => $counts['Submitted'] ?? 0,
            'done' => $counts['Approved'] ?? 0,
            default => array_sum($counts),
        };
    }
}
