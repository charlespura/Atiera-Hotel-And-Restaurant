<?php

namespace Tests\Feature\Booking;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class HomePageTest extends TestCase
{
    private string $url = '/booking/index.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
        config(['mail.default' => 'array']);
        BookingSchema::base();
        BookingSchema::qr();
        BookingSchema::accounts();
        BookingSchema::home();
        DB::table('erp_settings')->insert([['setting_key' => 'site_tagline', 'value' => 'Warm stays, honest food.'], ['setting_key' => 'site_phone', 'value' => '+63 2 1234']]);
        DB::table('hotel_room_types')->insert([
            ['type_id' => 'std', 'name' => 'Standard Room', 'max_guests' => 2, 'base_rate' => 2500, 'sort_order' => 1],
            ['type_id' => 'ste', 'name' => 'Suite', 'max_guests' => 4, 'base_rate' => 6000, 'sort_order' => 2],
        ]);
        DB::table('hotel_rooms')->insert([['room_id' => 'r101', 'room_no' => '101', 'type_id' => 'std'], ['room_id' => 'r201', 'room_no' => '201', 'type_id' => 'ste']]);
        DB::table('rest_outlets')->insert(['outlet_id' => 'o1', 'name' => 'Hearth Cafe', 'opens_at' => '07:00:00', 'closes_at' => '22:00:00']);
        DB::table('facilities')->insert(['facility_id' => 'f1', 'name' => 'Grand Hall', 'type' => 'Hall', 'capacity' => 200]);
    }

    public function test_the_landing_page_and_the_stay_planner(): void
    {
        $this->get('/booking')->assertOk()->assertSee('Standard Room')->assertSee('Suite')->assertSee('Hearth Cafe')->assertSee('Grand Hall')
            ->assertSee('/assets/site/photos/room-standard-1.jpg', false)->assertSee('/assets/site/photos/hero-room.jpg', false);
        $arrival = date('Y-m-d', strtotime('+10 days'));
        $departure = date('Y-m-d', strtotime('+12 days'));
        DB::table('hotel_reservations')->insert(['reservation_id' => 'held', 'res_no' => 'RES-X', 'guest_id' => 'g0', 'type_id' => 'std', 'arrival' => $arrival,
            'departure' => $departure, 'status' => 'Confirmed']);
        $this->get($this->url.'?'.http_build_query(['arrival' => $arrival, 'departure' => $departure, 'guests' => 2]))->assertOk()
            ->assertSeeInOrder(['Suite', 'Standard Room'])->assertSee('₱12,000'); // 2 nights × 6,000, open rooms first
    }

    public function test_room_request_table_request_and_lookup(): void
    {
        $arrival = date('Y-m-d', strtotime('+10 days'));
        $departure = date('Y-m-d', strtotime('+12 days'));
        $form = ['action' => 'request', 'type_id' => 'ste', 'arrival' => $arrival, 'departure' => $departure, 'guests' => 2,
            'first_name' => 'Lia', 'last_name' => 'Tan', 'email' => 'Lia@Example.test', 'phone' => '0917 123 4567', 'consent' => '1'];
        $this->post($this->url, ['consent' => null] + $form)->assertRedirect($this->url.'?'.http_build_query(['arrival' => $arrival, 'departure' => $departure, 'guests' => 2, 'type' => 'ste']));
        $this->get($this->url.'?type=ste')->assertSee('Please agree to how we use your information.');
        $this->post($this->url, ['guests' => 9] + $form)->assertRedirect();
        $this->get($this->url)->assertSee('Suite sleeps up to 4 guests.');

        $this->post($this->url, $form)->assertRedirect($this->url.'?done=1');
        $res = (array) DB::table('hotel_reservations')->first();
        $this->assertSame(['Online', 'Request', 'ste', 2], [$res['source'], $res['status'], $res['type_id'], (int) $res['adults']]);
        $this->assertEquals(12000, $res['stay_total']);
        $this->assertSame('lia@example.test', DB::table('hotel_guests')->value('email'));
        $this->get($this->url.'?done=1')->assertSee('Thank you. Your room is on hold for review.')->assertSee($res['res_no'])->assertSee('₱12,000');
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());

        $date = date('Y-m-d', strtotime('+5 days'));
        $table = ['action' => 'table', 'outlet_id' => 'o1', 'table_date' => $date, 'table_time' => '19:00', 'party_size' => 4, 'guest_name' => 'Lia Tan',
            'email' => 'lia@example.test', 'phone' => '+639171234567', 'consent' => '1'];
        $this->post($this->url, ['table_time' => '23:30'] + $table)->assertRedirect($this->url.'#dine');
        $this->get($this->url)->assertSee('Choose a date and one of the times Hearth Cafe takes bookings.')->assertSee('value="Lia Tan"', false);
        $this->post($this->url, $table)->assertRedirect($this->url.'?table_done=1');
        $booking = (array) DB::table('rest_table_bookings')->first();
        $this->assertSame(['Requested', 'Online', 4, $date.' 19:00:00'], [$booking['status'], $booking['source'], (int) $booking['party_size'], $booking['reserved_at']]);
        $this->get($this->url.'?table_done=1')->assertSee("We'll save you a seat.", false)->assertSee($booking['booking_no']);

        $this->post($this->url, ['action' => 'lookup', 'res_no' => strtolower($res['res_no']), 'email' => 'LIA@example.test'])->assertRedirect($this->url.'?status=1');
        $this->get($this->url.'?status=1')->assertSee($res['res_no'])->assertSee('Waiting for confirmation');
        $this->post($this->url, ['action' => 'lookup', 'res_no' => $booking['booking_no'], 'email' => 'lia@example.test']);
        $this->get($this->url.'?status=1')->assertSee('Hearth Cafe')->assertSee('4 guest(s)');
        $this->post($this->url, ['action' => 'website', 'res_no' => 'x']);
        $this->post($this->url, ['action' => 'request', 'website' => 'bot'] + $form);
        $this->get($this->url)->assertSee('Your request could not be sent.');
    }
}
