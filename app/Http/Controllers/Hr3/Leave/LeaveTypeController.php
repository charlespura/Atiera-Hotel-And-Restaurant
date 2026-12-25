<?php

namespace App\Http\Controllers\Hr3\Leave;

use App\Exceptions\RuleViolation;
use App\Hr3\Leave\LeaveTypeService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

final class LeaveTypeController
{
    public function legacy(Request $request): SymfonyRedirectResponse
    {
        return redirect('/hr3/leave/leave-type'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, LeaveTypeService $leaveTypes, Access $access): Response|RedirectResponse
    {
        abort_unless(in_array($access->scope(User::signedIn($request), 'leave.approve'), ['department', 'all'], true), 403);
        Gate::authorize('leave.approve');
        $canManage = $access->scope(User::signedIn($request), 'leave.balance.manage') === 'all';
        $edit = $request->string('edit')->trim()->toString();

        if ($request->isMethod('post')) {
            abort_unless($canManage, 403, 'Only HR can change leave types.');
            $action = $request->string('action')->toString();
            $id = (int) $request->input('leave_type_id', 0);
            try {
                if ($action === 'save') {
                    $input = $request->validate([
                        'leave_type_id' => ['nullable', 'integer', 'min:0'],
                        'leave_name' => ['nullable', 'string', 'max:100'],
                        'description' => ['nullable', 'string', 'max:1000'],
                        'max_days_per_year' => ['nullable', 'numeric', 'min:0'],
                        'gender' => ['nullable', 'in:Both,Male,Female'],
                        'is_paid' => ['nullable', 'in:0,1'],
                        'balance_rule' => ['nullable', 'in:yearly,per_event,none'],
                        'count_rule' => ['nullable', 'in:work_days,calendar_days'],
                        'min_service_months' => ['nullable', 'numeric', 'min:0'],
                        'max_events' => ['nullable', 'numeric', 'min:0'],
                        'carry_over_max' => ['nullable', 'numeric', 'min:0'],
                        'attachment_after_days' => ['nullable', 'numeric', 'min:0'],
                        'notice_days' => ['nullable', 'numeric', 'min:0'],
                        'convertible' => ['nullable', 'boolean'],
                    ]);
                    [, $added] = $leaveTypes->save($id, LeaveTypeService::clean($input));

                    return back()->with('success', ($added ? __('Leave type added. Give employees a balance in Credits and leave year when it needs one.') : __('Leave type updated.')));
                }
                if ($action === 'delete') {
                    $leaveTypes->delete($id);

                    return back()->with('success', __('Leave type deleted.'));
                }
            } catch (RuleViolation $exception) {
                return back()->withInput()->with('danger', $exception->getMessage());
            } catch (UniqueConstraintViolationException) {
                return back()->withInput()->with('danger', __('A leave type with that name already exists.'));
            }

            return back()->with('warning', __('Choose a valid action.'));
        }

        $editing = $canManage && $edit !== ''
            ? ($edit === 'new' ? [] : $leaveTypes->find((int) $edit))
            : null;

        return Inertia::render('hr3/leave/leave-type', [
            'types' => $leaveTypes->all(), 'canManage' => $canManage, 'editing' => $editing,
            'balanceRules' => LeaveTypeService::BALANCE_RULES, 'countRules' => LeaveTypeService::COUNT_RULES,
        ]);
    }
}
