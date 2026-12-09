<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('notifier writes the legacy bell row when needs_action is not installed yet', function () {
    Schema::create('notifications', function (Blueprint $table): void {
        $table->bigIncrements('notification_id');
        $table->string('recipient_role');
        $table->string('recipient_id', 36)->nullable();
        $table->string('department_id', 36)->nullable();
        $table->string('source_table', 50);
        $table->string('source_id', 100);
        $table->string('title', 255);
        $table->text('message');
        $table->boolean('is_read')->default(false);
        $table->boolean('is_enabled')->default(true);
        $table->timestamps();
    });

    app(App\Support\Notifications\Notifier::class)->user(
        'employee', 'employee-1', 'department-1', 'purchase_requests', 'request-1',
        'Review needed', 'A request needs review.', false, true,
    );
    $row = DB::table('notifications')->first();

    expect($row->recipient_role)->toBe('employee')
        ->and($row->recipient_id)->toBe('employee-1')
        ->and($row->source_table)->toBe('purchase_requests')
        ->and((bool) $row->is_enabled)->toBeFalse();
});

test('permission notifications reach only active approvers with the requested scope', function () {
    Schema::create('permissions', function (Blueprint $table): void {
        $table->string('permission_id', 36)->primary();
        $table->string('name');
    });
    Schema::create('user_roles', function (Blueprint $table): void {
        $table->string('user_id', 36);
        $table->string('role_id', 36);
    });
    Schema::create('role_permissions', function (Blueprint $table): void {
        $table->string('role_id', 36);
        $table->string('permission_id', 36);
        $table->string('scope');
    });
    Schema::create('users', function (Blueprint $table): void {
        $table->string('user_id', 36)->primary();
        $table->boolean('is_active');
    });
    Schema::create('employees', function (Blueprint $table): void {
        $table->string('employee_id', 36)->primary();
        $table->string('user_id', 36);
        $table->string('department_id', 36)->nullable();
    });
    Schema::create('notifications', function (Blueprint $table): void {
        $table->bigIncrements('notification_id');
        $table->string('recipient_role');
        $table->string('recipient_id', 36)->nullable();
        $table->string('department_id', 36)->nullable();
        $table->string('source_table', 50);
        $table->string('source_id', 100);
        $table->string('title', 255);
        $table->text('message');
        $table->boolean('is_read')->default(false);
        $table->boolean('is_enabled')->default(true);
        $table->boolean('needs_action')->default(false);
        $table->timestamps();
    });
    DB::table('permissions')->insert(['permission_id' => 'perm-1', 'name' => 'purchase.approve']);
    DB::table('users')->insert([
        ['user_id' => 'user-1', 'is_active' => true],
        ['user_id' => 'user-2', 'is_active' => true],
        ['user_id' => 'user-3', 'is_active' => false],
    ]);
    DB::table('employees')->insert([
        ['employee_id' => 'employee-1', 'user_id' => 'user-1', 'department_id' => 'dept-1'],
        ['employee_id' => 'employee-2', 'user_id' => 'user-2', 'department_id' => 'dept-2'],
        ['employee_id' => 'employee-3', 'user_id' => 'user-3', 'department_id' => 'dept-1'],
    ]);
    DB::table('user_roles')->insert([
        ['user_id' => 'user-1', 'role_id' => 'role-1'],
        ['user_id' => 'user-2', 'role_id' => 'role-2'],
        ['user_id' => 'user-3', 'role_id' => 'role-3'],
    ]);
    DB::table('role_permissions')->insert([
        ['role_id' => 'role-1', 'permission_id' => 'perm-1', 'scope' => 'department'],
        ['role_id' => 'role-2', 'permission_id' => 'perm-1', 'scope' => 'department'],
        ['role_id' => 'role-3', 'permission_id' => 'perm-1', 'scope' => 'department'],
    ]);

    $notified = app(App\Support\Notifications\Notifier::class)->permission(
        'purchase.approve', 'dept-1', 'purchase_requests', 'pr-1', 'Review', 'Review request.', ['scope' => 'department'],
    );

    expect($notified)->toBe(1)
        ->and(DB::table('notifications')->pluck('recipient_id')->all())->toBe(['user-1']);
});
