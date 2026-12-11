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
            $table->string('last_name')->nullable();
            $table->string('employee_code')->nullable();
            $table->string('status')->nullable();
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

    /** Departments, benefit types, plans, enrolments and the notification bell. */
    public static function benefits(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->string('department_id')->primary();
            $table->string('name');
        });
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

    /** A user whose one role grants each permission => scope given ('none' grants nothing). */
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
