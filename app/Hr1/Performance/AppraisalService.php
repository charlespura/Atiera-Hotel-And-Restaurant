<?php

namespace App\Hr1\Performance;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Lookups;
use App\Support\Notifications\Notifier;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AppraisalService
{
    public const TABS = [
        'goals' => ['Needs goals', "a.status = 'Goal setting'"],
        'self' => ['With employee', "a.status = 'Self-review'"],
        'rate' => ['To rate', "a.status IN ('Manager review','Returned')"],
        'hr' => ['For HR approval', "a.status = 'Submitted'"],
        'done' => ['Approved', "a.status = 'Approved'"],
        'all' => ['All', '1 = 1'],
    ];

    public const RECOMMENDATIONS = ['None', 'Merit increase', 'Promotion', 'Training', 'Performance improvement plan'];

    public const SCORES = [5 => '5 · Outstanding', 4 => '4 · Exceeds', 3 => '3 · Meets', 2 => '2 · Needs improvement', 1 => '1 · Unsatisfactory'];

    public const NEXT_STEPS = [
        'Merit increase' => ['Next: file the salary increase in Compensation.', '/hr4/compensation/adjustments.php'],
        'Promotion' => ['Next: file the promotion in Compensation / 201 job history.', '/hr4/compensation/adjustments.php'],
        'Training' => ['Next: enroll the employee in a training session.', '/hr2/training/sessions.php'],
        'Performance improvement plan' => ['Next: set a follow-up with the manager and record competency gaps.', '/hr2/competency/assessments.php'],
    ];

    private const STANDARD_KPIS = [
        ['Guest service quality', 'Guest feedback and complaints; service standards followed', 30],
        ['Attendance and punctuality', 'Few lates and absences (HR3 attendance is attached)', 20],
        ['Job knowledge and productivity', 'Completes assigned work correctly and on time', 20],
        ['Teamwork and communication', 'Works well with co-workers and other departments', 15],
        ['Initiative and grooming', 'Suggests improvements; follows grooming and safety rules', 15],
    ];

    public function __construct(
        private Access $access,
        private Notifier $notifier,
        private AuditTrail $audit,
    ) {}

    /** @return array<mixed>|null */
    public function find(string $appraisalId): ?array
    {
        $row = DB::table('appraisals as a')
            ->join('appraisal_cycles as c', 'c.cycle_id', '=', 'a.cycle_id')
            ->join('employees as e', 'e.employee_id', '=', 'a.employee_id')
            ->where('a.appraisal_id', $appraisalId)
            ->first([
                'a.*', 'c.name as cycle_name', 'c.cycle_type', 'c.period_start', 'c.period_end',
                'c.due_date', 'c.status as cycle_status', 'a.cycle_id', 'e.department_id', 'e.user_id',
            ]);
        if (! $row) {
            return null;
        }

        $appraisal = (array) $row;
        $appraisal['goals'] = DB::table('appraisal_goals')->where('appraisal_id', $appraisalId)
            ->orderBy('sort_order')->orderBy('title')->get()->map(static fn (object $goal): array => (array) $goal)->all();

        return $appraisal;
    }

    /** @return array<mixed>|null */
    public function employee(string $employeeId): ?array
    {
        $row = DB::table('employees as e')
            ->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->leftJoin('positions as p', 'p.position_id', '=', 'e.position_id')
            ->where('e.employee_id', $employeeId)
            ->first([
                'e.*', DB::raw("CONCAT(e.first_name, ' ', e.last_name) AS full_name"),
                'd.name as department_name', 'p.title as position_title',
            ]);

        return $row ? (array) $row : null;
    }

    /** @return array{0: string, 1: string} */
    public function createCycle(User $user, string $name, string $type, ?string $start, ?string $end, ?string $due): array
    {
        if (trim($name) === '' || ! Lookups::typeIsActive('appraisal_cycle', $type) || ! $start || ! $end || ! $due) {
            throw new RuleViolation(__('Fill in the name, type, period and due date.'));
        }
        if ($end < $start || $due < $start) {
            throw new RuleViolation(__('The period end and due date must be after the period start.'));
        }

        $people = DB::table('employees as e')->leftJoin('contract_types as ct', 'ct.contract_type_id', '=', 'e.contract_type_id')
            ->whereIn('e.status', [1, 2])->whereRaw('COALESCE(ct.is_probationary, 0) = 0')->pluck('e.employee_id');
        $cycleId = (string) Str::uuid();
        try {
            DB::transaction(function () use ($cycleId, $name, $type, $start, $end, $due, $user, $people): void {
                DB::table('appraisal_cycles')->insert([
                    'cycle_id' => $cycleId, 'name' => trim($name), 'cycle_type' => $type,
                    'period_start' => $start, 'period_end' => $end, 'due_date' => $due,
                    'status' => 'Open', 'created_by' => $user->user_id,
                ]);
                foreach ($people as $employeeId) {
                    DB::table('appraisals')->insert([
                        'appraisal_id' => (string) Str::uuid(), 'cycle_id' => $cycleId, 'employee_id' => $employeeId,
                    ]);
                }
            });
        } catch (QueryException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'unique') || str_contains(strtolower($exception->getMessage()), 'duplicate')) {
                throw new RuleViolation(__('A cycle with this name already exists.'));
            }
            throw $exception;
        }

        $this->audit->log('appraisal_cycle_opened', ['cycle' => $name, 'employees' => $people->count()]);

        return [$cycleId, trim($name).' opened for '.$people->count().' regular employee(s). Managers can now set KPI goals.'];
    }

    public function closeCycle(string $cycleId): ?string
    {
        $cycle = DB::table('appraisal_cycles')->where('cycle_id', $cycleId)->first();
        if (! $cycle || $cycle->status !== 'Open') {
            return null;
        }
        DB::table('appraisal_cycles')->where('cycle_id', $cycleId)->update(['status' => 'Closed', 'closed_at' => now()]);
        $this->audit->log('appraisal_cycle_closed', ['cycle' => $cycle->name]);

        return (string) $cycle->name;
    }

    /** @param array<mixed> $appraisal */
    public function addGoal(array $appraisal, string $title, string $measure, int $weight): void
    {
        $usedWeight = array_sum(array_column($appraisal['goals'], 'weight'));
        $title = trim($title);
        if ($title === '' || $weight < 5 || $weight > 100) {
            throw new RuleViolation(__('Give the goal a title and a weight from 5 to 100%.'));
        }
        if ($usedWeight + $weight > 100) {
            throw new RuleViolation(__('Weights cannot go over 100%. :value1% is left.', ['value1' => 100 - $usedWeight]));
        }
        DB::table('appraisal_goals')->insert([
            'goal_id' => (string) Str::uuid(), 'appraisal_id' => $appraisal['appraisal_id'],
            'title' => mb_substr($title, 0, 150), 'measure' => mb_substr(trim($measure), 0, 300) ?: null,
            'weight' => $weight, 'sort_order' => count($appraisal['goals']) + 1,
        ]);
    }

    public function deleteGoal(string $appraisalId, string $goalId): void
    {
        DB::table('appraisal_goals')->where('goal_id', $goalId)->where('appraisal_id', $appraisalId)->delete();
    }

    /** @param array<mixed> $appraisal */
    public function loadStandard(array $appraisal): void
    {
        if ($appraisal['goals'] !== []) {
            throw new RuleViolation(__('Remove the existing goals first.'));
        }
        foreach (self::STANDARD_KPIS as $index => [$title, $measure, $weight]) {
            DB::table('appraisal_goals')->insert([
                'goal_id' => (string) Str::uuid(), 'appraisal_id' => $appraisal['appraisal_id'],
                'title' => $title, 'measure' => $measure, 'weight' => $weight, 'sort_order' => $index + 1,
            ]);
        }
    }

    /**
     * @param array<mixed> $appraisal
     * @param array<mixed> $employee
     * @return array{0: string, 1: string}
     */
    public function sendToEmployee(array $appraisal, array $employee): array
    {
        $usedWeight = array_sum(array_column($appraisal['goals'], 'weight'));
        if ($appraisal['goals'] === [] || $usedWeight !== 100) {
            throw new RuleViolation(__('Goal weights must add up to exactly 100% (now :value1%).', ['value1' => $usedWeight]));
        }
        if (! empty($employee['user_id'])) {
            DB::table('appraisals')->where('appraisal_id', $appraisal['appraisal_id'])->update(['status' => 'Self-review']);
            $this->notifier->user(
                'employee', (string) $employee['user_id'], $employee['department_id'] ?? null,
                'my_appraisal', $appraisal['appraisal_id'], 'Your self-review is open',
                $appraisal['cycle_name'].': rate yourself on your goals before '.Carbon::parse($appraisal['due_date'])->format('M j').'.',
                true, true,
            );

            return ['success', 'Sent to '.$employee['full_name'].' for self-review.'];
        }
        DB::table('appraisals')->where('appraisal_id', $appraisal['appraisal_id'])->update(['status' => 'Manager review']);

        return ['info', $employee['full_name'].' has no staff account, so the self-review was skipped. You can rate now.'];
    }

    /**
     * @param array<mixed> $appraisal
     * @param array<mixed> $employee
     * @param array<mixed> $scores
     */
    public function submitReview(array $appraisal, array $employee, User $user, array $scores, string $recommendation, string $strengths, string $improvements): string
    {
        $goals = $appraisal['goals'];
        foreach ($goals as &$goal) {
            $value = (int) ($scores[$goal['goal_id']] ?? 0);
            $goal['manager_score'] = $value >= 1 && $value <= 5 ? $value : null;
        }
        unset($goal);
        $score = self::weightedScore($goals);
        if ($score === null || ! in_array($recommendation, self::RECOMMENDATIONS, true) || trim($strengths) === '' || trim($improvements) === '') {
            throw new RuleViolation(__('Rate every goal and fill in strengths, areas to improve and a recommendation.'));
        }
        $summary = AttendanceSummary::since($employee, (string) $appraisal['period_start']);
        DB::transaction(function () use ($goals, $appraisal, $score, $recommendation, $summary, $user, $strengths, $improvements): void {
            foreach ($goals as $goal) {
                DB::table('appraisal_goals')->where('goal_id', $goal['goal_id'])->where('appraisal_id', $appraisal['appraisal_id'])
                    ->update(['manager_score' => $goal['manager_score']]);
            }
            DB::table('appraisals')->where('appraisal_id', $appraisal['appraisal_id'])->update([
                'final_score' => $score, 'overall_rating' => self::ratingLabel($score),
                'strengths' => mb_substr(trim($strengths), 0, 3000), 'improvements' => mb_substr(trim($improvements), 0, 3000),
                'recommendation' => $recommendation, 'attendance_summary' => json_encode($summary),
                'reviewed_by' => $user->user_id, 'submitted_at' => now(), 'return_note' => null, 'status' => 'Submitted',
            ]);
        });
        $this->notifier->permission(
            'performance.manage', $appraisal['department_id'] ?? null, 'appraisals', $appraisal['appraisal_id'],
            'Appraisal ready for approval', $employee['full_name'].' · '.$appraisal['cycle_name'].' · score '.number_format($score, 2),
        );

        return 'Rating submitted to HR for approval. Score: '.number_format($score, 2).' ('.self::ratingLabel($score).').';
    }

    /** @param array<mixed> $goals */
    public static function weightedScore(array $goals, string $field = 'manager_score'): ?float
    {
        $total = 0;
        $weights = 0;
        foreach ($goals as $goal) {
            if (($goal[$field] ?? null) === null || $goal[$field] === '') {
                return null;
            }
            $total += (int) $goal[$field] * (int) $goal['weight'];
            $weights += (int) $goal['weight'];
        }

        return $weights > 0 ? round($total / $weights, 2) : null;
    }

    public static function ratingLabel(?float $score): string
    {
        if ($score === null) {
            return '—';
        }

        return match (true) {
            $score >= 4.5 => 'Outstanding',
            $score >= 3.5 => 'Exceeds expectations',
            $score >= 2.5 => 'Meets expectations',
            $score >= 1.5 => 'Needs improvement',
            default => 'Unsatisfactory',
        };
    }

    /** @param array<mixed> $appraisal */
    public static function isOwnDecision(array $appraisal, User $user, ?string $employeeId): bool
    {
        return (string) ($appraisal['reviewed_by'] ?? '') === $user->user_id
            || (string) $appraisal['employee_id'] === (string) $employeeId;
    }

    /**
     * @param array<mixed> $appraisal
     * @param array<mixed> $employee
     */
    public function returnToManager(array $appraisal, array $employee, string $note): void
    {
        $note = trim($note);
        if ($note === '') {
            throw new RuleViolation(__('Tell the manager what to fix.'));
        }
        $note = mb_substr($note, 0, 500);
        DB::table('appraisals')->where('appraisal_id', $appraisal['appraisal_id'])->update(['status' => 'Returned', 'return_note' => $note]);
        if (! empty($appraisal['reviewed_by'])) {
            $this->notifier->user('employee', (string) $appraisal['reviewed_by'], $employee['department_id'] ?? null,
                'appraisals', $appraisal['appraisal_id'], 'Appraisal returned', $employee['full_name'].': '.$note);
        }
    }

    /**
     * @param array<mixed> $appraisal
     * @param array<mixed> $employee
     * @return array{0: string, 1: ?string}
     */
    public function approve(array $appraisal, array $employee, User $user): array
    {
        DB::table('appraisals')->where('appraisal_id', $appraisal['appraisal_id'])->update([
            'status' => 'Approved', 'approved_by' => $user->user_id, 'approved_at' => now(),
        ]);
        $this->audit->log('appraisal_approved', [
            'employee' => $employee['employee_code'] ?: $employee['employee_id'],
            'cycle' => $appraisal['cycle_name'], 'score' => $appraisal['final_score'],
        ], ['target_user_id' => $employee['user_id'] ?: null]);
        if (! empty($employee['user_id'])) {
            $this->notifier->user('employee', (string) $employee['user_id'], $employee['department_id'] ?? null,
                'my_appraisal', $appraisal['appraisal_id'], 'Your appraisal result is ready',
                $appraisal['cycle_name'].': '.$appraisal['overall_rating'].'. Open it to read and acknowledge.');
        }
        $next = self::NEXT_STEPS[$appraisal['recommendation'] ?? ''] ?? null;

        return ['Appraisal approved. '.($next[0] ?? ''), $next[1] ?? null];
    }

    /** @return array<int, array<mixed>> */
    public function cycles(): array
    {
        return DB::table('appraisal_cycles')->orderByDesc('period_start')->orderByDesc('created_at')
            ->get()->map(static fn (object $cycle): array => (array) $cycle)->all();
    }

    /**
     * @param array<mixed> $cycles
     * @return array<mixed>
     */
    public static function pickCycle(array $cycles, string $cycleId): ?array
    {
        $picked = null;
        foreach ($cycles as $cycle) {
            if ($cycle['cycle_id'] === $cycleId || ($cycleId === '' && $cycle['status'] === 'Open' && $picked === null)) {
                $picked = $cycle;
            }
        }

        return $picked ?? $cycles[0] ?? null;
    }

    /**
     * @param array<mixed> $cycle
     * @return array{0: array<string, int>, 1: array<string, mixed>, 2: array<int, array<string, mixed>>}
     */
    public function cycleData(User $user, array $cycle, string $tab): array
    {
        [$scopeSql, $scopeParams] = $this->access->scope($user, 'performance.manage') === 'all'
            ? ['1 = 1', []]
            : $this->access->scopeWhere($user, 'performance.review', 'e');
        $base = DB::table('appraisals as a')->join('employees as e', 'e.employee_id', '=', 'a.employee_id')
            ->where('a.cycle_id', $cycle['cycle_id'])->whereRaw($scopeSql, $scopeParams);
        $counts = [];
        foreach ((clone $base)->selectRaw('a.status, COUNT(*) AS total')->groupBy('a.status')->get() as $row) {
            $counts[(string) $row->status] = (int) $row->total;
        }
        $stats = [
            'total' => array_sum($counts), 'approved' => $counts['Approved'] ?? 0,
            'avg' => (clone $base)->where('a.status', 'Approved')->avg('a.final_score'),
            'ratings' => [],
        ];
        foreach ((clone $base)->where('a.status', 'Approved')->selectRaw('a.overall_rating, COUNT(*) AS total')
            ->groupBy('a.overall_rating')->get() as $row) {
            $stats['ratings'][(string) $row->overall_rating] = (int) $row->total;
        }
        $rows = (clone $base)->join('appraisal_cycles as c', 'c.cycle_id', '=', 'a.cycle_id')
            ->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->leftJoin('positions as p', 'p.position_id', '=', 'e.position_id')
            ->whereRaw(self::TABS[$tab][1])
            ->select([
                'a.appraisal_id', 'a.status', 'a.final_score', 'a.overall_rating', 'a.acknowledged_at', 'a.employee_id',
                'e.first_name', 'e.last_name', 'd.name as department_name', 'p.title as position_title',
            ])
            ->selectSub(DB::table('appraisal_goals as g')->selectRaw('COUNT(*)')
                ->whereColumn('g.appraisal_id', 'a.appraisal_id'), 'goal_count')
            ->orderBy('d.name')->orderBy('e.first_name')->orderBy('e.last_name')->get()
            ->map(static function (object $row): array {
                $data = (array) $row;
                $data['name'] = trim($data['first_name'].' '.$data['last_name']);
                unset($data['first_name'], $data['last_name']);

                return $data;
            })->all();

        return [$counts, $stats, $rows];
    }

    /** @param array<mixed> $counts */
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
