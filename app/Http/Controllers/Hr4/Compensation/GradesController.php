<?php

namespace App\Http\Controllers\Hr4\Compensation;

use App\Exceptions\RuleViolation;
use App\Hr4\Compensation\GradeService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR4 Salary grades (legacy hr4/compensation/grades.php): add and edit grades and set each position's grade.
 * The route lets in compensation.manage or compensation.approve; both may edit, as before.
 */
final class GradesController
{
    private const BASE = '/hr4/compensation/grades';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, GradeService $grades): Response|RedirectResponse
    {
        if ($request->isMethod('post')) {
            $action = $request->validate(['action' => ['required', 'in:save,assign']])['action'];
            $text = static fn (string $key): string => $request->string($key)->trim()->toString();
            $num = static fn (string $key): float => is_numeric($request->input($key)) ? (float) $request->input($key) : 0.0;
            try {
                if ($action === 'save') {
                    $grades->save($text('grade_id'), $text('code'), $text('name'), $num('min_salary'), $num('max_salary'));

                    return redirect(self::BASE)->with('success', __('Salary grade saved.'));
                }
                $grades->assign($text('position_id'), $text('grade'));

                return redirect(self::BASE)->with('success', __('Position grade updated.'));
            } catch (QueryException|RuleViolation $exception) {
                $message = $exception instanceof RuleViolation ? $exception->getMessage() : 'That grade code already exists.';

                return $action === 'save' ? back()->withErrors(['code' => $message]) : redirect(self::BASE)->with('danger', $message);
            }
        }
        $all = $grades->all();
        $edit = $request->string('edit')->toString();

        return Inertia::render('hr4/compensation/grades', [
            'grades' => $all,
            'positions' => $grades->positions(),
            'codes' => array_column($all, 'code'),
            'editing' => $edit !== '' ? ($edit === 'new' ? [] : $grades->find($edit)) : null,
        ]);
    }
}
