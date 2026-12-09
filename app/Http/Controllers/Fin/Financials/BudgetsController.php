<?php

namespace App\Http\Controllers\Fin\Financials;

use App\Fin\Financials\BudgetService;
use App\Support\Access;
use App\Support\Db;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class BudgetsController
{
    public function __construct(private BudgetService $budgets)
    {
    }

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');
        $target = route('fin.budgets.index', absolute: false);

        return redirect()->away($target . ($query === '' ? '' : '?' . $query), 308);
    }

    public function index(Request $request, Access $access): Response
    {
        $user = $request->user();
        $canManage = Gate::allows('budget.manage');
        $allDepartments = $canManage || $access->scope($user, 'budget.view') === 'all';
        $department = $allDepartments ? null : ($access->for($user)['department_id'] ?? '');
        $year = $this->year($request);
        $todayYear = (int) date('Y');
        $detailDepartment = $request->string('department')->toString();
        $account = $request->string('account')->toString();
        $detail = null;
        if ($detailDepartment !== '' && $account !== '' && ($allDepartments || $detailDepartment === $department)) {
            $detail = [
                'account' => trim($account . ' ' . Db::val('SELECT name FROM fin_accounts WHERE account_code = ?', [$account])),
                'rows' => $this->budgets->usage($year, $detailDepartment, $account),
            ];
        }

        $rows = $this->budgets->rows($year, $department);

        return Inertia::render('fin/financials/budgets', [
            'year' => $year,
            'years' => array_values(array_unique(array_filter([$year - 1, $todayYear, $year, $year + 1], static fn (int $year): bool => $year >= 2020 && $year <= 2100))),
            'canManage' => $canManage,
            'allDepartments' => $allDepartments,
            'rows' => $rows,
            'totals' => [
                'budget' => array_sum(array_column($rows, 'budget')),
                'committed' => array_sum(array_column($rows, 'committed')),
                'actual' => array_sum(array_column($rows, 'actual')),
            ],
            'detail' => $detail,
            'overrides' => $this->budgets->overrides($year, $department),
            'departments' => $canManage ? Db::all('SELECT department_id, name FROM departments ORDER BY name') : [],
            'accounts' => $canManage ? $this->budgets->accounts() : [],
            'selectedDepartment' => $detailDepartment,
            'selectedAccount' => $account,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('budget.manage');
        $year = $this->year($request);
        $data = $request->validate([
            'department_id' => ['required', 'string', 'max:36'],
            'account_code' => ['required', 'string', 'max:10'],
            'amount' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $account = $data['account_code'];
        $amount = $this->budgets->save($year, $data['department_id'], $account, (float) $data['amount'], $data['notes'] ?? null, $request->user()->user_id);
        $name = Db::val('SELECT name FROM fin_accounts WHERE account_code = ?', [$account]);

        return to_route('fin.budgets.index', ['year' => $year])
            ->with('success', "Budget saved: $account $name " . Format::money($amount) . " for $year.");
    }

    public function copy(Request $request): RedirectResponse
    {
        Gate::authorize('budget.manage');
        $year = $this->year($request);
        $count = $this->budgets->copyFromLastYear($year, $request->user()->user_id);

        return to_route('fin.budgets.index', ['year' => $year])
            ->with($count ? 'success' : 'info', $count
                ? "$count budget line(s) copied from " . ($year - 1) . '. Adjust them as needed.'
                : 'Nothing new to copy.');
    }

    private function year(Request $request): int
    {
        return max(2020, min(2100, $request->integer('year') ?: (int) date('Y')));
    }
}
