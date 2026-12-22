<?php

namespace Tests\Feature\Booking;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Core1\Hotel\LoyaltySchema;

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
        Schema::create('user_audit_logs', function (Blueprint $table) {
            $table->string('audit_id')->primary();
            $table->string('actor_user_id')->nullable();
            $table->string('target_user_id')->nullable();
            $table->string('action');
            $table->text('details');
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('site_photos', function (Blueprint $table) {
            $table->string('photo_id')->primary();
            $table->string('owner_type');
            $table->string('owner_id');
            $table->string('file');
            $table->string('caption')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamp('created_at')->useCurrent();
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

    /** The Lost & Found inquiry tables (on top of base()). */
    public static function lostFound(): void
    {
        Schema::create('erp_sequences', function (Blueprint $table) {
            $table->string('prefix');
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_no')->default(0);
            $table->primary(['prefix', 'year']);
        });
        Schema::create('hr_configurable_types', function (Blueprint $table) {
            $table->string('type_id')->primary();
            $table->string('group_key');
            $table->string('name');
            $table->string('system_key')->nullable();
            $table->string('behavior_key')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
        });
        Schema::create('lost_items', function (Blueprint $table) {
            $table->string('item_id')->primary();
            $table->string('tag_no')->nullable();
            $table->string('category')->nullable();
            $table->string('description')->nullable();
            $table->string('status')->default('In storage');
        });
        Schema::create('lost_inquiries', function (Blueprint $table) {
            $table->string('inquiry_id')->primary();
            $table->string('ref_no')->unique();
            $table->string('source');
            $table->string('guest_name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('guest_id')->nullable();
            $table->string('reservation_id')->nullable();
            $table->string('category')->nullable();
            $table->string('description');
            $table->string('lost_place')->nullable();
            $table->date('lost_on')->nullable();
            $table->string('status')->default('Open');
            $table->string('item_id')->nullable();
            $table->string('close_note')->nullable();
            $table->string('created_by')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->dateTime('created_at')->useCurrent();
        });
    }

    /** QR ordering (on top of base(); base() has hotel_guests and site_photos). */
    public static function qr(): void
    {
        if (! Schema::hasTable('erp_sequences')) {
            Schema::create('erp_sequences', function (Blueprint $table) {
                $table->string('prefix');
                $table->unsignedSmallInteger('year');
                $table->unsignedInteger('last_no')->default(0);
                $table->primary(['prefix', 'year']);
            });
        }
        if (! Schema::hasTable('hr_configurable_types')) {
            Schema::create('hr_configurable_types', function (Blueprint $table) {
                $table->string('type_id')->primary();
                $table->string('group_key');
                $table->string('name');
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
            });
        }
        Schema::table('hotel_reservations', fn (Blueprint $table) => $table->string('room_id')->nullable());
        Schema::create('rest_outlets', function (Blueprint $table) {
            $table->string('outlet_id')->primary();
            $table->string('name');
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('show_online')->default(true);
            $table->boolean('takes_bookings')->default(true);
        });
        Schema::create('rest_tables', function (Blueprint $table) {
            $table->string('table_id')->primary();
            $table->string('outlet_id');
            $table->string('name');
            $table->string('qr_key')->nullable();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('hotel_rooms', function (Blueprint $table) {
            $table->string('room_id')->primary();
            $table->string('room_no');
            $table->string('qr_key')->nullable();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('rest_menu_items', function (Blueprint $table) {
            $table->string('menu_item_id')->primary();
            $table->string('name');
            $table->string('category');
            $table->string('kind')->default('Food');
            $table->decimal('price', 12, 2);
            $table->string('description')->nullable();
            $table->boolean('is_available')->default(true);
        });
        Schema::create('rest_qr_orders', function (Blueprint $table) {
            $table->string('qr_order_id')->primary();
            $table->string('ref_no');
            $table->string('outlet_id');
            $table->string('order_type');
            $table->string('table_id')->nullable();
            $table->string('room_id')->nullable();
            $table->string('kiosk_id')->nullable();
            $table->string('reservation_id')->nullable();
            $table->string('guest_name')->nullable();
            $table->string('note')->nullable();
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->string('guest_token');
            $table->string('status')->default('Pending');
            $table->string('reject_reason')->nullable();
            $table->dateTime('handled_at')->nullable();
            $table->dateTime('created_at')->useCurrent();
        });
        Schema::create('rest_qr_order_lines', function (Blueprint $table) {
            $table->string('line_id')->primary();
            $table->string('qr_order_id');
            $table->string('menu_item_id');
            $table->string('name');
            $table->string('kind');
            $table->integer('qty');
            $table->decimal('unit_price', 12, 2);
            $table->string('notes')->nullable();
        });
        Schema::create('rest_order_lines', function (Blueprint $table) {
            $table->string('line_id')->primary();
            $table->string('qr_order_id')->nullable();
            $table->string('name');
            $table->integer('qty');
            $table->decimal('unit_price', 12, 2);
            $table->string('notes')->nullable();
            $table->string('kitchen_status')->default('Queued');
        });
    }

    /** Guest accounts and table requests (on top of base() and qr()). */
    public static function accounts(): void
    {
        Schema::create('booking_customers', function (Blueprint $table) {
            $table->string('customer_id')->primary();
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->string('first_name');
            $table->string('last_name');
            $table->string('phone')->nullable();
            $table->dateTime('consent_accepted_at')->nullable();
            $table->dateTime('email_verified_at')->nullable();
            $table->string('verify_token_hash')->nullable();
            $table->dateTime('verify_expires_at')->nullable();
            $table->string('reset_token_hash')->nullable();
            $table->dateTime('reset_expires_at')->nullable();
        });
        Schema::table('hotel_reservations', function (Blueprint $table) {
            $table->decimal('stay_total', 12, 2)->default(0);
            $table->dateTime('created_at')->nullable();
        });
        Schema::create('rest_table_bookings', function (Blueprint $table) {
            $table->string('booking_id')->primary();
            $table->string('booking_no');
            $table->string('outlet_id');
            $table->string('guest_name');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->integer('party_size');
            $table->dateTime('reserved_at');
            $table->string('status');
            $table->string('source')->nullable();
            $table->string('notes')->nullable();
            $table->string('review_note')->nullable();
            $table->dateTime('created_at')->useCurrent();
        });
        // The account page also shows the guest's loyalty points.
        if (! Schema::hasColumn('hotel_guests', 'blacklisted')) {
            Schema::table('hotel_guests', fn (Blueprint $table) => $table->boolean('blacklisted')->default(false));
        }
        LoyaltySchema::tables();
    }

    /** The landing page (on top of base(), qr() and accounts()). */
    public static function home(): void
    {
        Schema::table('hotel_room_types', function (Blueprint $table) {
            $table->string('code')->nullable();
            $table->decimal('base_rate', 12, 2)->default(0);
            $table->decimal('extra_person_rate', 12, 2)->default(0);
            $table->integer('sort_order')->default(0);
            $table->string('description')->nullable();
            $table->string('bed')->nullable();
            $table->integer('size_sqm')->nullable();
        });
        Schema::table('hotel_reservations', function (Blueprint $table) {
            $table->integer('adults')->default(1);
            $table->decimal('rate', 12, 2)->default(0);
            $table->string('source')->nullable();
            $table->string('special_requests')->nullable();
        });
        Schema::table('hotel_guests', fn (Blueprint $table) => $table->timestamp('created_at')->useCurrent());
        Schema::table('hotel_rooms', function (Blueprint $table) {
            $table->string('type_id')->nullable();
            $table->string('housekeeping_status')->default('Clean');
        });
        Schema::create('hotel_rates', function (Blueprint $table) {
            $table->string('type_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('rate', 12, 2);
        });
        Schema::create('facilities', function (Blueprint $table) {
            $table->string('facility_id')->primary();
            $table->string('name');
            $table->string('type');
            $table->integer('capacity')->default(0);
            $table->boolean('is_active')->default(true);
        });
    }

    /** The self-service kiosk devices (on top of the other tables). */
    public static function kiosk(): void
    {
        Schema::create('guest_kiosks', function (Blueprint $table) {
            $table->string('kiosk_id')->primary();
            $table->string('name');
            $table->string('device_key');
            $table->string('outlet_id')->nullable();
            $table->boolean('takes_rooms')->default(false);
            $table->boolean('is_active')->default(true);
            $table->dateTime('last_seen_at')->nullable();
        });
        Schema::table('hotel_room_types', fn (Blueprint $table) => $table->string('amenities')->nullable());
    }
}
