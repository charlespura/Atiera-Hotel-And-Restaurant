<?php

namespace Tests\Feature\Core1\Hotel;

use App\Core1\Hotel\HotelOperations;
use App\Core1\Hotel\LoyaltyMembers;
use App\Core2\Restaurant\PosService;
use App\Core2\Restaurant\SaleCloser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Assert;
use Tests\Feature\Hr4\Hr4Schema;

/**
 * The tables of the loyalty tests, with the column types of database/schema and the migrations, but without foreign
 * keys or required columns, so a test fills in only what it needs (database/migrations/20270112_guest_loyalty.sql).
 */
final class LoyaltySchema
{
    /** The loyalty and senior/PWD tables, and their columns on the bills and stays a test has. */
    public static function tables(): void
    {
        DB::unprepared("
            CREATE TABLE loyalty_members (member_id char(36) NOT NULL PRIMARY KEY, member_no varchar(20) NULL UNIQUE, guest_id char(36) NULL UNIQUE, email varchar(128) NULL UNIQUE,
                status enum('Active','Paused') NULL DEFAULT 'Active', status_note varchar(255) NULL, birth_month tinyint(4) NULL, birth_day tinyint(4) NULL,
                join_source enum('Front desk','Website') NULL DEFAULT 'Front desk', joined_at datetime NULL, last_activity_at datetime NULL,
                expiry_warned_at datetime NULL, created_by char(36) NULL);
            CREATE TABLE loyalty_points (entry_id bigint(20) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, member_id char(36) NULL,
                kind enum('Earned','Used','Returned','Bonus','Adjusted','Expired') NULL, points int(11) NULL, amount decimal(12,2) NULL DEFAULT 0,
                source varchar(32) NULL, source_id varchar(64) NULL, description varchar(255) NULL, requested_by char(36) NULL, approved_by char(36) NULL,
                created_at datetime NULL, UNIQUE (kind, source, source_id), CHECK (points <> 0));
            CREATE TABLE loyalty_codes (code_id char(36) NOT NULL PRIMARY KEY, member_id char(36) NULL, source varchar(32) NULL, source_id char(36) NULL, points int(11) NULL,
                code_hash char(64) NULL, attempts tinyint(4) NULL DEFAULT 0, expires_at datetime NULL, used_at datetime NULL, created_by char(36) NULL,
                created_at datetime NULL);
        ");
        if (Schema::hasTable('rest_orders')) {
            foreach (['member_id char(36)', 'member_added_by char(36)', 'points_used int DEFAULT 0', 'points_discount decimal(12,2) DEFAULT 0'] as $column) {
                DB::unprepared("ALTER TABLE rest_orders ADD COLUMN $column");
            }
        }
        self::seniorPwd();
    }

    /** database/migrations/20270113_senior_pwd_discount.sql, for the tables a test has. */
    public static function seniorPwd(): void
    {
        DB::unprepared("
            CREATE TABLE IF NOT EXISTS senior_pwd_guests (person_id char(36) NOT NULL PRIMARY KEY, bill_type varchar(32) NULL, bill_id char(36) NULL, kind enum('Senior citizen','PWD') NULL,
                full_name varchar(160) NULL, id_no varchar(255) NULL, created_by char(36) NULL, created_at datetime NULL);
        ");
        $columns = [
            'rest_orders' => ['benefit_count tinyint DEFAULT 0', 'benefit_net decimal(12,2) DEFAULT 0', 'benefit_vat decimal(12,2) DEFAULT 0', 'benefit_discount decimal(12,2) DEFAULT 0'],
            'hotel_reservations' => ['benefit_count tinyint DEFAULT 0', 'benefit_sharing tinyint DEFAULT 0'],
            'hotel_folio_items' => ['own_use tinyint(1) DEFAULT 0', 'benefit_of char(36)', 'benefit_net decimal(12,2) DEFAULT 0', 'benefit_vat decimal(12,2) DEFAULT 0', 'benefit_discount decimal(12,2) DEFAULT 0'],
        ];
        foreach ($columns as $table => $names) {
            foreach (Schema::hasTable($table) ? $names : [] as $column) {
                DB::unprepared("ALTER TABLE $table ADD COLUMN $column");
            }
        }
        if (Schema::hasTable('fin_accounts')) {
            DB::table('fin_accounts')->insertOrIgnore(['account_code' => '4800', 'name' => 'Senior citizen and PWD discounts']);
        }
    }

    /** Everything a stay, a restaurant bill and the staff pages about them read. */
    public static function hotelAndRestaurant(): void
    {
        Hr4Schema::access();
        DB::unprepared("
            ALTER TABLE users ADD COLUMN email varchar(254) NULL;
            ALTER TABLE users ADD COLUMN manager_pin_hash varchar(255) NULL;
            ALTER TABLE users ADD COLUMN manager_pin_locked_until datetime NULL;
            ALTER TABLE employees ADD COLUMN personal_email varchar(254) NULL;
            CREATE TABLE departments (department_id char(36) NOT NULL PRIMARY KEY, name varchar(128) NULL);
            CREATE TABLE notifications (id int NOT NULL AUTO_INCREMENT PRIMARY KEY, recipient_role enum('admin','manager','employee') NULL, recipient_id char(36) NULL,
                department_id char(36) NULL, source_table varchar(50) NULL, source_id varchar(100) NULL, title varchar(255) NULL, message text NULL,
                is_enabled tinyint(1) NULL DEFAULT 1, needs_action tinyint(1) NULL DEFAULT 0);
            CREATE TABLE manager_pin_attempts (id int NOT NULL AUTO_INCREMENT PRIMARY KEY, manager_user_id char(36) NULL, attempted_at datetime NULL DEFAULT CURRENT_TIMESTAMP);
            CREATE TABLE erp_settings (setting_key varchar(64) NOT NULL PRIMARY KEY, value varchar(255) NULL, description varchar(255) NULL);
            CREATE TABLE system_settings (setting_key varchar(64) NOT NULL PRIMARY KEY, setting_value varchar(255) NULL);
            CREATE TABLE erp_sequences (prefix varchar(8) NULL, year smallint(6) NULL, last_no int(11) NULL DEFAULT 0, PRIMARY KEY (prefix, year));
            CREATE TABLE hr_configurable_types (type_id char(36) NOT NULL PRIMARY KEY, group_key varchar(40) NULL, name varchar(100) NULL, system_key varchar(40) NULL, behavior_key varchar(40) NULL,
                sort_order smallint(6) NULL DEFAULT 0, is_active tinyint(1) NULL DEFAULT 1);
            CREATE TABLE fin_accounts (account_code varchar(10) NOT NULL PRIMARY KEY, name varchar(128) NULL, is_active tinyint(1) NULL DEFAULT 1, is_cash tinyint(1) NULL DEFAULT 0);
            CREATE TABLE fin_customers (customer_id char(36) NOT NULL PRIMARY KEY, name varchar(160) NULL, terms_days smallint(6) NULL DEFAULT 30, is_active tinyint(1) NULL DEFAULT 1);
            CREATE TABLE fin_invoices (invoice_id char(36) NOT NULL PRIMARY KEY, invoice_no varchar(20) NULL, customer_id char(36) NULL, invoice_date date NULL, due_date date NULL,
                description varchar(255) NULL, source varchar(32) NULL, source_id char(36) NULL, net_amount decimal(14,2) NULL, vat_amount decimal(14,2) NULL,
                total decimal(14,2) NULL, created_by char(36) NULL);
            CREATE TABLE fin_invoice_lines (line_id char(36) NOT NULL PRIMARY KEY, invoice_id char(36) NULL, description varchar(255) NULL, account_code varchar(10) NULL,
                department_id char(36) NULL, amount decimal(14,2) NULL);
            CREATE TABLE fin_journal (entry_id char(36) NOT NULL PRIMARY KEY, entry_no varchar(20) NULL UNIQUE, entry_date date NULL, description varchar(255) NULL, source varchar(32) NULL,
                source_id char(36) NULL, status enum('Draft','Posted','Void') NULL, created_by char(36) NULL, approved_by char(36) NULL, posted_at datetime NULL,
                UNIQUE (source, source_id));
            CREATE TABLE fin_journal_lines (line_id char(36) NOT NULL PRIMARY KEY, entry_id char(36) NULL, account_code varchar(10) NULL, department_id char(36) NULL,
                debit decimal(14,2) NULL DEFAULT 0, credit decimal(14,2) NULL DEFAULT 0, memo varchar(255) NULL);
            CREATE TABLE hotel_guests (guest_id char(36) NOT NULL PRIMARY KEY, first_name varchar(80) NULL, last_name varchar(80) NULL, email varchar(128) NULL, phone varchar(40) NULL,
                id_type varchar(40) NULL, id_number varchar(255) NULL, nationality varchar(60) NULL, address varchar(255) NULL, notes varchar(500) NULL,
                vip tinyint(1) NULL DEFAULT 0, blacklisted tinyint(1) NULL DEFAULT 0, created_at datetime NULL DEFAULT CURRENT_TIMESTAMP);
            CREATE TABLE hotel_room_types (type_id char(36) NOT NULL PRIMARY KEY, code varchar(12) NULL, name varchar(80) NULL, base_rate decimal(12,2) NULL,
                max_guests tinyint(4) NULL DEFAULT 2, extra_person_rate decimal(12,2) NULL DEFAULT 0, sort_order smallint(6) NULL DEFAULT 0,
                is_active tinyint(1) NULL DEFAULT 1);
            CREATE TABLE hotel_rates (rate_id char(36) NOT NULL PRIMARY KEY, type_id char(36) NULL, start_date date NULL, end_date date NULL, rate decimal(12,2) NULL);
            CREATE TABLE hotel_rooms (room_id char(36) NOT NULL PRIMARY KEY, room_no varchar(10) NULL, type_id char(36) NULL,
                housekeeping_status enum('Clean','Dirty','Inspected','Out of order') NULL DEFAULT 'Clean', status_note varchar(255) NULL, floor tinyint(4) NULL,
                is_active tinyint(1) NULL DEFAULT 1);
            CREATE TABLE hotel_reservations (reservation_id char(36) NOT NULL PRIMARY KEY, res_no varchar(20) NULL, guest_id char(36) NULL, type_id char(36) NULL, room_id char(36) NULL,
                arrival date NULL, departure date NULL, adults tinyint(4) NULL DEFAULT 2, children tinyint(4) NULL DEFAULT 0, rate decimal(12,2) NULL,
                stay_total decimal(12,2) NULL, source enum('Walk-in','Phone','Email','Online','Travel agency','Corporate','Kiosk') NULL,
                special_requests varchar(500) NULL, deposit_required decimal(12,2) NULL DEFAULT 0, created_by char(36) NULL, confirmed_by char(36) NULL,
                cancel_reason varchar(255) NULL, customer_id char(36) NULL, status enum('Request','Confirmed','Checked in','Checked out','Cancelled','No-show') NULL,
                deposit_applied tinyint(1) NULL DEFAULT 1, checked_in_at datetime NULL, checked_out_at datetime NULL, feedback_token char(32) NULL,
                created_at datetime NULL DEFAULT CURRENT_TIMESTAMP);
            CREATE TABLE hotel_folio_items (item_id char(36) NOT NULL PRIMARY KEY, reservation_id char(36) NULL, posted_date date NULL,
                kind enum('Room','Restaurant','Transport','Laundry','Minibar','Other','Discount','Payment','Deposit','City ledger','Refund','Senior/PWD discount') NULL,
                description varchar(255) NULL, amount decimal(12,2) NULL, method varchar(20) NULL, reference_no varchar(64) NULL, source varchar(32) NULL,
                source_id varchar(36) NULL, entry_id char(36) NULL, created_by char(36) NULL, requested_by char(36) NULL, approved_by char(36) NULL,
                created_at datetime NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE (reservation_id, source, source_id));
            CREATE TABLE hotel_room_moves (move_id char(36) NOT NULL PRIMARY KEY, reservation_id char(36) NULL, from_room_id char(36) NULL, to_room_id char(36) NULL, old_rate decimal(12,2) NULL,
                new_rate decimal(12,2) NULL, reason varchar(255) NULL, needs_repair tinyint(1) NULL DEFAULT 0, moved_by char(36) NULL,
                moved_at datetime NULL DEFAULT CURRENT_TIMESTAMP);
            CREATE TABLE hotel_bill_prints (print_id char(36) NOT NULL PRIMARY KEY, reservation_id char(36) NULL, paper enum('Bill so far','Final bill') NULL, copy_no smallint(5) unsigned NULL,
                total decimal(12,2) NULL, balance decimal(12,2) NULL, printed_by char(36) NULL, printed_at datetime NULL, UNIQUE (reservation_id, paper, copy_no));
            CREATE TABLE hotel_payment_slips (print_id char(36) NOT NULL PRIMARY KEY, item_id char(36) NULL, slip_no varchar(20) NULL, copy_no smallint(5) unsigned NULL, printed_by char(36) NULL,
                printed_at datetime NULL, UNIQUE (item_id, copy_no), UNIQUE (slip_no, copy_no));
            CREATE TABLE hotel_bill_emails (reservation_id char(36) NOT NULL PRIMARY KEY, email varchar(128) NULL, status enum('Waiting','Sent','Failed') NULL, queued_at datetime NULL, sent_at datetime NULL);
            CREATE TABLE hotel_hk_tasks (task_id char(36) NOT NULL PRIMARY KEY, room_id char(36) NULL, task_date date NULL, kind varchar(100) NULL, notes varchar(255) NULL,
                UNIQUE (room_id, task_date, kind));
            CREATE TABLE fleet_trips (trip_id char(36) NOT NULL PRIMARY KEY, trip_no varchar(20) NULL, trip_type varchar(100) NULL, reservation_id char(36) NULL, pickup varchar(160) NULL, destination varchar(160) NULL, depart_at datetime NULL,
                charge_amount decimal(10,2) NULL DEFAULT 0,
                status enum('Requested','Approved','Dispatched','Completed','Rejected','Cancelled') NULL);
            CREATE TABLE rest_outlets (outlet_id char(36) NOT NULL PRIMARY KEY, name varchar(80) NULL, storeroom_id char(36) NULL, department_id char(36) NULL,
                is_active tinyint(1) NULL DEFAULT 1);
            CREATE TABLE rest_tables (table_id char(36) NOT NULL PRIMARY KEY, outlet_id char(36) NULL, name varchar(20) NULL, seats tinyint(4) NULL DEFAULT 4,
                is_active tinyint(1) NULL DEFAULT 1);
            CREATE TABLE rest_menu_items (menu_item_id char(36) NOT NULL PRIMARY KEY, name varchar(120) NULL, category varchar(100) NULL, kind enum('Food','Beverage') NULL,
                price decimal(10,2) NULL, is_available tinyint(1) NULL DEFAULT 1);
            CREATE TABLE rest_orders (order_id char(36) NOT NULL PRIMARY KEY, order_no varchar(20) NULL UNIQUE, outlet_id char(36) NULL,
                order_type enum('Dine-in','Take-out','Room service') NULL, table_id char(36) NULL, reservation_id char(36) NULL, guest_name varchar(120) NULL,
                covers tinyint(4) NULL DEFAULT 1, server_id char(36) NULL, opened_by char(36) NULL, subtotal decimal(12,2) NULL DEFAULT 0,
                discount decimal(12,2) NULL DEFAULT 0, discount_reason varchar(120) NULL, discount_requested_by char(36) NULL, discount_approved_by char(36) NULL,
                discount_requested_at datetime NULL, service_charge decimal(12,2) NULL DEFAULT 0, service_charge_net decimal(12,2) NULL DEFAULT 0,
                total decimal(12,2) NULL DEFAULT 0, status enum('Open','Paid','Charged to room','Void') NULL DEFAULT 'Open', void_reason varchar(255) NULL,
                void_requested_by char(36) NULL, void_approved_by char(36) NULL, void_requested_at datetime NULL, payment_method varchar(20) NULL,
                amount_tendered decimal(12,2) NULL, reference_no varchar(64) NULL, stock_note varchar(500) NULL, closed_by char(36) NULL, closed_at datetime NULL,
                opened_at datetime NULL DEFAULT CURRENT_TIMESTAMP);
            CREATE TABLE rest_order_lines (line_id char(36) NOT NULL PRIMARY KEY, order_id char(36) NULL, menu_item_id char(36) NULL, name varchar(120) NULL, kind enum('Food','Beverage') NULL,
                qty smallint(6) NULL, unit_price decimal(10,2) NULL, notes varchar(255) NULL, sent_at datetime NULL,
                kitchen_status enum('New','Preparing','Ready','Served','Void') NULL DEFAULT 'New', ready_at datetime NULL, void_reason varchar(255) NULL,
                void_requested_by char(36) NULL, void_approved_by char(36) NULL, void_requested_at datetime NULL, created_at datetime NULL DEFAULT CURRENT_TIMESTAMP);
            CREATE TABLE rest_bill_prints (print_id char(36) NOT NULL PRIMARY KEY, order_id char(36) NULL, paper enum('Bill','Receipt','Room slip') NULL, copy_no smallint(5) unsigned NULL,
                total decimal(12,2) NULL, printed_by char(36) NULL, printed_at datetime NULL, UNIQUE (order_id, paper, copy_no));
            CREATE TABLE site_photos (photo_id char(36) NOT NULL PRIMARY KEY, owner_type enum('room_type','outlet','site','menu_item') NULL, owner_id varchar(64) NULL,
                file varchar(255) NULL, caption varchar(160) NULL, sort_order int(11) NULL DEFAULT 0, created_at datetime NULL);
        ");
        self::tables();

        foreach (['1000' => 1, '1010' => 1, '1100' => 0, '1110' => 0, '2170' => 0, '2200' => 0, '2300' => 0, '4000' => 0, '4100' => 0, '4110' => 0, '4300' => 0, '4900' => 0] as $code => $cash) {
            DB::table('fin_accounts')->insert(['account_code' => (string) $code, 'name' => "Account $code", 'is_cash' => $cash]);
        }
        DB::table('hotel_room_types')->insert(['type_id' => 'type-1', 'code' => 'DLX', 'name' => 'Deluxe', 'base_rate' => 3000]);
        DB::table('hotel_rooms')->insert(['room_id' => 'room-1', 'room_no' => '101', 'type_id' => 'type-1']);
        DB::table('rest_outlets')->insert(['outlet_id' => 'out-1', 'name' => 'Cafe Atiera', 'department_id' => 'D-REST']);
        DB::table('rest_menu_items')->insert(['menu_item_id' => 'dish-1', 'name' => 'Kare-kare', 'category' => 'Mains', 'kind' => 'Food', 'price' => 1000]);
        // The manager whose PIN approves changes of points, voids and large discounts.
        Hr4Schema::user('boss', ['loyalty.manage' => 'all', 'pos.supervise' => 'all', 'frontdesk.supervise' => 'all']);
        DB::table('users')->where('user_id', 'boss')->update(['manager_pin_hash' => password_hash('246810', PASSWORD_BCRYPT, ['cost' => 4])]);
    }

    /** @return array{username: string, pin: string} */
    public static function pin(): array
    {
        return ['username' => 'boss', 'pin' => '246810'];
    }

    /** @return array<string, mixed> a new member with a guest profile of their own */
    public static function member(string $first = 'Ana', ?string $email = null, string $phone = '0917 123 4567', int $points = 0): array
    {
        $member = app(LoyaltyMembers::class)->enroll(
            ['first_name' => $first, 'last_name' => 'Reyes', 'email' => $email ?? strtolower($first).'@example.com', 'phone' => $phone], 'clerk');
        if ($points > 0) {
            self::give($member, $points);
        }

        return $member;
    }

    /** @param array<string, mixed> $member */
    public static function give(array $member, int $points, float $pesos = 0, ?string $at = null): void
    {
        static $n = 0;
        DB::table('loyalty_points')->insert(['member_id' => $member['member_id'], 'kind' => 'Earned', 'points' => $points, 'amount' => $pesos, 'source' => 'test',
            'source_id' => 'given-'.++$n, 'description' => 'Given by the test', 'created_at' => $at ?? now()->format('Y-m-d H:i:s')]);
    }

    /** A checked-in stay (one night from today) for this guest, with these folio lines: kind => amount. @return array<string, mixed> */
    public static function stay(string $id, string $guestId, array $lines = []): array
    {
        DB::table('hotel_reservations')->insert(['reservation_id' => $id, 'res_no' => 'RES-'.$id, 'guest_id' => $guestId, 'type_id' => 'type-1', 'room_id' => 'room-1',
            'arrival' => today()->subDay()->toDateString(), 'departure' => today()->toDateString(), 'rate' => 3000, 'stay_total' => 3000, 'status' => 'Checked in']);
        // The night is already on the folio at 3,000, so check-out posts nothing more.
        $lines = ['Room' => 3000] + $lines;
        foreach ($lines as $kind => $amount) {
            self::folio($id, $kind, $amount, $kind === 'Room' ? 'Room night' : 'manual', $kind === 'Room' ? today()->subDay()->toDateString() : $kind);
        }

        return app(HotelOperations::class)->findReservation($id);
    }

    public static function folio(string $stay, string $kind, float $amount, string $source, string $sourceId): void
    {
        DB::table('hotel_folio_items')->insert(['item_id' => "$stay-$kind-$sourceId", 'reservation_id' => $stay, 'posted_date' => today()->toDateString(), 'kind' => $kind,
            'description' => $kind, 'amount' => $amount, 'source' => $source, 'source_id' => $sourceId]);
    }

    /** A second room of a dearer type, for guests who move. */
    public static function suite(string $status = 'Clean'): void
    {
        DB::table('hotel_room_types')->insert(['type_id' => 'type-2', 'code' => 'STE', 'name' => 'Suite', 'base_rate' => 5000, 'max_guests' => 4, 'sort_order' => 1]);
        DB::table('hotel_rooms')->insert(['room_id' => 'room-9', 'room_no' => '901', 'type_id' => 'type-2', 'housekeeping_status' => $status]);
    }

    /** The posted journal of one source as account => credit minus debit, after checking that every entry balances. @return array<string, float> */
    public static function posted(string $source, ?string $sourceId = null): array
    {
        $lines = DB::table('fin_journal_lines as l')->join('fin_journal as j', 'j.entry_id', '=', 'l.entry_id')->where('j.source', $source)
            ->when($sourceId !== null, fn ($query) => $query->where('j.source_id', $sourceId))->get(['l.entry_id', 'l.account_code', 'l.debit', 'l.credit']);
        foreach ($lines->groupBy('entry_id') as $entry) {
            Assert::assertEqualsWithDelta($entry->sum('debit'), $entry->sum('credit'), 0.001, 'A journal entry does not balance.');
        }

        return $lines->groupBy('account_code')->map(fn ($rows): float => round($rows->sum('credit') - $rows->sum('debit'), 2))->filter(fn (float $amount): bool => abs($amount) >= 0.005)->sortKeys()->all();
    }

    /** An open bill at the restaurant with this much food on it. @return array<string, mixed> */
    public static function bill(string $id, float $food, string $type = 'Take-out'): array
    {
        DB::table('rest_orders')->insert(['order_id' => $id, 'order_no' => 'ORD-'.$id, 'outlet_id' => 'out-1', 'order_type' => $type, 'opened_by' => 'clerk']);
        DB::table('rest_order_lines')->insert(['line_id' => 'line-'.$id, 'order_id' => $id, 'menu_item_id' => 'dish-1', 'name' => 'Kare-kare', 'kind' => 'Food', 'qty' => 1,
            'unit_price' => $food, 'kitchen_status' => 'Served', 'sent_at' => now()->format('Y-m-d H:i:s')]);
        app(SaleCloser::class)->recalculate($id);

        return app(PosService::class)->order($id);
    }
}
