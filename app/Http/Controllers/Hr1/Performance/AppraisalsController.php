<?php

namespace App\Http\Controllers\Hr1\Performance;

use App\Exceptions\RuleViolation;
use App\Hr1\Performance\AppraisalService;
use App\Hr1\Performance\AttendanceSummary;
use App\Models\User;
use App\Support\Access;
use App\Support\Lookups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AppraisalsController
{
    public function __construct(private AppraisalService $appraisals, private Access $access) {}

    public function legacy(Request $request): RedirectResponse
    {
        return to_route('hr1.performance.appraisals.index', $request->query());
    }

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $manageScope = $this->access->scope($user, 'performance.manage');
        $reviewScope = $this->access->scope($user, 'performance.review');
        abort_unless($manageScope !== null || $reviewScope !== null, 403);

        $appraisalId = $request->string('a')->trim()->toString();
        $appraisal = $appraisalId !== '' ? $this->appraisals->find($appraisalId) : null;
        if ($appraisalId !== '' && ! $appraisal) {
            abort(404);
        }
        $employee = $appraisal ? $this->appraisals->employee((string) $appraisal['employee_id']) : null;
        $target = $appraisal ? [
            'employee_id' => (string) $appraisal['employee_id'],
            'department_id' => (string) ($appraisal['department_id'] ?? ''),
            'assigned_employee_ids' => [],
        ] : null;
        if ($target) {
            abort_unless(
                $this->access->can($user, 'performance.review', $target)
                || $this->access->can($user, 'performance.manage', $target),
                403,
            );
        }
        $canReview = $target !== null
            && $this->access->can($user, 'performance.review', $target)
            && (string) $appraisal['employee_id'] !== (string) ($this->access->for($user)['employee_id'] ?? '');
        $cycleOpen = $appraisal && $appraisal['cycle_status'] === 'Open';

        if ($request->isMethod('post')) {
            return $this->act($request, $user, $appraisal, $employee, $target, $canReview, (bool) $cycleOpen);
        }

        $cycles = $this->appraisals->cycles();
        $cycle = AppraisalService::pickCycle($cycles, $request->string('cycle')->toString() ?: (string) ($appraisal['cycle_id'] ?? ''));
        $tab = $request->string('tab')->toString();
        if (! array_key_exists($tab, AppraisalService::TABS)) {
            $tab = $manageScope !== null && ! in_array($reviewScope, ['department', 'all'], true) ? 'hr' : 'all';
        }
        [$counts, $stats, $rows] = $cycle
            ? $this->appraisals->cycleData($user, $cycle, $tab)
            : [[], ['total' => 0, 'approved' => 0, 'avg' => null, 'ratings' => []], []];
        $attendance = $appraisal && ! empty($appraisal['attendance_summary'])
            ? (json_decode((string) $appraisal['attendance_summary'], true) ?: null)
            : ($employee ? AttendanceSummary::since($employee, (string) $appraisal['period_start']) : null);

        return Inertia::render('hr1/performance/appraisals', [
            'appraisal' => $appraisal,
            'employee' => $employee,
            'canReview' => $canReview,
            'canManage' => $manageScope !== null,
            'cycleOpen' => (bool) $cycleOpen,
            'cycles' => $cycles,
            'cycle' => $cycle,
            'rows' => $rows,
            'counts' => $counts,
            'stats' => $stats,
            'tabs' => array_map(static fn (array $item, string $key): array => ['key' => $key, 'label' => $item[0]], AppraisalService::TABS, array_keys(AppraisalService::TABS)),
            'tab' => $tab,
            'recommendations' => AppraisalService::RECOMMENDATIONS,
            'scores' => AppraisalService::SCORES,
            'cycleTypes' => Lookups::types('appraisal_cycle'),
            'attendance' => $attendance,
            'weightUsed' => $appraisal ? array_sum(array_column($appraisal['goals'], 'weight')) : 0,
            'employeeIsSelf' => $appraisal !== null && (string) $appraisal['employee_id'] === (string) ($this->access->for($user)['employee_id'] ?? ''),
        ]);
    }

    /**
     * @param array<string, mixed>|null $target
     * @param array<mixed>|null $appraisal
     * @param array<mixed>|null $employee
     */
    private function act(Request $request, User $user, ?array $appraisal, ?array $employee, ?array $target, bool $canReview, bool $cycleOpen): RedirectResponse
    {
        $input = $request->validate([
            'action' => ['required', 'string', 'in:create_cycle,close_cycle,add_goal,delete_goal,load_standard,send_self,submit_review,approve,return'],
            'a' => ['nullable', 'string', 'max:36'],
            'cycle' => ['nullable', 'string', 'max:36'],
        ]);
        $action = $input['action'];
        if ($action === 'create_cycle') {
            abort_unless($this->access->scope($user, 'performance.manage') !== null, 403);
            $cycle = $request->validate([
                'name' => ['required', 'string', 'max:100'], 'cycle_type' => ['required', 'string', 'max:100'],
                'period_start' => ['required', 'date_format:Y-m-d'], 'period_end' => ['required', 'date_format:Y-m-d'],
                'due_date' => ['required', 'date_format:Y-m-d'],
            ]);
            try {
                [$cycleId, $message] = $this->appraisals->createCycle(
                    $user, $cycle['name'], $cycle['cycle_type'], $cycle['period_start'], $cycle['period_end'], $cycle['due_date'],
                );

                return redirect('/hr1/performance/appraisals?cycle='.$cycleId)->with('success', $message);
            } catch (RuleViolation $exception) {
                return redirect('/hr1/performance/appraisals')->with('danger', $exception->getMessage());
            }
        }
        if ($action === 'close_cycle') {
            abort_unless($this->access->scope($user, 'performance.manage') !== null, 403);
            $closed = $this->appraisals->closeCycle((string) ($input['cycle'] ?? ''));

            return redirect('/hr1/performance/appraisals?cycle='.rawurlencode((string) ($input['cycle'] ?? '')))
                ->with($closed ? 'info' : 'warning', $closed ? $closed.' closed. Unfinished appraisals are now locked.' : 'This cycle is not open.');
        }
        abort_unless($appraisal && $employee && $target, 404);
        $url = '/hr1/performance/appraisals?'.http_build_query(array_filter([
            'a' => $appraisal['appraisal_id'], 'cycle' => $appraisal['cycle_id'], 'tab' => $request->input('tab'),
        ], static fn ($value): bool => $value !== null && $value !== ''));
        if (! $cycleOpen) {
            return redirect($url)->with('warning', __('This cycle is closed.'));
        }

        try {
            if (in_array($action, ['add_goal', 'delete_goal', 'load_standard', 'send_self'], true)) {
                abort_unless($canReview, 403, 'Only the employee’s manager (not the employee) can manage this appraisal.');
                if ($appraisal['status'] !== 'Goal setting') {
                    return redirect($url)->with('warning', __('Goals are locked after they are sent to the employee.'));
                }
                if ($action === 'add_goal') {
                    $goal = $request->validate([
                        'title' => ['required', 'string', 'max:150'], 'measure' => ['nullable', 'string', 'max:300'],
                        'weight' => ['required', 'integer', 'min:5', 'max:100'],
                    ]);
                    $this->appraisals->addGoal($appraisal, $goal['title'], (string) ($goal['measure'] ?? ''), (int) $goal['weight']);

                    return redirect($url)->with('success', __('Goal added.'));
                }
                if ($action === 'delete_goal') {
                    $goal = $request->validate(['goal' => ['required', 'string', 'max:36']]);
                    $this->appraisals->deleteGoal($appraisal['appraisal_id'], $goal['goal']);

                    return redirect($url)->with('info', __('Goal removed.'));
                }
                if ($action === 'load_standard') {
                    $this->appraisals->loadStandard($appraisal);

                    return redirect($url)->with('success', __('Standard hotel KPIs loaded. Edit them if this job needs different goals.'));
                }
                [$type, $message] = $this->appraisals->sendToEmployee($appraisal, $employee);

                return redirect($url)->with($type, $message);
            }

            if ($action === 'submit_review') {
                abort_unless($canReview, 403, 'Only the employee’s manager (not the employee) can rate this appraisal.');
                if (! in_array($appraisal['status'], ['Manager review', 'Returned'], true)) {
                    return redirect($url)->with('warning', __('This appraisal is not waiting for your rating.'));
                }
                $review = $request->validate([
                    'score' => ['nullable', 'array'], 'strengths' => ['required', 'string', 'max:3000'],
                    'improvements' => ['required', 'string', 'max:3000'], 'recommendation' => ['required', 'string', 'max:100'],
                ]);
                $message = $this->appraisals->submitReview(
                    $appraisal, $employee, $user, $review['score'] ?? [], $review['recommendation'], $review['strengths'], $review['improvements'],
                );

                return redirect($url)->with('success', $message);
            }

            abort_unless($this->access->can($user, 'performance.manage', $target), 403);
            if ($appraisal['status'] !== 'Submitted') {
                return redirect($url)->with('warning', __('This appraisal is not waiting for approval.'));
            }
            if (AppraisalService::isOwnDecision($appraisal, $user, $this->access->for($user)['employee_id'])) {
                return redirect($url)->with('danger', __('You rated this appraisal (or it is yours), so another HR approver must approve it.'));
            }
            if ($action === 'return') {
                $note = $request->validate(['return_note' => ['required', 'string', 'max:500']]);
                $this->appraisals->returnToManager($appraisal, $employee, $note['return_note']);

                return redirect($url)->with('info', __('Returned to the manager.'));
            }
            [$message, $link] = $this->appraisals->approve($appraisal, $employee, $user);

            return redirect($url)->with('success', $message)->with('nextStep', $link);
        } catch (RuleViolation $exception) {
            return redirect($url)->with('danger', $exception->getMessage());
        }
    }
}
