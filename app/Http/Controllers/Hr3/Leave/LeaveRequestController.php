<?php

namespace App\Http\Controllers\Hr3\Leave;

use App\Exceptions\RuleViolation;
use App\Hr3\Leave\LeaveRequestService;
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
        $me = Me::of($request->user());
        abort_unless($leave && $leaves->visible($leave, (string) ($me['employee_id'] ?? ''), $access, $request->user()), 404);
        $path = $leaves->attachmentPath($leave, $uploads);

        return response()->file($path, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function index(Request $request, LeaveRequestService $leaves, Access $access, UploadStore $uploads): Response|RedirectResponse
    {
        $user = $request->user();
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

                    return redirect('/hr3/leave/assign-leave?id='.$newId)->with('success', $target === $employeeId ? 'Leave request sent to your approver.' : 'Leave filed and approved.');
                }
                if (in_array($action, ['approve', 'reject'], true)) {
                    $request->validate(['review_note' => ['nullable', 'string', 'max:500']]);
                    $leaves->decide($id, $action === 'approve', (string) $request->input('review_note', ''), $employeeId, $user, $access);

                    return $this->backTo($request, $id)->with('success', $action === 'approve' ? 'Leave request approved.' : 'Leave request rejected.');
                }
                if ($action === 'cancel') {
                    $request->validate(['cancel_reason' => ['nullable', 'string', 'max:500']]);
                    $leaves->cancel($id, (string) $request->input('cancel_reason', ''), $employeeId, $user, $access);

                    return $this->backTo($request, $id)->with('success', 'Leave request cancelled.');
                }
            } catch (RuleViolation $exception) {
                return back()->withInput()->with('danger', $exception->getMessage());
            }

            return back()->with('danger', 'Choose a valid leave action.');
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
        $types = $showForm ? DB::table('leave_types')->orderBy('leave_name')->get(['leave_type_id', 'leave_name', 'gender', 'balance_rule'])->map(fn ($t) => (array) $t)->all() : [];
        $selectedEmployee = (string) $request->query('employee', $employeeId);
        if ($showForm && ! $isApprover && $selectedEmployee === $employeeId) {
            $person = DB::table('employees')->where('employee_id', $employeeId)->first(['gender']);
            $types = array_values(array_filter($types, function (array $type) use ($employeeId, $person) {
                if ($type['gender'] !== 'Both' && strcasecmp((string) $type['gender'], (string) ($person->gender ?? '')) !== 0) {
                    return false;
                }
                if ($type['balance_rule'] !== 'yearly') {
                    return true;
                }
                $year = (int) now()->format('Y');
                $balance = DB::table('employee_leave_balance')->where('employee_id', $employeeId)->where('leave_type_id', $type['leave_type_id'])->where('year', $year)->first();
                if (! $balance) {
                    return false;
                }
                $pending = (float) DB::table('leave_requests')->where('employee_id', $employeeId)->where('leave_type_id', $type['leave_type_id'])->where('status', 'Pending')->where('balance_year', $year)->sum('total_days');

                return (float) $balance->total_days - (float) $balance->used_days - $pending > 0;
            }));
        }
        $employees = $showForm && $isApprover ? DB::table('employees as e')->whereIn('e.status', [1, 2])->when($access->scope($user, 'leave.approve') !== 'all', fn ($q) => $q->where('e.department_id', $me['department_id']))->orderBy('e.first_name')->get(['e.employee_id', 'e.first_name', 'e.last_name'])->map(fn ($e) => (array) $e)->all() : [];
        $canDecide = $view && $view['status'] === 'Pending' && $view['employee_id'] !== $employeeId && $access->can($user, 'leave.approve', $view);
        $canCancel = $view && in_array($view['status'], ['Pending', 'Approved'], true) && ($access->can($user, 'leave.approve', $view) || ($view['employee_id'] === $employeeId && ($view['status'] === 'Pending' || $view['start_date'] > now()->toDateString())));

        return Inertia::render('hr3/leave/assign-leave', [
            'view' => $view, 'mine' => $view && $view['employee_id'] === $employeeId, 'canDecide' => $canDecide, 'canCancel' => $canCancel,
            'isApprover' => $isApprover, 'canRequest' => $canRequest, 'tab' => $tab, 'tabs' => $tabs, 'requests' => $rows,
            'stats' => $summary['stats'], 'toApprove' => $summary['toApprove'], 'showForm' => $showForm,
            'types' => $types, 'employees' => $employees, 'balances' => $employeeId ? $leaves->balances($employeeId, (int) now()->format('Y')) : [],
            'selectedEmployee' => $selectedEmployee,
        ]);
    }

    private function backTo(Request $request, int $id): RedirectResponse
    {
        return $request->input('back') === 'list' ? redirect('/hr3/leave/assign-leave?tab='.urlencode((string) $request->input('tab', 'approve'))) : redirect('/hr3/leave/assign-leave?id='.$id);
    }
}
