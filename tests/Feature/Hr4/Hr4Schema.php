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
