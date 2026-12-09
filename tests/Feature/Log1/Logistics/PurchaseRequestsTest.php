<?php

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Log1\Logistics\RequestService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function purchaseRequestBudgetTables(): void
{
    Schema::create('fin_accounts', function (Blueprint $table): void {
        $table->string('account_code')->primary();
        $table->string('name');
    });
    Schema::create('fin_budgets', function (Blueprint $table): void {
        $table->id();
        $table->unsignedInteger('fiscal_year');
        $table->string('department_id');
        $table->string('account_code');
        $table->decimal('amount', 14, 2);
    });
    Schema::create('fin_budget_usage', function (Blueprint $table): void {
        $table->string('usage_id')->primary();
        $table->unsignedInteger('fiscal_year');
        $table->string('department_id');
        $table->string('account_code');
        $table->decimal('amount', 14, 2);
        $table->string('kind');
        $table->string('source');
        $table->string('source_id');
    });
}

test('budget check includes commitments and actuals for the same department and account', function () {
    purchaseRequestBudgetTables();
    DB::table('fin_accounts')->insert([
        ['account_code' => '5000', 'name' => 'Food'],
        ['account_code' => '5500', 'name' => 'Office supplies'],
    ]);
    DB::table('fin_budgets')->insert([
        ['fiscal_year' => 2026, 'department_id' => 'D1', 'account_code' => '5000', 'amount' => 500],
        ['fiscal_year' => 2026, 'department_id' => 'D1', 'account_code' => '5500', 'amount' => 100],
        ['fiscal_year' => 2026, 'department_id' => 'D2', 'account_code' => '5000', 'amount' => 1000],
    ]);
    DB::table('fin_budget_usage')->insert([
        ['usage_id' => 'u1', 'fiscal_year' => 2026, 'department_id' => 'D1', 'account_code' => '5000', 'amount' => 100, 'kind' => 'Committed', 'source' => 'purchase_requests', 'source_id' => 'pr-1'],
        ['usage_id' => 'u2', 'fiscal_year' => 2026, 'department_id' => 'D1', 'account_code' => '5000', 'amount' => 50, 'kind' => 'Actual', 'source' => 'purchase_orders', 'source_id' => 'po-1'],
    ]);

    $guard = app(BudgetGuard::class);
    $check = $guard->check(2026, 'D1', ['5000' => 350, '5500' => 100]);
    $over = $guard->check(2026, 'D1', ['5000' => 350.01]);

    expect($check['ok'])->toBeTrue()
        ->and($check['lines'][0]['available'])->toBe(350.0)
        ->and($over['ok'])->toBeFalse()
        ->and($guard->summary($over))->toContain('5000 Food');
});

test('department head review blocks self approval and advances a valid request', function () {
    Schema::create('purchase_requests', function (Blueprint $table): void {
        $table->string('pr_id')->primary();
        $table->string('status');
        $table->string('manager_by')->nullable();
        $table->dateTime('manager_at')->nullable();
        $table->text('review_note')->nullable();
    });
    DB::table('purchase_requests')->insert(['pr_id' => 'pr-1', 'status' => 'Pending']);
    $service = app(RequestService::class);
    $request = [
        'pr_id' => 'pr-1', 'pr_no' => 'PR-2026-0001', 'department_name' => 'Kitchen', 'estimated_total' => 125,
        'status' => 'Pending', 'employee_id' => 'e1', 'created_by' => 'u1', 'requester_user_id' => null,
    ];

    expect(fn () => $service->review($request, true, '', ['user_id' => 'u1', 'employee_id' => 'e1']))
        ->toThrow(RuleViolation::class, 'You cannot approve your own request.');
    expect(fn () => $service->review($request, false, '', ['user_id' => 'u2', 'employee_id' => 'e2']))
        ->toThrow(RuleViolation::class, 'Write why the request is rejected.');

    $service->review($request, true, '', ['user_id' => 'u2', 'employee_id' => 'e2']);

    expect(DB::table('purchase_requests')->where('pr_id', 'pr-1')->value('status'))->toBe('Budget check')
        ->and(DB::table('purchase_requests')->where('pr_id', 'pr-1')->value('manager_by'))->toBe('u2');
});

test('cancelling a request releases its committed budget', function () {
    purchaseRequestBudgetTables();
    Schema::create('purchase_requests', function (Blueprint $table): void {
        $table->string('pr_id')->primary();
        $table->string('status');
    });
    DB::table('purchase_requests')->insert(['pr_id' => 'pr-1', 'status' => 'Approved']);
    DB::table('fin_budget_usage')->insert([
        'usage_id' => 'u1', 'fiscal_year' => 2026, 'department_id' => 'D1', 'account_code' => '5000',
        'amount' => 125, 'kind' => 'Committed', 'source' => 'purchase_requests', 'source_id' => 'pr-1',
    ]);

    app(RequestService::class)->cancel(['pr_id' => 'pr-1', 'pr_no' => 'PR-2026-0001', 'status' => 'Approved']);

    expect(DB::table('purchase_requests')->where('pr_id', 'pr-1')->value('status'))->toBe('Cancelled')
        ->and(DB::table('fin_budget_usage')->where('source_id', 'pr-1')->count())->toBe(0);
});

test('the old purchase request address preserves bookmarked query parameters', function () {
    $this->get('/log1/logistics/requests.php?new=1&prefill=low&source=stock%20room')
        ->assertStatus(308)
        ->assertRedirect('/log1/logistics/requests?new=1&prefill=low&source=stock%20room');
});
