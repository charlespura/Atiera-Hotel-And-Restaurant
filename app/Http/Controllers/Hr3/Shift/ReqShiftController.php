<?php

namespace App\Http\Controllers\Hr3\Shift;

use App\Hr3\Shift\ShiftRequestService;
use App\Models\User;
use App\Support\Access;
use App\Support\ListPage;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ReqShiftController
{
    private const BASE = '/hr3/shift/req-shift';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ShiftRequestService $service, Access $access): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employeeId = (string) ($access->for($user)['employee_id'] ?? '');
        $manageScope = $access->scope($user, 'schedule.manage');
        $isApprover = in_array($manageScope, ['department', 'all'], true);
        abort_unless($access->scope($user, 'schedule.request') !== null || $isApprover, 403);

        if ($request->isMethod('post')) {
            $input = $request->validate([
                'action' => ['required', 'in:file,approve,reject,peer_accept,peer_decline,cancel'],
                'request_id' => ['nullable', 'string', 'max:36'],
                'request_ids' => ['nullable', 'array', 'max:200'],
                'request_ids.*' => ['string', 'max:36'],
                'employee_id' => ['nullable', 'string', 'max:36'],
                'request_type' => ['nullable', 'string', 'max:32'],
                'request_date' => ['nullable', 'date_format:Y-m-d'],
                'other_date' => ['nullable', 'date_format:Y-m-d'],
                'shift_id' => ['nullable', 'string', 'max:36'],
                'swap_employee_id' => ['nullable', 'string', 'max:36'],
                'notes' => ['nullable', 'string', 'max:1000'],
                'review_note' => ['nullable', 'string', 'max:500'],
                'back' => ['nullable', 'in:list'],
                'tab' => ['nullable', 'in:mine,approve,all'],
            ]);
            $requestId = (string) ($input['request_id'] ?? '');
            $result = match ((string) $input['action']) {
                'file' => $service->file($user, $isApprover ? (string) ($input['employee_id'] ?? '') : $employeeId, $input),
                'approve' => $service->decide($user, $requestId, true, (string) ($input['review_note'] ?? '')),
                'reject' => $service->decide($user, $requestId, false, (string) ($input['review_note'] ?? '')),
                'peer_accept' => $service->peer($user, $requestId, true),
                'peer_decline' => $service->peer($user, $requestId, false),
                'cancel' => $service->cancel(
                    $user,
                    array_values(array_filter(
                        array_map('strval', (array) ($input['request_ids'] ?? [$requestId])),
                        static fn (string $id): bool => $id !== '',
                    )),
                ),
                default => abort(422, 'Invalid shift request action.'),
            };
            $message = $result['message'].(! empty($result['warnings']) ? ' '.implode(' ', $result['warnings']) : '');
            $tab = (string) ($input['tab'] ?? 'mine');
            $backToList = ($input['back'] ?? '') === 'list' || $requestId === '' || $input['action'] === 'file';

            return redirect($backToList ? self::BASE.'?tab='.rawurlencode($tab) : self::BASE.'?id='.rawurlencode($requestId))
                ->with($result['ok'] ? 'success' : 'warning', $message);
        }

        $id = $request->string('id')->trim()->toString();
        $tab = $request->string('tab')->trim()->toString();
        $tab = in_array($tab, ['mine', 'approve', 'all'], true) ? $tab : 'mine';
        if (! $isApprover) {
            $tab = 'mine';
        }

        $mine = $service->counts('mine', $user, $employeeId);
        $tabs = ['mine' => ['label' => 'My requests', 'count' => array_sum($mine)]];
        if ($isApprover) {
            $tabs['approve'] = ['label' => 'To approve', 'count' => array_sum($service->counts('approve', $user, $employeeId))];
            $tabs['all'] = ['label' => 'All requests', 'count' => null];
        }
        $counts = array_replace(['pending' => 0, 'approved' => 0, 'rejected' => 0],
            array_intersect_key($isApprover ? $service->counts('all', $user, $employeeId) : $mine, ['pending' => 0, 'approved' => 0, 'rejected' => 0]));
        $list = $service->list($tab, $user, $employeeId, ListPage::from($request));

        $view = null;
        if ($id !== '') {
            $view = $service->find($id);
            abort_unless($view && $service->visible($user, $view, $employeeId), 403);
        }
        $list['rows'] = array_map(fn (array $row): array => $this->actions($user, $access, $row, $employeeId, $isApprover), $list['rows']);
        if ($view !== null) {
            $view = $this->actions($user, $access, $view, $employeeId, $isApprover);
        }

        return Inertia::render('hr3/shift/req-shift', [
            'counts' => $counts,
            'coworkers' => $service->coworkers($employeeId),
            'csrfToken' => $request->session()->token(),
            'employees' => $isApprover ? $service->employees($user) : [],
            'employeeId' => $employeeId,
            'isApprover' => $isApprover,
            'maxDate' => CarbonImmutable::today()->addDays(60)->toDateString(),
            'minDate' => CarbonImmutable::today()->toDateString(),
            'requestTypes' => $service->requestTypes(),
            'list' => $list,
            'shifts' => $service->activeShifts(),
            'tab' => $tab,
            'tabs' => $tabs,
            'view' => $view,
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function actions(User $user, Access $access, array $row, string $employeeId, bool $isApprover): array
    {
        $canManage = $isApprover && (string) $row['employee_id'] !== $employeeId
            && $access->can($user, 'schedule.manage', $row);
        $row['canPeer'] = (string) ($row['swap_employee_id'] ?? '') === $employeeId && ($row['peer_status'] ?? null) === 'Pending';
        $row['canReview'] = $canManage && strtolower((string) $row['status']) === 'pending';
        $row['waitsForPeer'] = ShiftRequestService::waitsForPeer($row);
        $row['canCancel'] = strtolower((string) $row['status']) === 'pending'
            && ((string) $row['employee_id'] === $employeeId || $canManage);

        return $row;
    }
}
