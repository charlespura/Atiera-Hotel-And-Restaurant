<?php

namespace Tests\Feature\Shared\Executive;

use App\Shared\Executive\FloorBoard;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class FloorBoardTest extends TestCase
{
    public function test_rooms_tables_vehicles_and_stock_as_states(): void
    {
        $this->hotel();
        $this->restaurant();
        $this->fleetAndStock();

        $board = app(FloorBoard::class)->now();

        $this->assertSame([
            ['no' => '101', 'floor' => 1, 'type' => 'Deluxe', 'state' => 'stay'],
            ['no' => '102', 'floor' => 1, 'type' => 'Deluxe', 'state' => 'dirty'],
            ['no' => '201', 'floor' => 2, 'type' => 'Deluxe', 'state' => 'closed'],
            ['no' => '202', 'floor' => 2, 'type' => 'Deluxe', 'state' => 'empty'],
        ], $board['rooms']);
        $this->assertSame([
            ['name' => 'T2', 'seats' => 4, 'state' => 'busy'],
            ['name' => 'T10', 'seats' => 2, 'state' => 'free'],
            ['name' => 'B1', 'seats' => 2, 'state' => 'free'],
        ], $board['tables']);
        $this->assertSame([
            ['name' => 'Guest van', 'type' => 'Van', 'state' => 'trip'],
            ['name' => 'Service car', 'type' => 'Car', 'state' => 'repair'],
        ], $board['vehicles']);
        $this->assertSame(['items' => 2, 'low' => 1], $board['stock']);
        // States only: nothing that says who the guest is or what they pay
        $this->assertStringNotContainsString('Santos', (string) json_encode($board));
    }

    public function test_a_part_that_cannot_be_read_stays_empty(): void
    {
        $this->restaurant();

        $board = app(FloorBoard::class)->now();

        $this->assertSame([], $board['rooms']);
        $this->assertCount(3, $board['tables']);
        $this->assertSame([], $board['vehicles']);
        $this->assertNull($board['stock']);
    }

    private function hotel(): void
    {
        Schema::create('hotel_room_types', function (Blueprint $t) {
            $t->string('type_id')->primary();
            $t->string('name');
        });
        Schema::create('hotel_rooms', function (Blueprint $t) {
            $t->string('room_id')->primary();
            $t->string('room_no');
            $t->string('type_id');
            $t->integer('floor');
            $t->string('housekeeping_status');
            $t->boolean('is_active')->default(true);
        });
        Schema::create('hotel_reservations', function (Blueprint $t) {
            $t->string('reservation_id')->primary();
            $t->string('room_id')->nullable();
            $t->string('guest_name');
            $t->string('status');
        });
        DB::table('hotel_room_types')->insert(['type_id' => 'dlx', 'name' => 'Deluxe']);
        DB::table('hotel_rooms')->insert([
            ['room_id' => 'r202', 'room_no' => '202', 'type_id' => 'dlx', 'floor' => 2, 'housekeeping_status' => 'Clean', 'is_active' => 1],
            ['room_id' => 'r201', 'room_no' => '201', 'type_id' => 'dlx', 'floor' => 2, 'housekeeping_status' => 'Out of order', 'is_active' => 1],
            ['room_id' => 'r101', 'room_no' => '101', 'type_id' => 'dlx', 'floor' => 1, 'housekeeping_status' => 'Dirty', 'is_active' => 1],
            ['room_id' => 'r102', 'room_no' => '102', 'type_id' => 'dlx', 'floor' => 1, 'housekeeping_status' => 'Dirty', 'is_active' => 1],
            ['room_id' => 'r999', 'room_no' => '999', 'type_id' => 'dlx', 'floor' => 9, 'housekeeping_status' => 'Clean', 'is_active' => 0],
        ]);
        DB::table('hotel_reservations')->insert([
            ['reservation_id' => 's1', 'room_id' => 'r101', 'guest_name' => 'Maria Santos', 'status' => 'Checked in'],
            ['reservation_id' => 's2', 'room_id' => 'r202', 'guest_name' => 'Maria Santos', 'status' => 'Checked out'],
        ]);
    }

    private function restaurant(): void
    {
        Schema::create('rest_outlets', function (Blueprint $t) {
            $t->string('outlet_id')->primary();
            $t->string('name');
            $t->boolean('is_active')->default(true);
        });
        Schema::create('rest_tables', function (Blueprint $t) {
            $t->string('table_id')->primary();
            $t->string('outlet_id');
            $t->string('name');
            $t->integer('seats');
            $t->boolean('is_active')->default(true);
        });
        Schema::create('rest_orders', function (Blueprint $t) {
            $t->string('order_id')->primary();
            $t->string('table_id')->nullable();
            $t->string('status');
        });
        DB::table('rest_outlets')->insert([['outlet_id' => 'bar', 'name' => 'Lobby bar'], ['outlet_id' => 'main', 'name' => 'Main restaurant']]);
        DB::table('rest_tables')->insert([
            ['table_id' => 'b1', 'outlet_id' => 'bar', 'name' => 'B1', 'seats' => 2, 'is_active' => 1],
            ['table_id' => 't10', 'outlet_id' => 'main', 'name' => 'T10', 'seats' => 2, 'is_active' => 1],
            ['table_id' => 't2', 'outlet_id' => 'main', 'name' => 'T2', 'seats' => 4, 'is_active' => 1],
            ['table_id' => 't3', 'outlet_id' => 'main', 'name' => 'T3', 'seats' => 4, 'is_active' => 0],
        ]);
        DB::table('rest_orders')->insert([
            ['order_id' => 'o1', 'table_id' => 't2', 'status' => 'Open'],
            ['order_id' => 'o2', 'table_id' => 't10', 'status' => 'Paid'],
        ]);
    }

    private function fleetAndStock(): void
    {
        Schema::create('fleet_vehicles', function (Blueprint $t) {
            $t->string('vehicle_id')->primary();
            $t->string('name');
            $t->string('type');
            $t->string('status');
        });
        Schema::create('inventory_items', function (Blueprint $t) {
            $t->string('item_id')->primary();
            $t->decimal('reorder_level', 12, 3);
            $t->boolean('is_active')->default(true);
        });
        Schema::create('inventory_stock', function (Blueprint $t) {
            $t->string('item_id');
            $t->string('storeroom_id');
            $t->decimal('qty', 12, 3);
        });
        DB::table('fleet_vehicles')->insert([
            ['vehicle_id' => 'v2', 'name' => 'Service car', 'type' => 'Car', 'status' => 'Under maintenance'],
            ['vehicle_id' => 'v1', 'name' => 'Guest van', 'type' => 'Van', 'status' => 'On trip'],
            ['vehicle_id' => 'v3', 'name' => 'Truck', 'type' => 'Truck', 'status' => 'Available'],
        ]);
        DB::table('inventory_items')->insert([
            ['item_id' => 'rice', 'reorder_level' => 10, 'is_active' => 1],
            ['item_id' => 'soap', 'reorder_level' => 5, 'is_active' => 1],
            ['item_id' => 'pens', 'reorder_level' => 0, 'is_active' => 1],
        ]);
        DB::table('inventory_stock')->insert([
            ['item_id' => 'rice', 'storeroom_id' => 'a', 'qty' => 4],
            ['item_id' => 'rice', 'storeroom_id' => 'b', 'qty' => 6],
            ['item_id' => 'soap', 'storeroom_id' => 'a', 'qty' => 40],
        ]);
    }
}
