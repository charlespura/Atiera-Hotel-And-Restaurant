<?php

use App\Fin\Financials\HrVoucherSync;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function hrVoucherSyncTables(): void
{
    Schema::create('employees', function (Blueprint $table): void {
        $table->string('employee_id')->primary();
        $table->string('first_name');
        $table->string('last_name');
        $table->string('department_id')->nullable();
        $table->string('user_id')->nullable();
    });
    Schema::create('users', function (Blueprint $table): void {
        $table->string('user_id')->primary();
        $table->boolean('is_active')->default(true);
    });
    Schema::create('payroll_periods', function (Blueprint $table): void {
        $table->string('period_id')->primary();
        $table->string('name');
        $table->string('run_type');
        $table->string('status');
        $table->string('computed_by')->nullable();
        $table->string('approved_by')->nullable();
        $table->dateTime('approved_at')->nullable();
    });
    Schema::create('payslips', function (Blueprint $table): void {
        $table->string('payslip_id')->primary();
        $table->string('period_id');
        $table->decimal('gross_pay', 12, 2)->default(0);
        $table->decimal('net_pay', 12, 2)->default(0);
    });
    Schema::create('claims', function (Blueprint $table): void {
        $table->string('claim_id')->primary();
        $table->string('employee_id');
        $table->string('reference_id');
        $table->string('status');
        $table->string('currency_code')->nullable();
        $table->decimal('total_amount', 12, 2)->default(0);
        $table->string('approved_by')->nullable();
        $table->dateTime('approved_at')->nullable();
        $table->dateTime('paid_at')->nullable();
    });
    Schema::create('employee_loans', function (Blueprint $table): void {
        $table->string('loan_id')->primary();
        $table->string('loan_no');
        $table->string('employee_id');
        $table->string('loan_type');
        $table->decimal('principal', 12, 2);
        $table->decimal('installment', 12, 2)->default(0);
        $table->string('status');
        $table->string('requested_by')->nullable();
        $table->string('reviewed_by')->nullable();
        $table->dateTime('reviewed_at')->nullable();
        $table->dateTime('released_at')->nullable();
    });
    Schema::create('hr_loan_types', function (Blueprint $table): void {
        $table->string('name')->primary();
        $table->string('category');
    });
    Schema::create('separations', function (Blueprint $table): void {
        $table->string('separation_id')->primary();
        $table->string('employee_id');
        $table->string('status');
        $table->string('filed_by')->nullable();
        $table->string('approved_by')->nullable();
        $table->dateTime('approved_at')->nullable();
        $table->decimal('final_pay_amount', 12, 2)->nullable();
        $table->dateTime('final_pay_paid_at')->nullable();
    });
    Schema::create('fin_vouchers', function (Blueprint $table): void {
        $table->string('voucher_id')->primary();
        $table->string('voucher_no')->unique();
        $table->string('payee_type');
        $table->string('payee_name');
        $table->string('source_type');
        $table->string('source_id');
        $table->string('department_id')->nullable();
        $table->string('description');
        $table->decimal('gross_amount', 14, 2);
        $table->decimal('ewt_amount', 14, 2)->default(0);
        $table->decimal('net_amount', 14, 2);
        $table->string('status');
        $table->string('method')->nullable();
        $table->string('reference_no')->nullable();
        $table->string('cash_account')->nullable();
        $table->string('note')->nullable();
        $table->string('prepared_by')->nullable();
        $table->string('approved_by')->nullable();
        $table->dateTime('approved_at')->nullable();
        $table->string('approved2_by')->nullable();
        $table->dateTime('approved2_at')->nullable();
        $table->string('released_by')->nullable();
        $table->dateTime('released_at')->nullable();
        $table->timestamps();
        $table->unique(['source_type', 'source_id']);
    });
    Schema::create('erp_sequences', function (Blueprint $table): void {
        $table->string('prefix');
        $table->unsignedSmallInteger('year');
        $table->unsignedInteger('last_no')->default(0);
        $table->primary(['prefix', 'year']);
    });
    Schema::create('erp_settings', function (Blueprint $table): void {
        $table->string('setting_key')->primary();
        $table->text('value')->nullable();
    });
    Schema::create('fin_accounts', function (Blueprint $table): void {
        $table->string('account_code')->primary();
        $table->string('name');
        $table->boolean('is_active')->default(true);
    });
    Schema::create('fin_journal', function (Blueprint $table): void {
        $table->string('entry_id')->primary();
        $table->string('entry_no')->unique();
        $table->date('entry_date');
        $table->string('description');
        $table->string('source');
        $table->string('source_id')->nullable();
        $table->string('status');
        $table->string('created_by')->nullable();
        $table->string('approved_by')->nullable();
        $table->dateTime('posted_at')->nullable();
        $table->unique(['source', 'source_id']);
    });
    Schema::create('fin_journal_lines', function (Blueprint $table): void {
        $table->string('line_id')->primary();
        $table->string('entry_id');
        $table->string('account_code');
        $table->string('department_id')->nullable();
        $table->decimal('debit', 14, 2)->default(0);
        $table->decimal('credit', 14, 2)->default(0);
        $table->string('memo')->nullable();
    });
    Schema::create('fin_budget_usage', function (Blueprint $table): void {
        $table->string('usage_id')->primary();
        $table->unsignedSmallInteger('fiscal_year');
        $table->string('department_id');
        $table->string('account_code');
        $table->decimal('amount', 14, 2);
        $table->string('kind');
        $table->string('source');
        $table->string('source_id');
    });
    Schema::create('notifications', function (Blueprint $table): void {
        $table->increments('notification_id');
        $table->string('recipient_role');
        $table->string('recipient_id');
        $table->string('department_id')->nullable();
        $table->string('source_table');
        $table->string('source_id')->nullable();
        $table->string('title');
        $table->text('message');
        $table->boolean('is_enabled')->default(true);
        $table->boolean('needs_action')->default(false);
    });
    Schema::create('user_roles', function (Blueprint $table): void {
        $table->string('user_id');
        $table->string('role_id');
    });
    Schema::create('role_permissions', function (Blueprint $table): void {
        $table->string('role_id');
        $table->string('permission_id');
        $table->string('scope');
    });
    Schema::create('permissions', function (Blueprint $table): void {
        $table->string('permission_id')->primary();
        $table->string('name');
    });
    Schema::create('notification_department_status', function (Blueprint $table): void {
        $table->string('department')->primary();
        $table->boolean('is_enabled')->default(true);
    });
    DB::table('fin_accounts')->insert([
        ['account_code' => '1010', 'name' => 'Bank', 'is_active' => true],
        ['account_code' => '5140', 'name' => 'Employee claims', 'is_active' => true],
    ]);
}

