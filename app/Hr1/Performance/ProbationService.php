<?php

namespace App\Hr1\Performance;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ProbationService
{
    public const RECOMMENDATIONS = ['Regularize', 'Do not regularize'];

    public const TABS = ['due' => 'Due within 30 days', 'submitted' => 'Waiting for approval', 'all' => 'All'];

    public function __construct(private Access $access, private Notifier $notifier) {}

    /** @return array<mixed>|null */
    public function find(string $reviewId): ?array
    {
        $row = DB::table('probation_reviews as r')->join('employees as e', 'e.employee_id', '=', 'r.employee_id')
            ->where('r.review_id', $reviewId)->first(['r.*', 'e.department_id', 'e.user_id']);

        return $row ? (array) $row : null;
    }

    /** @return array<mixed>|null */
    public function employee(string $employeeId): ?array
    {
        $row = DB::table('employees as e')
            ->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->leftJoin('positions as p', 'p.position_id', '=', 'e.position_id')
            ->leftJoin('contract_types as ct', 'ct.contract_type_id', '=', 'e.contract_type_id')
            ->where('e.employee_id', $employeeId)
            ->first([
                'e.*', DB::raw("CONCAT(e.first_name, ' ', e.last_name) AS full_name"),
                'd.name as department_name', 'p.title as position_title', 'ct.name as contract_name',
            ]);

        return $row ? (array) $row : null;
    }

    /**
     * @param array<mixed> $employee
     * @param array<mixed> $review
     */
    public function submit(array $review, array $employee, User $user, int $rating, string $recommendation, string $comments): void
    {
        if (! in_array($review['status'], ['Due', 'Returned'], true)) {
            throw new RuleViolation(__('This review was already submitted.'));
        }
        if ($rating < 1 || $rating > 5 || ! in_array($recommendation, self::RECOMMENDATIONS, true) || trim($comments) === '') {
            throw new RuleViolation(__('Give a rating, a recommendation and comments.'));
        }
        $summary = AttendanceSummary::since($employee, (string) ($employee['hire_date'] ?: now()->toDateString()));
        DB::table('probation_reviews')->where('review_id', $review['review_id'])->update([
            'attendance_summary' => json_encode($summary), 'rating' => $rating,
            'recommendation' => $recommendation, 'comments' => trim($comments),
            'reviewed_by' => $user->user_id, 'submitted_at' => now(), 'status' => 'Submitted',
        ]);
        $this->notifier->permission(
            'probation.review.approve', $review['department_id'] ?? null, 'probation_reviews', $review['review_id'],
            'Probation review submitted', $employee['full_name'].' month-'.$review['review_month'].' review needs approval.',
        );
    }

    /** @param array<mixed> $review */
    public function returnToManager(array $review): void
    {
        DB::table('probation_reviews')->where('review_id', $review['review_id'])->update(['status' => 'Returned']);
    }

    /**
     * @param array<mixed> $employee
     * @param array<mixed> $review
     * @return array{0: string, 1: string, 2: ?string}
     */
    public function approve(array $review, array $employee, User $user): array
    {
        $isFinal = (int) $review['review_month'] >= 5;
        DB::transaction(function () use ($review, $employee, $user, $isFinal): void {
            DB::table('probation_reviews')->where('review_id', $review['review_id'])->update([
                'status' => 'Approved', 'approved_by' => $user->user_id, 'approved_at' => now(),
            ]);
            if ($isFinal && $review['recommendation'] === 'Regularize') {
                $regularId = DB::table('contract_types')->where('system_key', 'regular')->where('is_active', 1)->value('contract_type_id')
                    ?? DB::table('contract_types')->where('name', 'Regular')->value('contract_type_id');
                if ($regularId) {
                    DB::table('employees')->where('employee_id', $employee['employee_id'])->update(['contract_type_id' => $regularId]);
                }
                DB::table('employee_job_history')->insert([
                    'history_id' => (string) Str::uuid(), 'employee_id' => $employee['employee_id'],
                    'change_type' => 'Regularization', 'from_department_id' => $employee['department_id'],
                    'to_department_id' => $employee['department_id'], 'from_position_id' => $employee['position_id'],
                    'to_position_id' => $employee['position_id'], 'effective_date' => now()->toDateString(),
                    'remarks' => 'Passed probation', 'changed_by' => $user->user_id,
                ]);
            }
        });

        if ($isFinal && $review['recommendation'] === 'Regularize') {
            if (! empty($employee['user_id'])) {
                $this->notifier->user(
                    'employee', (string) $employee['user_id'], $employee['department_id'] ?? null,
                    'probation_reviews', $review['review_id'], 'You are now a regular employee',
                    'Congratulations on passing your probation!',
                );
            }

            return ['success', $employee['full_name'].' is now a Regular employee.', null];
        }
        if ($isFinal) {
            $type = DB::table('hr_separation_types')->where('system_key', 'end_of_contract')->where('is_active', 1)->value('name');
            $link = '/hr4/separation/requests.php?employee='.rawurlencode((string) $employee['employee_id']).'&type='.rawurlencode((string) $type);

            return ['warning', 'Approved: do not regularize. Start the separation (End of Contract) before the probation ends.', $link];
        }

        return ['success', 'Month-'.$review['review_month'].' review approved.', null];
    }

    /** @return array<int, array<mixed>> */
    public function list(User $user, string $tab): array
    {
        [$scopeSql, $scopeParams] = $this->access->scope($user, 'probation.review.approve') === 'all'
            ? ['1 = 1', []]
            : $this->access->scopeWhere($user, 'probation.review.submit', 'e');
        $query = DB::table('probation_reviews as r')->join('employees as e', 'e.employee_id', '=', 'r.employee_id')
            ->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->leftJoin('positions as p', 'p.position_id', '=', 'e.position_id')
            ->whereRaw($scopeSql, $scopeParams)->whereIn('e.status', [1, 2]);
        if ($tab === 'due') {
            $query->whereIn('r.status', ['Due', 'Returned'])->where('r.due_date', '<=', now()->addDays(30)->toDateString());
        } elseif ($tab === 'submitted') {
            $query->where('r.status', 'Submitted');
        }

        return $query->orderBy('r.due_date')->get([
            'r.*', DB::raw("CONCAT(e.first_name, ' ', e.last_name) AS name"),
            'e.hire_date', 'd.name as department_name', 'p.title as position_title',
        ])->map(static fn (object $row): array => (array) $row)->all();
    }

    /**
     * @param array<mixed> $employee
     * @return array<string, mixed>
     */
    public static function attendance(array $employee): array
    {
        return AttendanceSummary::since($employee, (string) ($employee['hire_date'] ?: now()->toDateString()));
    }
}
