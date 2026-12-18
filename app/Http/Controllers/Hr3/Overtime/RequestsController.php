<?php

namespace App\Http\Controllers\Hr3\Overtime;

use App\Exceptions\RuleViolation;
use App\Hr3\Overtime\OvertimeRequestService;
use App\Hr3\Overtime\TimeRequestSupport;
use App\Models\User;
use App\Support\Access;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RequestsController
{
    private const BASE = '/hr3/overtime/requests';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, OvertimeRequestService $overtime, Access $access, Settings $settings): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $canRequest = $access->can($user, 'overtime.request');
        $canApprove = $access->can($user, 'overtime.approve');
        abort_unless($canRequest || $canApprove, 403);
        $employeeId = (string) ($access->for($user)['employee_id'] ?? '');

        if ($request->isMethod('post')) {
            $action = $request->validate([
                'action' => ['required', 'in:request,cancel,approve,reject'],
            ])['action'];
            $back = self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : '');
            try {
                if ($action === 'request') {
                    abort_unless($canRequest, 403);
                    $data = $request->validate([
                        'work_date' => ['required', 'date_format:Y-m-d'],
                        'start_time' => ['required', 'date_format:H:i'],
                        'end_time' => ['required', 'date_format:H:i'],
                        'reason' => ['required', 'string', 'max:500'],
                    ]);
                    $message = $overtime->file($user, $data['work_date'], $data['start_time'], $data['end_time'], $data['reason']);
                } elseif ($action === 'cancel') {
                    $data = $request->validate(['request_id' => ['required', 'string', 'max:36']]);
                    $message = $overtime->cancel($user, $data['request_id']);
                } else {
                    $data = $request->validate([
                        'request_id' => ['required', 'string', 'max:36'],
                        'review_note' => ['nullable', 'string', 'max:500'],
                    ]);
                    $pending = $overtime->findPending($data['request_id']);
                    if (! $pending) {
                        throw new RuleViolation(__('This request is no longer pending.'));
                    }
                    $message = $overtime->decide($user, $pending, $action, (string) ($data['review_note'] ?? ''));
                }

                return redirect($back)->with('success', $message);
            } catch (RuleViolation $exception) {
                return redirect($back)->withInput()->with('danger', $exception->getMessage());
            }
        }

        $queryDate = $request->query('work_date');
        $workDate = is_string($queryDate) && CarbonImmutable::canBeCreatedFromFormat($queryDate, '!Y-m-d')
            ? $queryDate
            : now()->toDateString();

        return Inertia::render('hr3/overtime/requests', [
            'canRequest' => $canRequest,
            'canApprove' => $canApprove,
            'employeeId' => $employeeId,
            'workDate' => $workDate,
            'today' => now()->toDateString(),
            'minDate' => now()->subDays(TimeRequestSupport::MAX_DAYS_BACK)->toDateString(),
            'maxDate' => now()->addDays(TimeRequestSupport::MAX_DAYS_AHEAD)->toDateString(),
            'mine' => $canRequest && $employeeId !== '' ? $overtime->mine($employeeId) : [],
            'myMonth' => $employeeId !== '' ? $overtime->approvedThisMonth($employeeId) : 0,
            'queue' => $canApprove ? $overtime->queue($user) : [],
            'decided' => $canApprove ? $overtime->decided($user) : [],
            'multiplier' => (float) $settings->get('overtime_multiplier', 1.25),
            'approvalNeeded' => (int) $settings->get('overtime_requires_approval', 0) >= 1,
        ]);
    }
}