function voucherEmployee(string $id, string $department, string $user): array
{
    DB::table('users')->insert(['user_id' => $user, 'is_active' => true]);
    DB::table('employees')->insert([
        'employee_id' => $id,
        'first_name' => ucfirst($id),
        'last_name' => 'Person',
        'department_id' => $department,
        'user_id' => $user,
    ]);

    return ['employee_id' => $id, 'user_id' => $user];
}

test('HR voucher sync creates one voucher per approved payroll claim loan and final pay and voids stale records', function () {
    hrVoucherSyncTables();
    voucherEmployee('emp-1', 'dept-1', 'user-1');
    voucherEmployee('emp-2', 'dept-1', 'user-2');
    DB::table('payroll_periods')->insert([
        'period_id' => 'period-1', 'name' => 'December 1–15', 'run_type' => 'Regular', 'status' => 'Approved',
        'computed_by' => 'user-1', 'approved_by' => 'user-2', 'approved_at' => '2026-12-08 10:00:00',
    ]);
    DB::table('payslips')->insert([
        ['payslip_id' => 'slip-1', 'period_id' => 'period-1', 'gross_pay' => 12000, 'net_pay' => 10000],
        ['payslip_id' => 'slip-2', 'period_id' => 'period-1', 'gross_pay' => 10000, 'net_pay' => 8500],
    ]);
    DB::table('claims')->insert([
        'claim_id' => 'claim-1', 'employee_id' => 'emp-1', 'reference_id' => 'CL-001', 'status' => 'Approved',
        'currency_code' => 'PHP', 'total_amount' => 2500, 'approved_by' => 'emp-2', 'approved_at' => '2026-12-08 11:00:00',
    ]);
    DB::table('employee_loans')->insert([
        'loan_id' => 'loan-1', 'loan_no' => 'LN-001', 'employee_id' => 'emp-1', 'loan_type' => 'Cash advance',
        'principal' => 5000, 'installment' => 500, 'status' => 'Approved', 'requested_by' => 'user-1',
        'reviewed_by' => 'user-2', 'reviewed_at' => '2026-12-08 12:00:00',
    ]);
    DB::table('separations')->insert([
        'separation_id' => 'sep-1', 'employee_id' => 'emp-2', 'status' => 'Completed', 'filed_by' => 'user-1',
        'approved_by' => 'user-2', 'approved_at' => '2026-12-08 13:00:00', 'final_pay_amount' => 18000,
    ]);

    $sync = app(HrVoucherSync::class);
    $sync->sync();
    $sync->sync();

    expect(DB::table('fin_vouchers')->count())->toBe(4)
        ->and((float) DB::table('fin_vouchers')->where('source_type', 'payroll_periods')->value('gross_amount'))->toBe(18500.0)
        ->and(DB::table('fin_vouchers')->where('source_type', 'payroll_periods')->value('status'))->toBe('Approved')
        ->and(DB::table('fin_vouchers')->where('source_type', 'claims')->value('payee_name'))->toBe('Emp-1 Person')
        ->and(DB::table('fin_vouchers')->where('source_type', 'employee_loans')->value('payee_type'))->toBe('Employee loan');

    DB::table('payroll_periods')->where('period_id', 'period-1')->update(['status' => 'Computed']);
    DB::table('claims')->where('claim_id', 'claim-1')->update(['status' => 'Cancelled']);
    $sync->sync();

    expect(DB::table('fin_vouchers')->where('source_type', 'payroll_periods')->value('status'))->toBe('Void')
        ->and(DB::table('fin_vouchers')->where('source_type', 'claims')->value('status'))->toBe('Void')
        ->and(DB::table('fin_vouchers')->where('source_type', 'claims')->value('note'))->toBe('The claim is now Cancelled in HR3.');
});

