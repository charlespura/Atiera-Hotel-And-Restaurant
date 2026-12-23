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
 * SQLite tables for the loyalty tests. The columns have no types on purpose: only the names, keys and defaults of the
 * real tables matter here (database/migrations/20270112_guest_loyalty.sql).
 */
final class LoyaltySchema
{
    /** The loyalty and senior/PWD tables, and their columns on the bills and stays a test has. */
    public static function tables(): void
    {
        DB::unprepared("
            CREATE TABLE loyalty_members (member_id PRIMARY KEY, member_no UNIQUE, guest_id UNIQUE, email UNIQUE, status DEFAULT 'Active', status_note,
                birth_month, birth_day, join_source DEFAULT 'Front desk', joined_at, last_activity_at, expiry_warned_at, created_by);
            CREATE TABLE loyalty_points (entry_id INTEGER PRIMARY KEY AUTOINCREMENT, member_id, kind, points, amount DEFAULT 0, source, source_id,
                description, requested_by, approved_by, created_at, UNIQUE (kind, source, source_id), CHECK (points <> 0));
            CREATE TABLE loyalty_codes (code_id PRIMARY KEY, member_id, source, source_id, points, code_hash, attempts DEFAULT 0, expires_at, used_at, created_by, created_at);
        ");
        if (Schema::hasTable('rest_orders')) {
            foreach (['member_id', 'member_added_by', 'points_used DEFAULT 0', 'points_discount DEFAULT 0'] as $column) {
                DB::unprepared("ALTER TABLE rest_orders ADD COLUMN $column");
            }
        }
        self::seniorPwd();
    }

    /** database/migrations/20270113_senior_pwd_discount.sql, for the tables a test has. */
    public static function seniorPwd(): void
    {
        DB::unprepared('CREATE TABLE IF NOT EXISTS senior_pwd_guests (person_id PRIMARY KEY, bill_type, bill_id, kind, full_name, id_no, created_by, created_at)');
        $columns = [
            'rest_orders' => ['benefit_count DEFAULT 0', 'benefit_net DEFAULT 0', 'benefit_vat DEFAULT 0', 'benefit_discount DEFAULT 0'],
            'hotel_reservations' => ['benefit_count DEFAULT 0', 'benefit_sharing DEFAULT 0'],
            'hotel_folio_items' => ['own_use DEFAULT 0', 'benefit_of', 'benefit_net DEFAULT 0', 'benefit_vat DEFAULT 0', 'benefit_discount DEFAULT 0'],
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
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', static fn (...$parts): string => implode('', $parts));
        DB::unprepared("
            ALTER TABLE users ADD COLUMN email;
            ALTER TABLE users ADD COLUMN manager_pin_hash;
            ALTER TABLE users ADD COLUMN manager_pin_locked_until;
            ALTER TABLE employees ADD COLUMN personal_email;
            CREATE TABLE departments (department_id PRIMARY KEY, name);
            CREATE TABLE notifications (id INTEGER PRIMARY KEY, recipient_role, recipient_id, department_id, source_table, source_id, title, message, is_enabled DEFAULT 1, needs_action DEFAULT 0);
            CREATE TABLE manager_pin_attempts (id INTEGER PRIMARY KEY, manager_user_id, attempted_at DEFAULT CURRENT_TIMESTAMP);
            CREATE TABLE erp_settings (setting_key PRIMARY KEY, value, description);
            CREATE TABLE system_settings (setting_key PRIMARY KEY, setting_value);
            CREATE TABLE erp_sequences (prefix, year, last_no DEFAULT 0, PRIMARY KEY (prefix, year));
            CREATE TABLE hr_configurable_types (type_id PRIMARY KEY, group_key, name, system_key, behavior_key, sort_order DEFAULT 0, is_active DEFAULT 1);
            CREATE TABLE fin_accounts (account_code PRIMARY KEY, name, is_active DEFAULT 1, is_cash DEFAULT 0);
            CREATE TABLE fin_customers (customer_id PRIMARY KEY, name, terms_days DEFAULT 30, is_active DEFAULT 1);
            CREATE TABLE fin_invoices (invoice_id PRIMARY KEY, invoice_no, customer_id, invoice_date, due_date, description, source, source_id, net_amount, vat_amount, total, created_by);
            CREATE TABLE fin_invoice_lines (line_id PRIMARY KEY, invoice_id, description, account_code, department_id, amount);
            CREATE TABLE fin_journal (entry_id PRIMARY KEY, entry_no UNIQUE, entry_date, description, source, source_id, status, created_by, approved_by, posted_at, UNIQUE (source, source_id));
            CREATE TABLE fin_journal_lines (line_id PRIMARY KEY, entry_id, account_code, department_id, debit DEFAULT 0, credit DEFAULT 0, memo);
            CREATE TABLE hotel_guests (guest_id PRIMARY KEY, first_name, last_name, email, phone, id_type, id_number, nationality, address, notes, vip DEFAULT 0, blacklisted DEFAULT 0, created_at DEFAULT CURRENT_TIMESTAMP);
            CREATE TABLE hotel_room_types (type_id PRIMARY KEY, code, name, base_rate, max_guests DEFAULT 2, extra_person_rate DEFAULT 0, sort_order DEFAULT 0, is_active DEFAULT 1);
            CREATE TABLE hotel_rates (rate_id PRIMARY KEY, type_id, start_date, end_date, rate);
            CREATE TABLE hotel_rooms (room_id PRIMARY KEY, room_no, type_id, housekeeping_status DEFAULT 'Clean', status_note, floor, is_active DEFAULT 1);
            CREATE TABLE hotel_reservations (reservation_id PRIMARY KEY, res_no, guest_id, type_id, room_id, arrival, departure, adults DEFAULT 2, children DEFAULT 0, rate, stay_total, source, special_requests,
                deposit_required DEFAULT 0, created_by, confirmed_by, cancel_reason, customer_id, status,
                deposit_applied DEFAULT 1, checked_in_at, checked_out_at, feedback_token, created_at DEFAULT CURRENT_TIMESTAMP);
            CREATE TABLE hotel_folio_items (item_id PRIMARY KEY, reservation_id, posted_date, kind, description, amount, method, reference_no, source, source_id, entry_id,
                created_by, requested_by, approved_by, created_at DEFAULT CURRENT_TIMESTAMP, UNIQUE (reservation_id, source, source_id));
            CREATE TABLE hotel_room_moves (move_id PRIMARY KEY, reservation_id, from_room_id, to_room_id, old_rate, new_rate, reason, needs_repair DEFAULT 0, moved_by,
                moved_at DEFAULT CURRENT_TIMESTAMP);
            CREATE TABLE hotel_hk_tasks (task_id PRIMARY KEY, room_id, task_date, kind, notes, UNIQUE (room_id, task_date, kind));
            CREATE TABLE fleet_trips (trip_id PRIMARY KEY, trip_no, reservation_id, depart_at, status);
            CREATE TABLE rest_outlets (outlet_id PRIMARY KEY, name, storeroom_id, department_id, is_active DEFAULT 1);
            CREATE TABLE rest_tables (table_id PRIMARY KEY, outlet_id, name, seats DEFAULT 4, is_active DEFAULT 1);
            CREATE TABLE rest_menu_items (menu_item_id PRIMARY KEY, name, category, kind, price, is_available DEFAULT 1);
            CREATE TABLE rest_orders (order_id PRIMARY KEY, order_no UNIQUE, outlet_id, order_type, table_id, reservation_id, guest_name, covers DEFAULT 1, server_id, opened_by,
                subtotal DEFAULT 0, discount DEFAULT 0, discount_reason, discount_requested_by, discount_approved_by, discount_requested_at, service_charge DEFAULT 0,
                service_charge_net DEFAULT 0, total DEFAULT 0, status DEFAULT 'Open', void_reason, void_requested_by, void_approved_by, void_requested_at, payment_method,
                amount_tendered, reference_no, stock_note, closed_by, closed_at, opened_at DEFAULT CURRENT_TIMESTAMP);
            CREATE TABLE rest_order_lines (line_id PRIMARY KEY, order_id, menu_item_id, name, kind, qty, unit_price, notes, sent_at, kitchen_status DEFAULT 'New', ready_at,
                void_reason, void_requested_by, void_approved_by, void_requested_at, created_at DEFAULT CURRENT_TIMESTAMP);
            CREATE TABLE site_photos (photo_id PRIMARY KEY, owner_type, owner_id, file, caption, sort_order DEFAULT 0, created_at);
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
