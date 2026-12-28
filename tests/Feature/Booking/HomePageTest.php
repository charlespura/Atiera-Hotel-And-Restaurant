<?php

namespace Tests\Feature\Booking;

use App\Support\Mail\SendGuestEmail;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class HomePageTest extends TestCase
{
    use ReadsGuestPages;

    private string $url = '/booking/index.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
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
        $home = $this->props($this->get('/booking')->assertOk());
        $this->assertSame('home', $home['view']);
        $this->assertSame(['Standard Room', 'Suite'], array_column($home['rooms'], 'name'));
        $this->assertSame(['Hearth Cafe'], array_column($home['outlets'], 'name'));
        $this->assertSame(['Grand Hall'], array_column($home['halls'], 'name'));
        $this->assertStringContainsString('/assets/site/photos/room-standard-1.jpg', $home['rooms'][0]['photos'][0]['url']);
        $this->assertStringContainsString('/assets/site/photos/hero-room.jpg', $home['hero'][0]['url']);
        $arrival = date('Y-m-d', strtotime('+10 days'));
        $departure = date('Y-m-d', strtotime('+12 days'));
        DB::table('hotel_reservations')->insert(['reservation_id' => 'held', 'res_no' => 'RES-X', 'guest_id' => 'g0', 'type_id' => 'std', 'arrival' => $arrival,
            'departure' => $departure, 'status' => 'Confirmed']);
        $rooms = $this->props($this->get($this->url.'?'.http_build_query(['arrival' => $arrival, 'departure' => $departure, 'guests' => 2]))->assertOk())['rooms'];
        $this->assertSame(['Suite', 'Standard Room'], array_column($rooms, 'name')); // open rooms first
        $this->assertSame('₱12,000', $rooms[0]['quote']['total_text']); // 2 nights × 6,000
    }

    public function test_room_request_table_request_and_lookup(): void
    {
        $arrival = date('Y-m-d', strtotime('+10 days'));
        $departure = date('Y-m-d', strtotime('+12 days'));
        $form = ['action' => 'request', 'type_id' => 'ste', 'arrival' => $arrival, 'departure' => $departure, 'guests' => 2,
            'first_name' => 'Lia', 'last_name' => 'Tan', 'email' => 'Lia@Example.test', 'phone' => '0917 123 4567', 'consent' => '1'];
        $this->post($this->url, ['consent' => null] + $form)->assertRedirect($this->url.'?'.http_build_query(['arrival' => $arrival, 'departure' => $departure, 'guests' => 2, 'type' => 'ste']));
        $this->assertSame(['Please agree to how we use your information.'], $this->flashes($this->get($this->url.'?type=ste')));
        $this->post($this->url, ['guests' => 9] + $form)->assertRedirect();
        $this->assertSame(['Suite sleeps up to 4 guests.'], $this->flashes($this->get($this->url)));

        $this->post($this->url, $form)->assertRedirect($this->url.'?done=1');
        $res = (array) DB::table('hotel_reservations')->first();
        $this->assertSame(['Online', 'Request', 'ste', 2], [$res['source'], $res['status'], $res['type_id'], (int) $res['adults']]);
        $this->assertEquals(12000, $res['stay_total']);
        $this->assertSame('lia@example.test', DB::table('hotel_guests')->value('email'));
        $done = $this->props($this->get($this->url.'?done=1'));
        $this->assertSame(['done', $res['res_no'], '₱12,000'], [$done['view'], $done['bookingDone']['no'], $done['bookingDone']['total_text']]);
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());

        $date = date('Y-m-d', strtotime('+5 days'));
        $table = ['action' => 'table', 'outlet_id' => 'o1', 'table_date' => $date, 'table_time' => '19:00', 'party_size' => 4, 'guest_name' => 'Lia Tan',
            'email' => 'lia@example.test', 'phone' => '+639171234567', 'consent' => '1'];
        $this->post($this->url, ['table_time' => '23:30'] + $table)->assertRedirect($this->url.'#dine');
        $page = $this->get($this->url);
        $this->assertSame(['Choose a date and one of the times Hearth Cafe takes bookings.'], $this->flashes($page));
        $this->assertSame('Lia Tan', $this->props($page)['tableForm']['guest_name']);
        $this->post($this->url, $table)->assertRedirect($this->url.'?table_done=1');
        $booking = (array) DB::table('rest_table_bookings')->first();
        $this->assertSame(['Requested', 'Online', 4, $date.' 19:00:00'], [$booking['status'], $booking['source'], (int) $booking['party_size'], $booking['reserved_at']]);
        $done = $this->props($this->get($this->url.'?table_done=1'));
        $this->assertSame(['table_done', $booking['booking_no']], [$done['view'], $done['tableDone']['no']]);

        $this->post($this->url, ['action' => 'lookup', 'res_no' => strtolower($res['res_no']), 'email' => 'LIA@example.test'])->assertRedirect($this->url.'?status=1');
        $found = $this->props($this->get($this->url.'?status=1'))['lookup'];
        $this->assertSame([$res['res_no'], 'Waiting for confirmation'], [$found['ref'], $found['status_text']]);
        $this->post($this->url, ['action' => 'lookup', 'res_no' => $booking['booking_no'], 'email' => 'lia@example.test']);
        $found = $this->props($this->get($this->url.'?status=1'))['lookup'];
        $this->assertSame('Hearth Cafe', $found['name']);
        $this->assertStringContainsString('4 guest(s)', $found['when']);
        $this->post($this->url, ['action' => 'website', 'res_no' => 'x']);
        $this->post($this->url, ['action' => 'request', 'website' => 'bot'] + $form);
        $this->assertSame(['Your request could not be sent.'], $this->flashes($this->get($this->url)));
    }

    public function test_a_room_request_for_a_full_room_type_is_refused_and_saves_nothing(): void
    {
        $arrival = date('Y-m-d', strtotime('+10 days'));
        $departure = date('Y-m-d', strtotime('+12 days'));
        // The only suite is confirmed for those nights.
        DB::table('hotel_reservations')->insert(['reservation_id' => 'held', 'res_no' => 'RES-X', 'guest_id' => 'g0', 'type_id' => 'ste', 'arrival' => $arrival,
            'departure' => $departure, 'status' => 'Confirmed']);
        $form = ['action' => 'request', 'type_id' => 'ste', 'arrival' => $arrival, 'departure' => $departure, 'guests' => 2,
            'first_name' => 'Lia', 'last_name' => 'Tan', 'email' => 'lia@example.test', 'phone' => '09171234567', 'consent' => '1'];

        $this->post($this->url, $form)->assertRedirect($this->url.'?'.http_build_query(['arrival' => $arrival, 'departure' => $departure, 'guests' => 2, 'type' => 'ste']));
        $this->assertSame(['Sorry, Suite was just booked for those dates. Please choose another room.'], $this->flashes($this->get($this->url)));
        $this->assertSame(1, DB::table('hotel_reservations')->count());
        $this->assertSame(0, DB::table('hotel_guests')->count());
    }

    public function test_the_thank_you_emails_wait_for_the_queue_and_say_who_to_tell_when_they_fail(): void
    {
        Queue::fake([SendGuestEmail::class]);
        $guest = ['email' => 'lia@example.test', 'phone' => '09171234567', 'consent' => '1'];
        $this->post($this->url, ['action' => 'request', 'type_id' => 'ste', 'arrival' => date('Y-m-d', strtotime('+10 days')), 'departure' => date('Y-m-d', strtotime('+12 days')),
            'guests' => 2, 'first_name' => 'Lia', 'last_name' => 'Tan'] + $guest)->assertRedirect($this->url.'?done=1');
        $this->post($this->url, ['action' => 'table', 'outlet_id' => 'o1', 'table_date' => date('Y-m-d', strtotime('+5 days')), 'table_time' => '19:00', 'party_size' => 4,
            'guest_name' => 'Lia Tan'] + $guest)->assertRedirect($this->url.'?table_done=1');

        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());
        $res = (array) DB::table('hotel_reservations')->first();
        $booking = (array) DB::table('rest_table_bookings')->first();
        $about = Queue::pushed(SendGuestEmail::class)->map(fn (SendGuestEmail $email): array => [$email->subject, $email->ifNotSent->permission, $email->ifNotSent->sourceId])->all();
        $this->assertSame([
            ['We received your booking request '.$res['res_no'], 'reservation.manage', $res['reservation_id']],
            ['We received your table request '.$booking['booking_no'], 'table.manage', $booking['booking_id']],
        ], $about);
    }
}
