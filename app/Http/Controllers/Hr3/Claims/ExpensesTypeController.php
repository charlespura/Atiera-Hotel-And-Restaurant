<?php

namespace App\Http\Controllers\Hr3\Claims;

use App\Exceptions\RuleViolation;
use App\Hr3\Claims\ExpenseTypeService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ExpensesTypeController
{
    private const BASE = '/hr3/claims/expenses-type';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ExpenseTypeService $service, Access $access): Response|RedirectResponse
    {
        $scope = $access->scope(User::signedIn($request), 'claims.approve');
        abort_unless(in_array($scope, ['department', 'all'], true), 403);
        $canEdit = $scope === 'all';
        if ($request->isMethod('post')) {
            abort_unless($canEdit, 403, 'Only Finance or Admin can change expense types.');
            $input = $request->validate([
                'action' => ['required', 'in:save,delete'], 'expense_type_id' => ['nullable', 'string', 'max:36'],
                'expense_name' => ['nullable', 'string'], 'description' => ['nullable', 'string'],
                'is_active' => ['nullable', 'in:0,1'], 'max_amount' => ['nullable', 'numeric'], 'receipt_required' => ['nullable', 'in:0,1'],
            ]);
            $id = $request->string('expense_type_id')->trim()->toString();
            try {
                $message = $input['action'] === 'delete' ? $service->delete($id)
                    : $service->save($id, ExpenseTypeService::clean($input));

                return redirect(self::BASE)->with('success', $message);
            } catch (RuleViolation $exception) {
                return redirect(self::BASE.($input['action'] === 'save' ? '?edit='.($id !== '' ? $id : 'new') : ''))
                    ->withInput()->with('danger', $exception->getMessage());
            }
        }
        $edit = $request->string('edit')->toString();

        return Inertia::render('hr3/claims/expenses-type', [
            'expenses' => $service->all(), 'canEdit' => $canEdit,
            'editing' => $canEdit && $edit !== '' ? ($edit === 'new' ? [] : $service->find($edit)) : null,
        ]);
    }
}
