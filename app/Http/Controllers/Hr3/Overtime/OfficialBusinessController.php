<?php

namespace App\Http\Controllers\Hr3\Overtime;

use App\Exceptions\RuleViolation;
use App\Hr3\Overtime\OfficialBusinessService;
use App\Hr3\Overtime\TimeRequestSupport;
use App\Models\User;
use App\Support\Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class OfficialBusinessController
{
    private const BASE = '/hr3/overtime/official-business';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, OfficialBusinessService $business, Access $access): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $canRequest = $access->can($user, 'ob.request');
        $canApprove = $access->can($user, 'ob.approve');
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
                        'whole_day' => ['nullable', 'boolean'],
                        'start_time' => ['nullable', 'date_format:H:i'],
                        'end_time' => ['nullable', 'date_format:H:i'],
                        'destination' => ['required', 'string', 'max:200'],
                        'purpose' => ['required', 'string', 'max:500'],
                    ]);
                    $message = $business->file(
                        $user,
                        $data['work_date'],
                        (bool) ($data['whole_day'] ?? false),
                        (string) ($data['start_time'] ?? ''),
                        (string) ($data['end_time'] ?? ''),
                        $data['destination'],
                        $data['purpose'],
                    );
                } elseif ($action === 'cancel') {
                    $data = $request->validate(['request_id' => ['required', 'string', 'max:36']]);
                    $message = $business->cancel($user, $data['request_id']);
                } else {
                    $data = $request->validate([
                        'request_id' => ['required', 'string', 'max:36'],
                        'review_note' => ['nullable', 'string', 'max:500'],
                    ]);
                    $pending = $business->findPending($data['request_id']);
                    if (! $pending) {
                        throw new RuleViolation(__('This request is no longer pending.'));
                    }
                    $message = $business->decide($user, $pending, $action, (string) ($data['review_note'] ?? ''));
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

        return Inertia::render('hr3/overtime/official-business', [
            'canRequest' => $canRequest,
            'canApprove' => $canApprove,
            'employeeId' => $employeeId,
            'workDate' => $workDate,
            'today' => now()->toDateString(),
            'minDate' => now()->subDays(TimeRequestSupport::MAX_DAYS_BACK)->toDateString(),
            'maxDate' => now()->addDays(TimeRequestSupport::MAX_DAYS_AHEAD)->toDateString(),
            'mine' => $canRequest && $employeeId !== '' ? $business->mine($employeeId) : [],
            'queue' => $canApprove ? $business->queue($user) : [],
            'decided' => $canApprove ? $business->decided($user) : [],
        ]);
    }
}
