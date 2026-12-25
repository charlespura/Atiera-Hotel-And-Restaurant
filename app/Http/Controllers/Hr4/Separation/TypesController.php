<?php

namespace App\Http\Controllers\Hr4\Separation;

use App\Exceptions\RuleViolation;
use App\Hr4\Separation\TypeService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HR4 Separation types (legacy hr4/separation/types.php): company-wide separation approvers keep the list of types. */
final class TypesController
{
    private const BASE = '/hr4/separation/types';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, TypeService $types, Access $access): Response|RedirectResponse
    {
        abort_unless($access->scope(User::signedIn($request), 'separation.approve') === 'all', 403, 'Only company-wide separation approvers can configure separation types.');
        if ($request->isMethod('post')) {
            $action = $request->validate(['action' => ['required', 'in:save,delete']])['action'];
            $id = $request->string('separation_type_id')->trim()->toString();
            try {
                if ($action === 'save') {
                    return redirect(self::BASE)->with('success', $types->save($id, $request->string('name')->trim()->toString(), $request->filled('is_active')));
                }
                [$type, $message] = $types->delete($id);

                return redirect(self::BASE)->with($type, $message);
            } catch (RuleViolation $exception) {
                return redirect(self::BASE)->with('danger', $exception->getMessage());
            }
        }
        $edit = $request->string('edit')->toString();
        $editing = $edit !== '' ? ($edit === 'new' ? [] : $types->find($edit)) : null;

        return Inertia::render('hr4/separation/types', [
            'types' => $types->all(),
            'editing' => $editing,
            'editingUsed' => $editing ? $types->use($editing['name']) : 0,
        ]);
    }
}
