<?php

namespace App\Http\Controllers\Fin\Financials;

use App\Fin\Financials\BudgetService;
use App\Http\Requests\Fin\Financials\BudgetRequest;
use App\Models\User;
use App\Support\Access;
use App\Support\Format;
use App\Support\Lookups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class BudgetsController
{
    public function __construct(private BudgetService $budgets) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');
        $target = route('fin.budgets.index', absolute: false);

        return redirect()->away($target.($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request, Access $access): Response
    {
        $user = User::signedIn($request);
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
                'account' => trim($account.' '.$this->budgets->accountName($account)),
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
            'departments' => $canManage ? Lookups::departments() : [],
            'accounts' => $canManage ? $this->budgets->accounts() : [],
            'selectedDepartment' => $detailDepartment,
            'selectedAccount' => $account,
        ]);
    }

    public function store(BudgetRequest $request): RedirectResponse
    {
        Gate::authorize('budget.manage');
        $year = $this->year($request);
        $data = $request->validated();
        $account = $data['account_code'];
        $amount = $this->budgets->save($year, $data['department_id'], $account, (float) $data['amount'], $data['notes'] ?? null, User::signedIn($request)->user_id);
        $name = $this->budgets->accountName($account);

        return to_route('fin.budgets.index', ['year' => $year])
            ->with('success', __('Budget saved: :value1 :value2 :value3 for :value4.', ['value1' => $account, 'value2' => $name, 'value3' => Format::money($amount), 'value4' => $year]));
    }

    public function copy(BudgetRequest $request): RedirectResponse
    {
        Gate::authorize('budget.manage');
        $year = $this->year($request);
        $count = $this->budgets->copyFromLastYear($year, User::signedIn($request)->user_id);

        return to_route('fin.budgets.index', ['year' => $year])
            ->with($count ? 'success' : 'info', $count
                ? "$count budget line(s) copied from ".($year - 1).'. Adjust them as needed.'
                : 'Nothing new to copy.');
    }

    private function year(Request $request): int
    {
        return max(2020, min(2100, $request->integer('year') ?: (int) date('Y')));
    }
}