test('HR voucher sync retains a Finance approval until the source amount changes', function () {
    hrVoucherSyncTables();
    voucherEmployee('emp-1', 'dept-1', 'user-1');
    DB::table('erp_settings')->insert(['setting_key' => 'fin_dual_approval_amount', 'value' => '1000']);
    DB::table('claims')->insert([
        'claim_id' => 'claim-2', 'employee_id' => 'emp-1', 'reference_id' => 'CL-002', 'status' => 'Approved',
        'currency_code' => 'PHP', 'total_amount' => 900,
    ]);

    $sync = app(HrVoucherSync::class);
    $sync->sync();
    $voucherId = DB::table('fin_vouchers')->where('source_id', 'claim-2')->value('voucher_id');
    DB::table('fin_vouchers')->where('voucher_id', $voucherId)->update([
        'status' => 'Approved', 'approved_by' => 'finance-1', 'approved_at' => '2026-12-08 14:00:00',
    ]);
    $sync->sync();

    expect(DB::table('fin_vouchers')->where('voucher_id', $voucherId)->value('status'))->toBe('Approved')
        ->and(DB::table('fin_vouchers')->where('voucher_id', $voucherId)->value('approved_by'))->toBe('finance-1');

    DB::table('claims')->where('claim_id', 'claim-2')->update(['total_amount' => 1200]);
    $sync->sync();

    expect(DB::table('fin_vouchers')->where('voucher_id', $voucherId)->value('status'))->toBe('Pending approval')
        ->and(DB::table('fin_vouchers')->where('voucher_id', $voucherId)->value('approved_by'))->toBeNull()
        ->and((float) DB::table('fin_vouchers')->where('voucher_id', $voucherId)->value('net_amount'))->toBe(1200.0);
});

test('HR voucher sync records eligible mobile app claim payments once in the ledger', function () {
    hrVoucherSyncTables();
    voucherEmployee('emp-1', 'dept-1', 'user-1');
    DB::table('erp_settings')->insert([
        ['setting_key' => 'fin_go_live', 'value' => '2026-12-01'],
    ]);
    DB::table('claims')->insert([
        'claim_id' => 'claim-3', 'employee_id' => 'emp-1', 'reference_id' => 'CL-003', 'status' => 'Paid',
        'currency_code' => 'PHP', 'total_amount' => 650, 'paid_at' => '2026-12-08 09:00:00',
    ]);

    app(HrVoucherSync::class)->sync();

    $voucher = DB::table('fin_vouchers')->where('source_type', 'claims')->where('source_id', 'claim-3')->first();
    $journal = DB::table('fin_journal')->where('source', 'Claim')->where('source_id', 'claim-3')->first();
    expect($voucher->status)->toBe('Released')
        ->and($voucher->reference_no)->toBe('Paid in the mobile app')
        ->and($voucher->cash_account)->toBe('1010')
        ->and($journal)->not->toBeNull()
        ->and((float) DB::table('fin_journal_lines')->where('entry_id', $journal->entry_id)->where('account_code', '5140')->value('debit'))->toBe(650.0)
        ->and((float) DB::table('fin_budget_usage')->where('source_id', $voucher->voucher_id)->where('kind', 'Actual')->value('amount'))->toBe(650.0);

    app(HrVoucherSync::class)->sync();

    expect(DB::table('fin_vouchers')->where('source_id', 'claim-3')->count())->toBe(1)
        ->and(DB::table('fin_journal')->where('source', 'Claim')->where('source_id', 'claim-3')->count())->toBe(1)
        ->and(DB::table('fin_budget_usage')->where('source_id', $voucher->voucher_id)->where('kind', 'Actual')->count())->toBe(1);
});
