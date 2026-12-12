<?php

namespace Tests\Feature\Booking;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tables the guest website reads in the SQLite feature tests. */
final class BookingSchema
{
    public static function base(): void
    {
        foreach (['erp_settings' => 'value', 'payroll_settings' => 'value', 'system_settings' => 'setting_value'] as $name => $column) {
            Schema::create($name, function (Blueprint $table) use ($column) {
                $table->string('setting_key')->primary();
                $table->string($column)->nullable();
            });
        }
        Schema::create('rate_limits', function (Blueprint $table) {
            $table->id();
            $table->string('bucket');
            $table->string('ip_address');
            $table->timestamp('hit_at')->useCurrent();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->string('user_id')->primary();
            $table->string('username');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('roles', fn (Blueprint $table) => $table->string('role_id')->primary());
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
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->increments('id');
            $table->string('user_id')->nullable();
            $table->string('title')->nullable();
            $table->text('message')->nullable();
            $table->string('source_table')->nullable();
            $table->string('source_id')->nullable();
            $table->string('link')->nullable();
            $table->boolean('is_read')->default(false);
            $table->boolean('is_action')->default(false);
            $table->string('type')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('site_photos', function (Blueprint $table) {
            $table->string('photo_id')->primary();
            $table->string('owner_type');
            $table->string('owner_id');
            $table->string('file');
            $table->string('caption')->nullable();
            $table->integer('sort_order')->default(0);
        });
        Schema::create('hotel_guests', function (Blueprint $table) {
            $table->string('guest_id')->primary();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
        });
        Schema::create('hotel_room_types', function (Blueprint $table) {
            $table->string('type_id')->primary();
            $table->string('name');
            $table->integer('max_guests')->default(2);
            $table->boolean('is_active')->default(true);
        });
        Schema::create('hotel_reservations', function (Blueprint $table) {
            $table->string('reservation_id')->primary();
            $table->string('res_no');
            $table->string('guest_id');
            $table->string('type_id');
            $table->date('arrival');
            $table->date('departure');
            $table->string('status');
            $table->string('feedback_token')->nullable();
        });
        Schema::create('hotel_feedback', function (Blueprint $table) {
            $table->string('feedback_id')->primary();
            $table->string('reservation_id')->unique();
            $table->string('guest_id');
            $table->tinyInteger('rating');
            $table->text('comments')->nullable();
            $table->string('source');
        });
    }
}
