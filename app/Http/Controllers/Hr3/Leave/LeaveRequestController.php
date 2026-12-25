<?php

namespace App\Http\Controllers\Hr3\Leave;

use App\Exceptions\RuleViolation;
use App\Hr3\Leave\LeaveRequestService;
use App\Models\User;
use App\Support\Access;
use App\Support\Files\UploadStore;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

final class LeaveRequestController
{
    public function legacy(Request $request): SymfonyRedirectResponse
    {
        return redirect('/hr3/leave/assign-leave'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function attachment(int $id, LeaveRequestService $leaves, UploadStore $uploads, Access $access, Request $request): BinaryFileResponse
    {
        $leave = $leaves->find($id);
        $me = Me::of(User::signedIn($request));
        abort_unless($leave && $leaves->visible($leave, (string) ($me['employee_id'] ?? ''), $access, User::signedIn($request)), 404);
        $path = $leaves->attachmentPath($leave, $uploads);

        return response()->file($path, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function index(Request $request, LeaveRequestService $leaves, Access $access, UploadStore $uploads): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        $me = Me::of($user);
        $employeeId = (string) ($me['employee_id'] ?? '');
        $isApprover = in_array($access->scope($user, 'leave.approve'), ['department', 'all'], true);
        $canRequest = $access->can($user, 'leave.request');
        abort_unless($canRequest || $isApprover, 403);
        Gate::authorize($canRequest ? 'leave.request' : 'leave.approve');

        if ($request->isMethod('post')) {
            $action = (string) $request->input('action');
            $id = (int) $request->input('leave_request_id', 0);
            try {
                if ($action === 'file') {
                    $data = $request->validate([
                        'employee_id' => ['nullable', 'string', 'max:36'], 'leave_type_id' => ['required', 'integer', 'min:1'],
                        'start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['required', 'date_format:Y-m-d'],
                        'half_day' => ['nullable', 'in:AM,PM'], 'reason' => ['nullable', 'string', 'max:1000'],
                        'attachment' => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
                    ]);
                    $target = (string) ($data['employee_id'] ?? $employeeId);
                    $targetRow = DB::table('employees')->where('employee_id', $target)->first();
                    abort_unless($targetRow && ($target === $employeeId ? $canRequest : $access->can($user, 'leave.approve', ['employee_id' => $target, 'department_id' => $targetRow->department_id])), 403);
                    $file = $request->file('attachment');
                    $stored = $file ? $uploads->store($file, 'leave', ['pdf', 'jpg', 'jpeg', 'png']) : null;
                    if ($stored) {
                        $stored = 'private:'.$stored;
                    }
                    $newId = $leaves->file($data + ['employee_id' => $target], (string) $user->user_id, $employeeId, $target !== $employeeId, $stored);

                    return redirect('/hr3/leave/assign-leave?id='.$newId)->with('success', ($target === $employeeId ? __('Leave request sent to your approver.') : __('Leave filed and approved.')));
                }
                if (in_array($action, ['approve', 'reject'], true)) {
                    $request->validate(['review_note' => ['nullable', 'string', 'max:500']]);
                    $leaves->decide($id, $action === 'approve', (string) $request->input('review_note', ''), $employeeId, $user, $access);

                    return $this->backTo($request, $id)->with('success', ($action === 'approve' ? __('Leave request approved.') : __('Leave request rejected.')));
                }
                if ($action === 'cancel') {
                    $request->validate(['cancel_reason' => ['nullable', 'string', 'max:500']]);
                    $leaves->cancel($id, (string) $request->input('cancel_reason', ''), $employeeId, $user, $access);

                    return $this->backTo($request, $id)->with('success', __('Leave request cancelled.'));
                }
            } catch (RuleViolation $exception) {
                return back()->withInput()->with('danger', $exception->getMessage());
            }

            return back()->with('danger', __('Choose a valid leave action.'));
        }

        $id = (int) $request->query('id', 0);
        $view = $id ? $leaves->find($id) : null;
        abort_if($id && (! $view || ! $leaves->visible($view, $employeeId, $access, $user)), 403);
        $tabs = [];
        if ($canRequest && $employeeId !== '') {
            $tabs['mine'] = 'My leave';
        }
        if ($isApprover) {
            $tabs['approve'] = 'To approve';
            $tabs['all'] = 'All requests';
        }
        $tab = in_array($request->query('tab'), array_keys($tabs), true) ? $request->query('tab') : (array_key_first($tabs) ?? 'mine');
        $summary = $isApprover ? $leaves->summary($user, $access, $employeeId) : ['toApprove' => 0, 'stats' => []];
        $rows = $view ? [] : $leaves->requests($tab, $employeeId, $user, $access);
        foreach ($rows as &$row) {
            $row['days_text'] = LeaveRequestService::daysText($row);
        }
        unset($row);
        if ($view) {
            $view['days_text'] = LeaveRequestService::daysText($view);
        }
        $showForm = ! $view && $request->boolean('new');
        $employees = $showForm && $isApprover ? DB::table('employees as e')->whereIn('e.status', [1, 2])->when($access->scope($user, 'leave.approve') !== 'all', fn ($q) => $q->where('e.department_id', $me['department_id']))->orderBy('e.first_name')->get(['e.employee_id', 'e.first_name', 'e.last_name'])->map(fn ($e) => (array) $e)->all() : [];
        $selectedEmployee = (string) $request->query('employee', $employeeId);
        if (! $isApprover || ! in_array($selectedEmployee, array_column($employees, 'employee_id'), true)) {
            $selectedEmployee = $employeeId;
        }
        $year = (int) now()->format('Y');
        $types = $showForm && $selectedEmployee !== '' ? $leaves->typeOptions($selectedEmployee, $year) : [];
        $balanceOf = $showForm ? $selectedEmployee : $employeeId;
        $canDecide = $view && $view['status'] === 'Pending' && $view['employee_id'] !== $employeeId && $access->can($user, 'leave.approve', $view);
        $canCancel = $view && in_array($view['status'], ['Pending', 'Approved'], true) && ($access->can($user, 'leave.approve', $view) || ($view['employee_id'] === $employeeId && ($view['status'] === 'Pending' || $view['start_date'] > now()->toDateString())));

        return Inertia::render('hr3/leave/assign-leave', [
            'view' => $view, 'mine' => $view && $view['employee_id'] === $employeeId, 'canDecide' => $canDecide, 'canCancel' => $canCancel,
            'isApprover' => $isApprover, 'canRequest' => $canRequest, 'tab' => $tab, 'tabs' => $tabs, 'requests' => $rows,
            'stats' => $summary['stats'], 'toApprove' => $summary['toApprove'], 'showForm' => $showForm,
            'types' => $types, 'employees' => $employees, 'balances' => $balanceOf ? $leaves->balances($balanceOf, $year) : [],
            'selectedEmployee' => $selectedEmployee,
        ]);
    }

    private function backTo(Request $request, int $id): RedirectResponse
    {
        return $request->input('back') === 'list' ? redirect('/hr3/leave/assign-leave?tab='.urlencode((string) $request->input('tab', 'approve'))) : redirect('/hr3/leave/assign-leave?id='.$id);
    }
}
