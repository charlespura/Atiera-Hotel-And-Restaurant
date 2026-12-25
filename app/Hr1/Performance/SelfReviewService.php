<?php

namespace App\Hr1\Performance;

use App\Exceptions\RuleViolation;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\DB;

final class SelfReviewService
{
    public function __construct(private Notifier $notifier) {}

    /** @return array<int, array<mixed>> */
    public function mine(string $employeeId): array
    {
        return DB::table('appraisals as a')->join('appraisal_cycles as c', 'c.cycle_id', '=', 'a.cycle_id')
            ->where('a.employee_id', $employeeId)
            ->orderByDesc('c.period_start')
            ->get([
                'a.appraisal_id', 'a.status', 'a.final_score', 'a.overall_rating', 'a.acknowledged_at',
                'c.name as cycle_name', 'c.due_date', 'c.status as cycle_status',
            ])->map(static fn (object $row): array => (array) $row)->all();
    }

    /**
     * @param array<mixed> $appraisal
     * @param array<mixed> $scores
     */
    public function submit(array $appraisal, array $scores, string $comments, string $employeeName): void
    {
        $valid = [];
        foreach ($appraisal['goals'] as $goal) {
            $value = (int) ($scores[$goal['goal_id']] ?? 0);
            if ($value < 1 || $value > 5) {
                throw new RuleViolation(__('Rate yourself on every goal.'));
            }
            $valid[$goal['goal_id']] = $value;
        }
        if (trim($comments) === '') {
            throw new RuleViolation(__('Write a short comment about your work in this period.'));
        }

        DB::transaction(function () use ($valid, $appraisal, $comments): void {
            foreach ($valid as $goalId => $value) {
                DB::table('appraisal_goals')->where('goal_id', $goalId)
                    ->where('appraisal_id', $appraisal['appraisal_id'])->update(['self_score' => $value]);
            }
            DB::table('appraisals')->where('appraisal_id', $appraisal['appraisal_id'])->update([
                'self_comments' => mb_substr(trim($comments), 0, 3000),
                'self_submitted_at' => now(), 'status' => 'Manager review',
            ]);
        });
        $this->notifier->permission(
            'performance.review', $appraisal['department_id'] ?? null, 'appraisals', $appraisal['appraisal_id'],
            'Self-review done', $employeeName.' finished the '.$appraisal['cycle_name'].' self-review. You can rate them now.',
        );
    }

    public function acknowledge(string $appraisalId, string $remarks): void
    {
        DB::table('appraisals')->where('appraisal_id', $appraisalId)->update([
            'acknowledged_at' => now(), 'employee_remarks' => mb_substr(trim($remarks), 0, 1000) ?: null,
        ]);
    }
}
