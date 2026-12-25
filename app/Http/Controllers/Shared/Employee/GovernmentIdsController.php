<?php

namespace App\Http\Controllers\Shared\Employee;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Shared\Employee\EmployeeRecords;
use App\Shared\Employee\GovernmentIdService;
use App\Support\Access;
use App\Support\FieldCrypto;
use App\Support\Lookups;
use App\Support\Me;
use App\Support\StepUp;
use App\Support\Target;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Employee → Government IDs and bank account (legacy shared/employee/government-ids.php?employee=;
 * employee.sensitive.view): SSS, PhilHealth, Pag-IBIG, TIN and the payroll bank account. HR admins (employee.edit) and
 * payroll (payroll.run) change them, with a fresh step-up for bank details; a change to an existing account waits for
 * another HR person. Viewers who cannot edit see masked numbers only (the plain numbers never reach the browser).
 */
final class GovernmentIdsController
{
    private const BASE = '/shared/employee/government-ids';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, GovernmentIdService $ids, Access $access, FieldCrypto $crypto): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        $me = Me::of($user);
        $text = static fn (string $key): string => is_string($v = $request->input($key)) ? trim($v) : '';
        $employeeId = $text('employee') ?: (string) $me['employee_id'];
        $employee = EmployeeRecords::find($employeeId);
        abort_unless($employee !== null, 403, 'Employee not found.');
        abort_unless($access->can($user, 'employee.sensitive.view', Target::of($employee)), 403);
        $canEdit = $access->can($user, 'employee.edit', Target::of($employee)) || $access->can($user, 'payroll.run');
        $back = self::BASE.'?'.http_build_query(['employee' => $employeeId]);

        if ($request->isMethod('post')) {
            abort_unless($canEdit, 403);
            try {
                if (($text('action') ?: 'save') === 'confirm_bank_change') {
                    if (! StepUp::fresh($request)) {
                        return StepUp::redirect('confirm an employee bank account change', $back);
                    }
                    $ids->confirmBankChange($employee, $employeeId, $text('change_id'), (string) $user->user_id);

                    return redirect($back)->with('success', __('The bank account change was confirmed. Payroll will use the new account.'));
                }
                $input = [];
                foreach (GovernmentIdService::FIELDS as $field) {
                    $input[$field] = $text($field);
                }
                if (GovernmentIdService::hasBankInput($input) && ! StepUp::fresh($request)) {
                    return StepUp::redirect('change payroll bank details', $back);
                }

                return redirect($back)->with('success', $ids->save($employee, $employeeId, $input, (string) $user->user_id));
            } catch (RuleViolation $error) {
                return redirect($back)->with('danger', $error->getMessage());
            }
        }

        $values = $ids->ids($employeeId);
        $bank = $ids->bank($employeeId);
        $mask = static fn ($value): string => $crypto->mask($value !== null ? (string) $value : null);

        return Inertia::render('shared/employee/government-ids', [
            'employeeId' => $employeeId,
            'employee' => ['full_name' => $employee['full_name']],
            'isOwnView' => $employeeId === $me['employee_id'] && $access->scope($user, 'employee.sensitive.view') === 'own',
            'employees' => Lookups::employees(false, $access->scopeWhere($user, 'employee.sensitive.view', 'e')),
            'canEdit' => $canEdit,
            // Editors get the numbers to change them; everyone else only the masked form.
            'ids' => array_combine($keys = ['sss_no', 'philhealth_no', 'pagibig_no', 'tin'],
                array_map(static fn (string $key) => $canEdit ? ($values[$key] ?? null) : $mask($values[$key] ?? null), $keys)),
            'bank' => $bank ? ($canEdit ? ['bank_name' => $bank['bank_name'], 'account_name' => $bank['account_name'], 'account_no' => $bank['account_no']]
                : ['bank_name' => $bank['bank_name'], 'account_no' => $mask($bank['account_no'])]) : null,
            'pending' => ($pending = $ids->pendingBankChange($employeeId)) ? [
                'change_id' => $pending['change_id'], 'new_account_last4' => $pending['new_account_last4'], 'new_bank_name' => $pending['new_bank_name'],
                'requester_name' => $pending['requester_name'], 'mine' => $pending['requested_by'] === (string) $user->user_id,
            ] : null,
        ]);
    }
}
