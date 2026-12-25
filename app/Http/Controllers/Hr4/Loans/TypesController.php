<?php

namespace App\Http\Controllers\Hr4\Loans;

use App\Exceptions\RuleViolation;
use App\Hr4\Loans\LoanTypeService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HR4 Loan types (legacy hr4/loans/types.php): company-wide payroll managers add and change loan types and their accounts. */
final class TypesController
{
    private const BASE = '/hr4/loans/types';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, LoanTypeService $types, Access $access): Response|RedirectResponse
    {
        abort_unless($access->scope(User::signedIn($request), 'loan.manage') === 'all', 403, 'Only company-wide payroll managers can configure loan types.');
        if ($request->isMethod('post')) {
            $action = $request->validate(['action' => ['required', 'in:save,delete']])['action'];
            $id = $request->string('loan_type_id')->trim()->toString();
            try {
                if ($action === 'save') {
                    $in = [];
                    foreach (['name', 'category', 'agency', 'account_code'] as $field) {
                        $in[$field] = $request->string($field)->trim()->toString();
                    }

                    return redirect(self::BASE)->with('success', $types->save($id, $in, $request->filled('is_active')));
                }
                [$type, $message] = $types->delete($id);

                return redirect(self::BASE)->with($type, $message);
            } catch (RuleViolation $exception) {
                return redirect(self::BASE)->with('danger', $exception->getMessage());
            }
        }
        $edit = $request->string('edit')->toString();
        $editing = $edit !== '' ? ($edit === 'new' ? [] : $types->find($edit)) : null;

        return Inertia::render('hr4/loans/types', [
            'types' => $types->all(),
            'editing' => $editing,
            'editingUsed' => $editing ? $types->usage($editing['name']) : 0,
            'accounts' => $types->accounts($editing ? $editing['account_code'] : null),
        ]);
    }
}
