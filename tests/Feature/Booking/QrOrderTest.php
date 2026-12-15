<?php

namespace Tests\Feature\Booking;

use App\Core2\Restaurant\QrGuestService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class QrOrderTest extends TestCase
{
    use ReadsGuestPages;

    private string $url = '/booking/order.php';

    private string $tableKey;

    private string $roomKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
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
        $page = $this->props($this->get($this->url.'?k=nope')->assertOk());
        $this->assertSame(['unavailable', false], [$page['state'], $page['paused']]);
        $page = $this->props($this->get($this->url.'?k='.$this->tableKey)->assertOk());
        $this->assertSame(['menu', 'Table T3', 'Hearth Cafe', '10'], [$page['state'], $page['target']['label'], $page['target']['outlet_name'], $page['scPercent']]);
        $dishes = array_column(array_merge(...array_column($page['menu'], 'items')), 'name');
        $this->assertContains('Adobo', $dishes);
        $this->assertNotContains('Gone', $dishes);

        $this->post($this->url, ['k' => $this->tableKey, 'action' => 'order', 'qty' => ['m1' => 0]])->assertRedirect($this->url.'?k='.$this->tableKey);
        $this->assertContains('Choose at least one dish.', $this->flashes($this->get($this->url.'?k='.$this->tableKey)));
        $this->post($this->url, ['k' => $this->tableKey, 'action' => 'order', 'qty' => ['m3' => 1]]);
        $this->assertStringContainsString('A dish you chose is no longer available.', implode(' ', $this->flashes($this->get($this->url.'?k='.$this->tableKey))));

        $response = $this->post($this->url, ['k' => $this->tableKey, 'action' => 'order', 'qty' => ['m1' => 2, 'm2' => 99], 'notes' => ['m1' => 'Less salt'], 'guest_name' => 'Ana']);
        $order = (array) DB::table('rest_qr_orders')->first();
        $response->assertRedirect($this->url.'?'.http_build_query(['k' => $this->tableKey, 'o' => $order['guest_token']]));
        $this->assertSame(['Dine-in', 't3', 'o1', 'Ana', 'Pending'], [$order['order_type'], $order['table_id'], $order['outlet_id'], $order['guest_name'], $order['status']]);
        $this->assertEquals(2100, $order['subtotal']); // 2 × 250 + 20 × 80 (at most 20 of one dish)
        $this->assertMatchesRegularExpression('/^QRO-\d{4}-0001$/', $order['ref_no']);
        $this->assertDatabaseHas('rest_qr_order_lines', ['qr_order_id' => $order['qr_order_id'], 'menu_item_id' => 'm1', 'qty' => 2, 'notes' => 'Less salt']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'core2.qr_order.place']);

        $status = $this->url.'?k='.$this->tableKey.'&o='.$order['guest_token'];
        $page = $this->props($this->get($status));
        $this->assertSame(['status', 'Received · waiting for our staff', $order['ref_no'], 'Pending'], [$page['state'], $page['status']['label'], $page['mine']['ref_no'], $page['mine']['status']]);
        $recent = $this->props($this->get($this->url.'?k='.$this->tableKey))['recent'];
        $this->assertSame([$order['ref_no'], 'Received '], [$recent[0]['ref_no'], $recent[0]['label']]);
        $this->post($this->url, ['k' => $this->tableKey, 'o' => $order['guest_token'], 'action' => 'cancel'])->assertRedirect($status);
        $page = $this->get($status);
        $this->assertContains('Your order was cancelled.', $this->flashes($page));
        $this->assertSame('Cancelled', $this->props($page)['mine']['status']);
        $this->post($this->url, ['k' => $this->tableKey, 'o' => $order['guest_token'], 'action' => 'cancel']);
        $this->assertStringContainsString('The restaurant already took this order.', implode(' ', $this->flashes($this->get($status))));
    }

    public function test_room_service_asks_for_the_last_name_and_limits_waiting_orders(): void
    {
        $page = $this->props($this->get($this->url.'?k='.$this->roomKey));
        $this->assertSame(['verify', []], [$page['state'], $page['menu']]);
        $this->post($this->url, ['k' => $this->roomKey, 'action' => 'order', 'qty' => ['m1' => 1]]);
        $this->assertContains('Please confirm your last name first.', $this->flashes($this->get($this->url.'?k='.$this->roomKey)));
        $this->post($this->url, ['k' => $this->roomKey, 'action' => 'verify', 'last_name' => 'Cruz']);
        $this->assertContains('That last name does not match the guest checked in to Room 205.', $this->flashes($this->get($this->url.'?k='.$this->roomKey)));
        $this->post($this->url, ['k' => $this->roomKey, 'action' => 'verify', 'last_name' => ' de la cruz ']);
        $page = $this->get($this->url.'?k='.$this->roomKey);
        $this->assertContains('Welcome, José. What would you like?', $this->flashes($page));
        $props = $this->props($page);
        $this->assertSame(['menu', 'Room service', 'Room 205'], [$props['state'], $props['type'], $props['target']['label']]);
        $this->assertContains('Adobo', array_column(array_merge(...array_column($props['menu'], 'items')), 'name'));

        foreach (range(1, 3) as $ignored) {
            $this->post($this->url, ['k' => $this->roomKey, 'action' => 'order', 'qty' => ['m2' => 1]]);
        }
        $this->assertSame(3, DB::table('rest_qr_orders')->where('room_id', 'rm1')->where('reservation_id', 'r1')->where('order_type', 'Room service')->count());
        $this->post($this->url, ['k' => $this->roomKey, 'action' => 'order', 'qty' => ['m2' => 1]]);
        $this->assertStringContainsString('There are already 3 orders waiting here.', implode(' ', $this->flashes($this->get($this->url.'?k='.$this->roomKey))));

        // Checked out: the verified stay no longer counts.
        DB::table('hotel_reservations')->update(['status' => 'Checked out']);
        $this->assertSame('verify', $this->props($this->get($this->url.'?k='.$this->roomKey))['state']);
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
