<?php

namespace App\Http\Controllers\Shared\Employee;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Shared\Employee\ContractTypeService;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Employee → Employment types (legacy shared/employee/contract-type.php): company-wide employee.edit only. */
final class ContractTypeController
{
    private const BASE = '/shared/employee/contract-type';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ContractTypeService $types, Access $access): Response|RedirectResponse
    {
        abort_unless($access->scope(User::signedIn($request), 'employee.edit') === 'all', 403, 'Only company-wide employee editors can configure employment types.');
        if ($request->isMethod('post')) {
            $text = static fn (string $key, int $max): string => trim(mb_substr(is_string($v = $request->input($key)) ? $v : '', 0, $max));
            $id = $text('contract_type_id', 64);
            try {
                if ($text('action', 20) === 'save') {
                    return redirect(self::BASE)->with('success', $types->save($id, $text('name', 64), $text('description', 2000),
                        (string) $request->input('is_probationary', '0') === '1', $request->has('is_active')));
                }
                if ($text('action', 20) === 'delete') {
                    [$type, $message] = $types->delete($id);

                    return redirect(self::BASE)->with($type, $message);
                }
            } catch (RuleViolation $refused) {
                return redirect(self::BASE)->with('danger', $refused->getMessage());
            }

            return redirect(self::BASE);
        }
        $edit = (string) $request->query('edit', '');
        $editing = $edit !== '' ? ($edit === 'new' ? [] : $types->find($edit)) : null;

        return Inertia::render('shared/employee/contract-type', [
            'types' => $types->all(),
            'editing' => $editing,
            'used' => $editing && ! empty($editing['contract_type_id']) ? $types->usage((string) $editing['contract_type_id']) : 0,
        ]);
    }
}
