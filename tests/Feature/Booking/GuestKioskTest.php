<?php

namespace Tests\Feature\Booking;

use App\Support\Mail\SendGuestEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class GuestKioskTest extends TestCase
{
    use ReadsGuestPages;

    private string $api = '/kiosk/api.php';

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        BookingSchema::base();
        BookingSchema::qr();
        BookingSchema::accounts();
        BookingSchema::home();
        BookingSchema::kiosk();
        $this->key = str_repeat('c', 32);
        DB::table('rest_outlets')->insert(['outlet_id' => 'o1', 'name' => 'Hearth Cafe']);
        DB::table('guest_kiosks')->insert(['kiosk_id' => 'k1', 'name' => 'Lobby kiosk', 'device_key' => $this->key, 'outlet_id' => 'o1', 'takes_rooms' => 1]);
        DB::table('rest_menu_items')->insert([
            ['menu_item_id' => 'm1', 'name' => 'Adobo', 'category' => 'Mains', 'kind' => 'Food', 'price' => 250, 'is_available' => 1],
            ['menu_item_id' => 'm2', 'name' => 'Iced tea', 'category' => 'Drinks', 'kind' => 'Beverage', 'price' => 80, 'is_available' => 1],
        ]);
        DB::table('hotel_room_types')->insert(['type_id' => 'ste', 'name' => 'Suite', 'max_guests' => 4, 'base_rate' => 6000]);
        DB::table('hotel_rooms')->insert(['room_id' => 'r201', 'room_no' => '201', 'type_id' => 'ste']);
    }

    /** @return array{0: string, 1: array<string, mixed>} the token and the state */
    private function state(): array
    {
        $state = $this->withHeaders(['X-Kiosk-Key' => $this->key])->getJson($this->api.'?action=state')->assertOk()->json();

        return [$state['token'], $state];
    }

    private function send(string $token, array $data): TestResponse
    {
        return $this->withHeaders(['X-Kiosk-Key' => $this->key, 'X-CSRF-Token' => $token])->post($this->api, $data);
    }

    public function test_the_page_keeps_its_address_and_a_bad_key_is_refused(): void
    {
        $page = $this->get('/kiosk/')->assertOk()->assertHeader('X-Frame-Options', 'DENY')->viewData('page');
        $this->assertSame('kiosk/guest', $page['component']);
        $this->assertSame(url('/kiosk/api.php'), $page['props']['api']);
        $this->withHeaders(['X-Kiosk-Key' => str_repeat('d', 32)])->getJson($this->api.'?action=state')->assertForbidden()->assertJsonPath('code', 'kiosk');
        [, $state] = $this->state();
        $this->assertSame(['Lobby kiosk', true, true], [$state['kiosk']['name'], $state['kiosk']['takes_food'], $state['kiosk']['takes_rooms']]);
        $this->assertSame(['Iced tea', 'Adobo'], array_column($state['menu'], 'name')); // by category: Drinks, Mains
        $this->assertArrayNotHasKey('code', $state['menu'][0]); // the AI codes stay on the server
        $this->assertNotNull(DB::table('guest_kiosks')->value('last_seen_at'));
        $this->send('wrong', ['action' => 'reset'])->assertStatus(419)->assertJsonPath('code', 'token')->assertJsonPath('token', $state['token']);
    }

    public function test_cart_order_and_status_page(): void
    {
        [$token] = $this->state();
        $this->send($token, ['action' => 'cart', 'id' => 'm1', 'qty' => 2, 'note' => 'Less salt'])->assertOk()->assertJsonPath('cart.count', 2);
        $this->send($token, ['action' => 'cart', 'id' => 'gone', 'qty' => 1])->assertStatus(422)->assertJsonPath('error', 'That dish is not available right now.');
        $this->send($token, ['action' => 'type', 'type' => 'Dine-in'])->assertJsonPath('order_type', 'Dine-in');
        $this->send($token, ['action' => 'order', 'name' => ''])->assertStatus(422)->assertJsonPath('error', 'Please type a name so we can call you when your order is ready.');
        $order = $this->send($token, ['action' => 'order', 'name' => 'Ana'])->assertOk()->json('order');
        $this->assertMatchesRegularExpression('/^KIO-\d{4}-0001$/', $order['ref_no']);
        $this->assertSame(['Dine-in', 'Ana', 550], [$order['type'], $order['name'], (int) $order['total']]); // 2 × 250 + 10% service charge on dine-in
        $row = (array) DB::table('rest_qr_orders')->first();
        $this->assertSame(['k1', null, null, 'Pending'], [$row['kiosk_id'], $row['table_id'], $row['room_id'], $row['status']]);
        $this->assertDatabaseHas('rest_qr_order_lines', ['qr_order_id' => $row['qr_order_id'], 'menu_item_id' => 'm1', 'qty' => 2, 'notes' => 'Less salt']);
        $this->assertStringEndsWith('/kiosk/status.php?o='.$row['guest_token'], $order['status_url']);

        $page = $this->props($this->get('/kiosk/status.php?o='.$row['guest_token'])->assertOk());
        $this->assertSame('Received · please pay at the counter', $page['status']['label']);
        $this->assertSame($row['ref_no'], $page['order']['ref_no']);
        $this->assertNull($this->props($this->get('/kiosk/status.php?o='.str_repeat('e', 32)))['order']);
        $this->send($token, ['action' => 'order', 'name' => 'Ana'])->assertStatus(422)->assertJsonPath('error', 'Choose at least one dish.');
    }

    public function test_rooms_and_room_request(): void
    {
        Queue::fake([SendGuestEmail::class]);
        [$token] = $this->state();
        $arrival = date('Y-m-d', strtotime('+3 days'));
        $departure = date('Y-m-d', strtotime('+5 days'));
        $this->send($token, ['action' => 'rooms', 'arrival' => $departure, 'departure' => $arrival, 'guests' => 2])->assertStatus(422)
            ->assertJsonPath('error', 'The departure date must be after the arrival date.');
        $this->send($token, ['action' => 'rooms', 'arrival' => $arrival, 'departure' => $departure, 'guests' => 2])->assertOk()
            ->assertJsonPath('rooms.rooms.0.name', 'Suite')->assertJsonPath('rooms.rooms.0.state', 'open')->assertJsonPath('rooms.rooms.0.total', 12000);
        $form = ['action' => 'room', 'type_id' => 'ste', 'arrival' => $arrival, 'departure' => $departure, 'guests' => 2, 'first_name' => 'Lia', 'last_name' => 'Tan',
            'email' => 'lia@example.test', 'phone' => '09171234567', 'consent' => '1', 'requests' => 'High floor'];
        $this->send($token, ['phone' => 'x'] + $form)->assertStatus(422)->assertJsonPath('error', 'Type a mobile number such as 09171234567, or + and the country code for a number abroad.');
        $done = $this->send($token, $form)->assertOk()->json('request');
        $this->assertSame(['Suite', 2, 12000], [$done['room'], (int) $done['nights'], (int) $done['total']]);
        $this->assertDatabaseHas('hotel_reservations', ['res_no' => $done['res_no'], 'source' => 'Kiosk', 'status' => 'Request', 'special_requests' => 'Sent from Lobby kiosk: High floor']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'core1.kiosk_room.request']);
        Queue::assertPushed(SendGuestEmail::class, fn (SendGuestEmail $email): bool => $email->to === 'lia@example.test' && $email->subject === 'We received your room request '.$done['res_no']
            && $email->ifNotSent->sourceId === DB::table('hotel_reservations')->value('reservation_id'));
    }

    public function test_the_ai_helper_needs_its_key(): void
    {
        [$token] = $this->state();
        config(['services.groq.key' => '']);
        $this->send($token, ['action' => 'ai', 'message' => 'Two adobo please'])->assertStatus(503)
            ->assertJsonPath('error', 'The AI helper is not set up yet. You can still order with the buttons.');
        DB::table('erp_settings')->insert(['setting_key' => 'kiosk_ai_enabled', 'value' => '0']);
        $this->send($token, ['action' => 'ai', 'message' => 'x'])->assertStatus(503)->assertJsonPath('error', 'The AI helper is off. You can still order with the buttons.');
    }
}
