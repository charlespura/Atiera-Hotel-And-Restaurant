<?php

namespace Tests\Feature\Booking;

use App\Core2\Restaurant\QrGuestService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class QrOrderTest extends TestCase
{
    private string $url = '/booking/order.php';

    private string $tableKey;

    private string $roomKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
        BookingSchema::base();
        BookingSchema::qr();
        $this->tableKey = str_repeat('a', 32);
        $this->roomKey = str_repeat('b', 32);
        DB::table('erp_settings')->insert([['setting_key' => 'service_charge_rate', 'value' => '0.10']]);
        DB::table('rest_outlets')->insert([['outlet_id' => 'o1', 'name' => 'Hearth Cafe'], ['outlet_id' => 'o2', 'name' => 'Room service']]);
        DB::table('rest_tables')->insert(['table_id' => 't3', 'outlet_id' => 'o1', 'name' => 'T3', 'qr_key' => $this->tableKey]);
        DB::table('hotel_rooms')->insert(['room_id' => 'rm1', 'room_no' => '205', 'qr_key' => $this->roomKey]);
        DB::table('rest_menu_items')->insert([
            ['menu_item_id' => 'm1', 'name' => 'Adobo', 'category' => 'Mains', 'kind' => 'Food', 'price' => 250, 'is_available' => 1],
            ['menu_item_id' => 'm2', 'name' => 'Iced tea', 'category' => 'Drinks', 'kind' => 'Beverage', 'price' => 80, 'is_available' => 1],
            ['menu_item_id' => 'm3', 'name' => 'Gone', 'category' => 'Mains', 'kind' => 'Food', 'price' => 10, 'is_available' => 0],
        ]);
        DB::table('hotel_guests')->insert(['guest_id' => 'g1', 'first_name' => 'José', 'last_name' => 'De la Cruz']);
        DB::table('hotel_room_types')->insert(['type_id' => 'ty', 'name' => 'Deluxe']);
        DB::table('hotel_reservations')->insert(['reservation_id' => 'r1', 'res_no' => 'RES-1', 'guest_id' => 'g1', 'type_id' => 'ty', 'room_id' => 'rm1',
            'arrival' => '2026-12-10', 'departure' => '2026-12-14', 'status' => 'Checked in']);
    }

    public function test_table_order_status_and_cancel(): void
    {
        $this->get($this->url.'?k=nope')->assertOk()->assertSee('This QR code is not valid');
        $this->get($this->url.'?k='.$this->tableKey)->assertOk()->assertSee('Order from your table · Table T3')->assertSee('Hearth Cafe')
            ->assertSee('Adobo')->assertDontSee('Gone')->assertSee('a 10% service charge for our staff is added');

        $this->post($this->url, ['k' => $this->tableKey, 'action' => 'order', 'qty' => ['m1' => 0]])->assertRedirect($this->url.'?k='.$this->tableKey);
        $this->get($this->url.'?k='.$this->tableKey)->assertSee('Choose at least one dish.');
        $this->post($this->url, ['k' => $this->tableKey, 'action' => 'order', 'qty' => ['m3' => 1]]);
        $this->get($this->url.'?k='.$this->tableKey)->assertSee('A dish you chose is no longer available.');

        $response = $this->post($this->url, ['k' => $this->tableKey, 'action' => 'order', 'qty' => ['m1' => 2, 'm2' => 99], 'notes' => ['m1' => 'Less salt'], 'guest_name' => 'Ana']);
        $order = (array) DB::table('rest_qr_orders')->first();
        $response->assertRedirect($this->url.'?'.http_build_query(['k' => $this->tableKey, 'o' => $order['guest_token']]));
        $this->assertSame(['Dine-in', 't3', 'o1', 'Ana', 'Pending'], [$order['order_type'], $order['table_id'], $order['outlet_id'], $order['guest_name'], $order['status']]);
        $this->assertEquals(2100, $order['subtotal']); // 2 × 250 + 20 × 80 (at most 20 of one dish)
        $this->assertMatchesRegularExpression('/^QRO-\d{4}-0001$/', $order['ref_no']);
        $this->assertDatabaseHas('rest_qr_order_lines', ['qr_order_id' => $order['qr_order_id'], 'menu_item_id' => 'm1', 'qty' => 2, 'notes' => 'Less salt']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'core2.qr_order.place']);

        $status = $this->url.'?k='.$this->tableKey.'&o='.$order['guest_token'];
        $this->get($status)->assertSee('Received · waiting for our staff')->assertSee($order['ref_no'])->assertSee('<meta http-equiv="refresh" content="20">', false)
            ->assertSee('Cancel this order');
        $this->get($this->url.'?k='.$this->tableKey)->assertSee('Your orders:')->assertSee($order['ref_no'].' · Received');
        $this->post($this->url, ['k' => $this->tableKey, 'o' => $order['guest_token'], 'action' => 'cancel'])->assertRedirect($status);
        $this->get($status)->assertSee('Your order was cancelled.')->assertSee('Cancelled')->assertDontSee('Cancel this order');
        $this->post($this->url, ['k' => $this->tableKey, 'o' => $order['guest_token'], 'action' => 'cancel']);
        $this->get($status)->assertSee('The restaurant already took this order.');
    }

    public function test_room_service_asks_for_the_last_name_and_limits_waiting_orders(): void
    {
        $this->get($this->url.'?k='.$this->roomKey)->assertSee('Order to your room')->assertDontSee('Adobo');
        $this->post($this->url, ['k' => $this->roomKey, 'action' => 'order', 'qty' => ['m1' => 1]]);
        $this->get($this->url.'?k='.$this->roomKey)->assertSee('Please confirm your last name first.');
        $this->post($this->url, ['k' => $this->roomKey, 'action' => 'verify', 'last_name' => 'Cruz']);
        $this->get($this->url.'?k='.$this->roomKey)->assertSee('That last name does not match the guest checked in to Room 205.');
        $this->post($this->url, ['k' => $this->roomKey, 'action' => 'verify', 'last_name' => ' de la cruz ']);
        $this->get($this->url.'?k='.$this->roomKey)->assertSee('Welcome, José. What would you like?')->assertSee('In-room dining · Room 205')->assertSee('Adobo');

        foreach (range(1, 3) as $ignored) {
            $this->post($this->url, ['k' => $this->roomKey, 'action' => 'order', 'qty' => ['m2' => 1]]);
        }
        $this->assertSame(3, DB::table('rest_qr_orders')->where('room_id', 'rm1')->where('reservation_id', 'r1')->where('order_type', 'Room service')->count());
        $this->post($this->url, ['k' => $this->roomKey, 'action' => 'order', 'qty' => ['m2' => 1]]);
        $this->get($this->url.'?k='.$this->roomKey)->assertSee('There are already 3 orders waiting here.');

        // Checked out: the verified stay no longer counts.
        DB::table('hotel_reservations')->update(['status' => 'Checked out']);
        $this->get($this->url.'?k='.$this->roomKey)->assertSee('Order to your room');
    }

    public function test_the_rules(): void
    {
        $this->assertTrue(QrGuestService::outletOpen(['opens_at' => '22:00:00', 'closes_at' => '02:00:00'], '01:00:00'));
        $this->assertFalse(QrGuestService::outletOpen(['opens_at' => '22:00:00', 'closes_at' => '02:00:00'], '12:00:00'));
        $this->assertTrue(QrGuestService::outletOpen(['opens_at' => '06:00:00', 'closes_at' => '23:59:00'], '23:59:30'));
        $this->assertTrue(QrGuestService::sameLastName('dela-cruz', 'Dela Cruz'));
        $this->assertFalse(QrGuestService::sameLastName('', ''));
        $this->assertSame('', QrGuestService::cleanKey('../x'));
    }
}
