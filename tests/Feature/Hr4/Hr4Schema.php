<?php

namespace Tests\Feature\Hr4;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The sign-in, permission and audit tables the HR4 feature tests need on SQLite. */
final class Hr4Schema
{
    public static function access(): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('CURDATE', fn () => now()->toDateString());
        $pdo->sqliteCreateFunction('NOW', fn () => now()->format('Y-m-d H:i:s'));
        Schema::create('users', function (Blueprint $table) {
            $table->string('user_id')->primary();
            $table->string('username');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->string('role_id')->primary();
            $table->string('name');
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->string('permission_id')->primary();
            $table->string('name');
        });
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->string('role_id');
            $table->string('permission_id');
            $table->string('scope');
        });
        Schema::create('user_roles', function (Blueprint $table) {
            $table->string('role_id');
            $table->string('user_id');
        });
        Schema::create('employees', function (Blueprint $table) {
            $table->string('employee_id')->primary();
            $table->string('user_id')->nullable();
            $table->string('department_id')->nullable();
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('employee_code')->nullable();
            $table->date('hire_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status')->nullable();
            $table->string('position_id')->nullable();
            $table->decimal('salary_amount', 12, 2)->nullable();
        });
        Schema::create('user_audit_logs', function (Blueprint $table) {
            $table->string('audit_id')->primary();
            $table->string('actor_user_id')->nullable();
            $table->string('target_user_id')->nullable();
            $table->string('action');
            $table->text('details');
            $table->timestamp('created_at')->nullable();
        });
    }

    /** Departments and the notification bell (created once). */
    public static function shared(): void
    {
        if (Schema::hasTable('departments')) {
            return;
        }
        Schema::create('departments', function (Blueprint $table) {
            $table->string('department_id')->primary();
            $table->string('name');
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->string('recipient_role');
            $table->string('recipient_id')->nullable();
            $table->string('department_id')->nullable();
            $table->string('source_table');
            $table->string('source_id');
            $table->string('title');
            $table->text('message');
            $table->boolean('is_enabled')->default(true);
            $table->boolean('needs_action')->default(false);
        });
    }

    /** Positions, salary grades, adjustments and job history. */
    public static function compensation(): void
    {
        self::shared();
        Schema::create('positions', function (Blueprint $table) {
            $table->string('position_id')->primary();
            $table->string('title');
            $table->string('grade')->nullable();
            $table->string('department_id')->nullable();
            $table->boolean('is_managerial')->default(false);
        });
        Schema::create('salary_grades', function (Blueprint $table) {
            $table->string('grade_id')->primary();
            $table->string('code')->unique();
            $table->string('name');
            $table->decimal('min_salary', 12, 2);
            $table->decimal('max_salary', 12, 2);
        });
        Schema::create('compensation_adjustments', function (Blueprint $table) {
            $table->string('adjustment_id')->primary();
            $table->string('employee_id');
            $table->decimal('current_salary', 12, 2);
            $table->decimal('proposed_salary', 12, 2);
            $table->string('reason');
            $table->date('effective_date');
            $table->string('status')->default('Pending');
            $table->string('requested_by')->nullable();
            $table->string('approved_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('employee_job_history', function (Blueprint $table) {
            $table->string('history_id')->primary();
            $table->string('employee_id');
            $table->string('change_type');
            $table->string('from_department_id')->nullable();
            $table->string('to_department_id')->nullable();
            $table->string('from_position_id')->nullable();
            $table->string('to_position_id')->nullable();
            $table->decimal('from_salary', 12, 2)->nullable();
            $table->decimal('to_salary', 12, 2)->nullable();
            $table->date('effective_date');
            $table->string('remarks')->nullable();
            $table->string('changed_by')->nullable();
        });
    }

    /** Benefit types, plans and enrolments. */
    public static function benefits(): void
    {
        self::shared();
        Schema::create('hr_benefit_types', function (Blueprint $table) {
            $table->string('benefit_type_id')->primary();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('benefit_plans', function (Blueprint $table) {
            $table->string('plan_id')->primary();
            $table->string('name')->unique();
            $table->string('provider')->nullable();
            $table->string('type');
            $table->text('coverage')->nullable();
            $table->decimal('employee_share')->default(0);
            $table->decimal('employer_share')->default(0);
            $table->boolean('is_active')->default(true);
        });
        Schema::create('benefit_enrollments', function (Blueprint $table) {
            $table->string('enrollment_id')->primary();
            $table->string('plan_id');
            $table->string('employee_id');
            $table->integer('dependents')->default(0);
            $table->string('status')->default('Pending');
            $table->timestamp('requested_at')->useCurrent();
            $table->string('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->unique(['plan_id', 'employee_id']);
        });
    }

    public static function separation(): void
    {
        self::shared();
        Schema::create('hr_separation_types', function (Blueprint $table) {
            $table->string('separation_type_id')->primary();
            $table->string('name')->unique();
            $table->string('system_key')->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('separations', function (Blueprint $table) {
            $table->string('separation_id')->primary();
            $table->string('employee_id');
            $table->string('type');
            $table->text('reason')->default('');
            $table->date('last_day')->nullable();
            $table->string('status')->default('Pending');
            $table->string('filed_by')->default('');
            $table->string('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->decimal('other_deductions', 12, 2)->default(0);
            $table->decimal('final_pay_amount', 12, 2)->nullable();
            $table->text('final_pay_breakdown')->nullable();
            $table->string('completed_by')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('final_pay_paid_at')->nullable();
        });
    }

    /** Separation requests: everything the clearance checks and the final pay read, on top of the payroll tables. */
    public static function separationRequests(): void
    {
        self::separation();
        self::periods(); // with compensation(): positions and job history
        Schema::create('clearance_items', function (Blueprint $table) {
            $table->id();
            $table->string('separation_id');
            $table->string('area');
            $table->string('status')->default('Pending');
            $table->string('remarks')->nullable();
            $table->string('signed_by')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->unique(['separation_id', 'area']);
        });
        Schema::create('exit_interviews', function (Blueprint $table) {
            $table->string('separation_id')->primary();
            $table->string('main_reason');
            $table->tinyInteger('rating_job');
            $table->tinyInteger('rating_manager');
            $table->tinyInteger('rating_pay');
            $table->boolean('would_return')->default(false);
            $table->text('comments')->nullable();
        });
        Schema::create('claims', function (Blueprint $table) {
            $table->string('claim_id')->primary();
            $table->string('employee_id');
            $table->string('status');
        });
        Schema::create('assets', function (Blueprint $table) {
            $table->string('asset_id')->primary();
            $table->string('asset_tag');
            $table->string('name');
            $table->string('employee_id')->nullable();
            $table->string('status');
        });
        Schema::table('leave_types', function (Blueprint $table) {
            $table->string('leave_name')->default('');
        });
        Schema::table('employee_leave_balance', function (Blueprint $table) {
            $table->string('leave_type_id')->nullable();
            $table->integer('year')->nullable();
            $table->decimal('total_days', 6, 2)->default(0);
            $table->decimal('used_days', 6, 2)->default(0);
        });
        foreach (['voucher_no', 'released_at'] as $column) {
            if (! Schema::hasColumn('fin_vouchers', $column)) {
                Schema::table('fin_vouchers', fn (Blueprint $table) => $table->string($column)->nullable());
            }
        }
    }

    public static function loans(): void
    {
        self::shared();
        if (! Schema::hasTable('fin_accounts')) {
            Schema::create('fin_accounts', function (Blueprint $table) {
                $table->string('account_code')->primary();
                $table->string('name');
                $table->string('type');
                $table->boolean('is_cash')->default(false);
                $table->boolean('is_active')->default(true);
                $table->string('description')->nullable();
            });
        }
        Schema::create('hr_loan_types', function (Blueprint $table) {
            $table->string('loan_type_id')->primary();
            $table->string('name')->unique();
            $table->string('category');
            $table->string('agency')->default('None');
            $table->string('account_code');
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('employee_loans', function (Blueprint $table) {
            $table->string('loan_id')->primary();
            $table->string('loan_no')->unique();
            $table->string('employee_id');
            $table->string('loan_type');
            $table->decimal('principal', 12, 2);
            $table->decimal('installment', 12, 2);
            $table->smallInteger('installments');
            $table->string('reference_no')->nullable();
            $table->string('reason')->nullable();
            $table->date('start_date')->nullable();
            $table->string('status')->default('Pending');
            $table->string('requested_by')->nullable();
            $table->string('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('employee_loan_deductions', function (Blueprint $table) {
            $table->string('deduction_id')->primary();
            $table->string('loan_id');
            $table->string('period_id')->nullable();
            $table->string('separation_id')->nullable();
            $table->string('payslip_id')->nullable();
            $table->decimal('amount', 12, 2);
        });
        self::payrollPeriods();
        if (! Schema::hasTable('payroll_settings')) {
            Schema::create('payroll_settings', function (Blueprint $table) {
                $table->string('setting_key')->primary();
                $table->string('value');
                $table->string('label')->nullable();
            });
        }
        if (! Schema::hasTable('fin_vouchers')) {
            Schema::create('fin_vouchers', function (Blueprint $table) {
                $table->string('voucher_id')->primary();
                $table->string('source_type')->nullable();
                $table->string('source_id')->nullable();
                $table->string('status')->default('Approved');
            });
        }
        if (! Schema::hasTable('erp_sequences')) {
            Schema::create('erp_sequences', function (Blueprint $table) {
                $table->string('prefix');
                $table->integer('year');
                $table->integer('last_no');
                $table->primary(['prefix', 'year']);
            });
        }
        DB::table('fin_accounts')->insert([
            ['account_code' => '1010', 'name' => 'Cash on hand', 'type' => 'Asset', 'is_cash' => 1, 'is_active' => 1],
            ['account_code' => '1120', 'name' => 'Employee receivables', 'type' => 'Asset', 'is_cash' => 0, 'is_active' => 1],
            ['account_code' => '2115', 'name' => 'SSS loans payable', 'type' => 'Liability', 'is_cash' => 0, 'is_active' => 1],
            ['account_code' => '2199', 'name' => 'Old payable', 'type' => 'Liability', 'is_cash' => 0, 'is_active' => 0],
            ['account_code' => '4000', 'name' => 'Revenue', 'type' => 'Revenue', 'is_cash' => 0, 'is_active' => 1],
        ]);
    }

    /** A user whose one role grants each permission => scope given ('none' grants nothing). */
    /** Payroll settings and the tax brackets (rates page and payroll computation). */
    public static function payroll(): void
    {
        self::payrollPeriods();
        if (! Schema::hasTable('payslips')) {
            Schema::create('payslips', function (Blueprint $table) {
                $table->string('payslip_id')->primary();
                $table->string('period_id');
                $table->string('employee_id');
                foreach (['monthly_salary', 'regular_hours', 'overtime_hours', 'night_diff_hours', 'holiday_hours', 'rest_day_hours', 'undertime_hours',
                    'unpaid_leave_days', 'absent_days', 'basic_pay', 'overtime_pay', 'night_diff_pay', 'holiday_pay', 'rest_day_pay', 'leave_conversion_days',
                    'leave_conversion_pay', 'service_charge', 'service_charge_days', 'late_undertime_deduction', 'unpaid_leave_deduction', 'absence_deduction',
                    'gross_pay', 'sss', 'philhealth', 'pagibig', 'sss_msc', 'sss_er', 'sss_ec', 'philhealth_er', 'pagibig_er', 'withholding_tax',
                    'tax_adjustment', 'benefit_deductions', 'loan_deductions', 'total_deductions', 'net_pay'] as $column) {
                    $table->decimal($column, 12, 2)->default(0);
                }
                $table->integer('late_minutes')->default(0);
                $table->smallInteger('timesheet_count')->default(0);
                $table->string('notes')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
        if (! Schema::hasTable('employee_government_ids')) {
            Schema::create('employee_government_ids', function (Blueprint $table) {
                $table->string('employee_id')->primary();
                $table->string('sss_no')->nullable();
                $table->string('philhealth_no')->nullable();
                $table->string('pagibig_no')->nullable();
                $table->string('tin')->nullable();
            });
        }
        if (! Schema::hasTable('erp_settings')) {
            Schema::create('erp_settings', function (Blueprint $table) {
                $table->string('setting_key')->primary();
                $table->string('value');
                $table->string('description')->nullable();
            });
        }
        if (! Schema::hasTable('payroll_settings')) {
            Schema::create('payroll_settings', function (Blueprint $table) {
                $table->string('setting_key')->primary();
                $table->string('value');
                $table->string('label')->nullable();
            });
        }
        foreach (['tax_brackets', 'annual_tax_brackets'] as $name) {
            if (! Schema::hasTable($name)) {
                Schema::create($name, function (Blueprint $table) {
                    $table->string('bracket_id')->primary();
                    $table->decimal('lower_bound', 14, 2);
                    $table->decimal('base_tax', 14, 2);
                    $table->decimal('rate', 6, 4);
                });
            }
        }
    }

    /** Restaurant bills, banquets, attendance and the service charge pools, on top of payroll() and compensation(). */
    public static function serviceCharge(): void
    {
        self::compensation();
        self::payroll();
        Schema::create('rest_orders', function (Blueprint $table) {
            $table->string('order_id')->primary();
            $table->string('status');
            $table->dateTime('closed_at')->nullable();
            $table->decimal('service_charge_net', 12, 2)->default(0);
        });
        Schema::create('rest_events', function (Blueprint $table) {
            $table->string('event_id')->primary();
            $table->string('status');
            $table->date('event_date');
            $table->decimal('service_charge_net', 12, 2)->default(0);
        });
        Schema::create('attendance', function (Blueprint $table) {
            $table->string('attendance_id')->primary();
            $table->string('user_id');
            $table->dateTime('clock_in');
            $table->dateTime('clock_out')->nullable();
        });
        Schema::create('service_charge_pools', function (Blueprint $table) {
            $table->string('period_id')->primary();
            foreach (['collected', 'available', 'distributed', 'carried'] as $column) {
                $table->decimal($column, 12, 2)->default(0);
            }
            $table->integer('covered_count')->default(0);
            $table->decimal('total_days', 8, 2)->default(0);
            $table->decimal('per_day', 12, 4)->default(0);
            $table->dateTime('computed_at')->nullable();
        });
    }

    /** Everything payroll computation reads from HR3 and HR4, on top of serviceCharge(), benefits() and loans(). */
    public static function periods(): void
    {
        self::serviceCharge();
        self::benefits();
        self::loans();
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        $pdo->sqliteCreateFunction('YEAR', fn ($date) => $date === null ? null : (int) substr((string) $date, 0, 4));
        Schema::table('attendance', function (Blueprint $table) {
            $table->string('employee_id')->nullable();
            $table->string('schedule_id')->nullable();
            $table->decimal('hours_worked', 6, 2)->nullable();
        });
        Schema::create('timesheet', function (Blueprint $table) {
            $table->string('timesheet_id')->primary();
            $table->string('user_id')->nullable();
            $table->string('employee_id')->nullable();
            $table->date('period_start');
            $table->decimal('total_hours', 6, 2)->default(0);
            $table->decimal('overtime_hours', 6, 2)->default(0);
            $table->decimal('undertime_hours', 6, 2)->default(0);
            $table->integer('late_minutes')->default(0);
            $table->string('status')->default('Pending');
        });
        Schema::create('timesheet_cutoffs', function (Blueprint $table) {
            $table->string('cutoff_id')->primary();
            $table->string('status');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('closed_by')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->string('override_reason')->nullable();
            $table->text('checklist')->nullable();
            $table->string('reopened_by')->nullable();
            $table->dateTime('reopened_at')->nullable();
            $table->string('reopen_reason')->nullable();
        });
        Schema::create('holiday_types', function (Blueprint $table) {
            $table->string('holiday_type_id')->primary();
            $table->string('pay_rule');
        });
        Schema::create('holidays', function (Blueprint $table) {
            $table->string('holiday_id')->primary();
            $table->string('holiday_type_id');
            $table->date('holiday_date');
            $table->string('status')->default('Active');
        });
        Schema::create('leave_types', function (Blueprint $table) {
            $table->string('leave_type_id')->primary();
            $table->boolean('is_paid')->default(true);
        });
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->string('leave_id')->primary();
            $table->string('employee_id');
            $table->string('leave_type_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('half_day')->nullable();
            $table->text('counted_dates')->nullable();
            $table->string('status');
        });
        Schema::create('absences', function (Blueprint $table) {
            $table->string('absence_id')->primary();
            $table->string('employee_id');
            $table->date('absence_date');
            $table->decimal('days', 4, 2)->default(1);
            $table->string('status')->default('Recorded');
            $table->string('absence_type')->default('Unexcused');
            $table->string('payroll_period_id')->nullable();
            $table->decimal('deducted_amount', 12, 2)->default(0);
            $table->boolean('penalty_applied')->default(false);
        });
        Schema::create('employee_schedules', function (Blueprint $table) {
            $table->string('schedule_id')->primary();
            $table->string('employee_id');
            $table->date('work_date');
            $table->string('shift_id')->nullable();
            $table->string('status')->default('scheduled');
            $table->boolean('rest_day_work')->default(false);
        });
        Schema::create('employee_leave_balance', function (Blueprint $table) {
            $table->id();
            $table->string('employee_id');
            $table->decimal('converted_days', 6, 2)->default(0);
            $table->string('converted_period_id')->nullable();
            $table->dateTime('closed_at')->nullable();
        });
        Schema::create('overtime_requests', function (Blueprint $table) {
            $table->string('request_id')->primary();
            $table->string('employee_id');
            $table->date('work_date');
            $table->decimal('hours', 6, 2);
            $table->string('status');
        });
        Schema::create('ob_requests', function (Blueprint $table) {
            $table->string('ob_id')->primary();
            $table->string('employee_id');
            $table->date('work_date');
            $table->decimal('hours', 6, 2);
            $table->string('status');
        });
    }

    private static function payrollPeriods(): void
    {
        if (! Schema::hasTable('payroll_periods')) {
            Schema::create('payroll_periods', function (Blueprint $table) {
                $table->string('period_id')->primary();
                $table->string('name')->nullable();
                $table->string('run_type')->default('Regular');
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->date('pay_date')->nullable();
                $table->string('status')->default('Open');
                $table->string('computed_by')->nullable();
                $table->timestamp('computed_at')->nullable();
                $table->string('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->string('released_by')->nullable();
                $table->timestamp('released_at')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    /** Diagnostic scheduling: clinics, packages, requests and their history, plus the profile columns the form reads. */
    public static function diagnostics(): void
    {
        self::shared();
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable();
        });
        Schema::table('departments', function (Blueprint $table) {
            $table->string('code')->nullable();
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->date('dob')->nullable();
            $table->string('gender')->nullable();
            $table->string('phone')->nullable();
            $table->string('personal_email')->nullable();
        });
        if (! Schema::hasTable('positions')) {
            Schema::create('positions', function (Blueprint $table) {
                $table->string('position_id')->primary();
                $table->string('title');
                $table->string('grade')->nullable();
                $table->string('department_id')->nullable();
                $table->boolean('is_managerial')->default(false);
            });
        }
        if (! Schema::hasTable('notification_department_status')) {
            Schema::create('notification_department_status', function (Blueprint $table) {
                $table->string('department')->primary();
                $table->boolean('is_enabled')->default(true);
            });
        }
        Schema::create('erp_settings', function (Blueprint $table) {
            $table->string('setting_key')->primary();
            $table->string('value')->nullable();
            $table->string('description')->nullable();
        });
        Schema::create('diag_branches', function (Blueprint $table) {
            $table->string('branch_id')->primary();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('region');
            $table->string('contact_no');
            $table->string('email');
            $table->string('address');
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable();
        });
        Schema::create('diag_packages', function (Blueprint $table) {
            $table->string('package_id')->primary();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('tier')->unique();
            $table->text('tests');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('diag_requests', function (Blueprint $table) {
            $table->string('request_id')->primary();
            $table->integer('seq')->nullable();
            $table->string('ref_no')->nullable()->unique();
            $table->string('employee_id');
            $table->string('department_id')->nullable();
            $table->string('branch_id');
            $table->date('schedule_date');
            $table->string('patient_name');
            $table->integer('age')->nullable();
            $table->string('gender')->nullable();
            $table->string('position_title')->nullable();
            $table->string('cost_center')->nullable();
            $table->string('mobile')->nullable();
            $table->string('email')->nullable();
            $table->string('package_id')->nullable();
            $table->string('status')->default('For Approval');
            $table->string('latest_note')->nullable();
            $table->date('proposed_date')->nullable();
            $table->string('referral_file')->nullable();
            $table->string('referral_sent_to')->nullable();
            $table->string('signatory_name')->nullable();
            $table->string('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('endorsed_by')->nullable();
            $table->timestamp('endorsed_at')->nullable();
            $table->date('actual_checkup_date')->nullable();
            $table->string('routing_slip_file')->nullable();
            $table->string('routing_slip_name')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('soa_ref')->nullable();
            $table->date('soa_date')->nullable();
            $table->decimal('soa_amount', 12, 2)->nullable();
            $table->date('soa_due_date')->nullable();
            $table->string('billed_by')->nullable();
            $table->timestamp('billed_at')->nullable();
            $table->string('created_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable();
        });
        // MariaDB numbers seq with AUTO_INCREMENT; SQLite only does that for the primary key.
        DB::unprepared('CREATE TRIGGER diag_requests_seq AFTER INSERT ON diag_requests WHEN NEW.seq IS NULL BEGIN
            UPDATE diag_requests SET seq = (SELECT COALESCE(MAX(seq), 0) + 1 FROM diag_requests) WHERE request_id = NEW.request_id; END');
        Schema::create('diag_request_events', function (Blueprint $table) {
            $table->string('event_id')->primary();
            $table->string('request_id');
            $table->string('action');
            $table->text('note')->nullable();
            $table->string('actor_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public static function user(string $id, array $grants = []): User
    {
        DB::table('users')->insert(['user_id' => $id, 'username' => $id]);
        DB::table('roles')->insert(['role_id' => $id, 'name' => $id]);
        DB::table('user_roles')->insert(['role_id' => $id, 'user_id' => $id]);
        foreach ($grants as $permission => $scope) {
            if (! DB::table('permissions')->where('permission_id', $permission)->exists()) {
                DB::table('permissions')->insert(['permission_id' => $permission, 'name' => $permission]);
            }
            DB::table('role_permissions')->insert(['role_id' => $id, 'permission_id' => $permission, 'scope' => $scope]);
        }

        return User::findOrFail($id);
    }
}
