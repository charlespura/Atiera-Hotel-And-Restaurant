<?php

namespace App\Http\Controllers\Hr4\Benefits;

use App\Exceptions\RuleViolation;
use App\Hr4\Benefits\PlanService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HR4 Benefit types (legacy hr4/benefits/types.php): company-wide benefits managers keep the list of types. */
final class TypesController
{
    private const BASE = '/hr4/benefits/types';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, PlanService $plans, Access $access): Response|RedirectResponse
    {
        abort_unless($access->scope(User::signedIn($request), 'benefits.manage') === 'all', 403, 'Only company-wide benefits managers can configure benefit types.');
        if ($request->isMethod('post')) {
            $input = $request->validate([
                'action' => ['required', 'in:save,delete'],
                'benefit_type_id' => ['nullable', 'string', 'max:36'],
                'name' => ['nullable', 'string'],
                'is_active' => ['nullable'],
            ]);
            $id = trim((string) ($input['benefit_type_id'] ?? ''));
            try {
                if ($input['action'] === 'save') {
                    return redirect(self::BASE)->with('success', $plans->saveType($id, trim((string) ($input['name'] ?? '')), $request->filled('is_active')));
                }
                [$type, $message] = $plans->deleteType($id);

                return redirect(self::BASE)->with($type, $message);
            } catch (RuleViolation $exception) {
                return redirect(self::BASE)->with('danger', $exception->getMessage());
            }
        }
        $edit = $request->string('edit')->toString();
        $editing = $edit !== '' ? ($edit === 'new' ? [] : $plans->findType($edit)) : null;

        return Inertia::render('hr4/benefits/types', [
            'types' => $plans->types(),
            'editing' => $editing,
            'editingUsed' => $editing ? $plans->typeUse($editing['name']) : 0,
        ]);
    }
}
