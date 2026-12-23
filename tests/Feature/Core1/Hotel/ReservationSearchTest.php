<?php

use App\Core1\Hotel\ReservationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core1\Hotel\LoyaltySchema;
use Tests\Feature\Hr4\Hr4Schema;

/** The reservations page: finding a booking, prices and free rooms for a new one, and what an in-house stay cannot do here. */
beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    LoyaltySchema::hotelAndRestaurant();
    LoyaltySchema::suite();
    $this->actingAs(Hr4Schema::user('clerk', ['reservation.manage' => 'all']));
    DB::table('hotel_guests')->insert([['guest_id' => 'g1', 'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'ana@example.com', 'phone' => '0917 123 4567'],
        ['guest_id' => 'g2', 'first_name' => 'Ben', 'last_name' => 'Cruz', 'email' => 'ben@example.com', 'phone' => '0918 765 4321']]);
});

function booking(int $n, string $guest = 'g1', array $more = []): void
{
    DB::table('hotel_reservations')->insert($more + ['reservation_id' => "r$n", 'res_no' => sprintf('RES-2026-%04d', $n), 'guest_id' => $guest, 'type_id' => 'type-1', 'status' => 'Confirmed',
        'arrival' => date('Y-m-d', strtotime('+3 days')), 'departure' => date('Y-m-d', strtotime('+5 days')), 'rate' => 3000, 'stay_total' => 6000, 'created_at' => sprintf('2026-01-01 00:%02d:00', $n)]);
}

it('finds a booking by its number, guest, email, phone or room', function (): void {
    booking(1);
    booking(2, 'g2', ['room_id' => 'room-1']);
    $found = fn (string $query): array => array_column(app(ReservationService::class)->list('all', $query)['rows'], 'reservation_id');
    expect($found('Ana Reyes'))->toBe(['r1'])->and($found('0002'))->toBe(['r2'])->and($found('ben@'))->toBe(['r2'])->and($found('0917 123'))->toBe(['r1'])
        ->and($found('101'))->toBe(['r2'])->and($found('nobody'))->toBe([])->and($found(''))->toBe(['r2', 'r1']);
    $this->get('/core1/hotel/reservations?q=Ana')->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'upcoming')->where('data.q', 'Ana')->has('data.rows', 1)
        ->where('data.rows.0.nights', 2)->where('data.total', 1));
});

it('shows long lists in pages', function (): void {
    foreach (range(1, 5) as $n) {
        booking($n);
    }
    $service = app(ReservationService::class);
    expect($service->list('all', '', 2, 2))->toMatchArray(['page' => 2, 'pages' => 3, 'total' => 5])
        ->and(array_column($service->list('all', '', 2, 2)['rows'], 'reservation_id'))->toBe(['r3', 'r2'])
        ->and($service->list('all', '', 99, 2)['page'])->toBe(3);
    booking(6, more: ['arrival' => date('Y-m-d', strtotime('+20 days')), 'departure' => date('Y-m-d', strtotime('+21 days'))]);
    expect($service->list('upcoming', '')['total'])->toBe(5)->and($service->counts()['upcoming'])->toBe(5);
});

it('prices every room type for the dates asked, with how many are free', function (): void {
    booking(1, more: ['arrival' => date('Y-m-d'), 'departure' => date('Y-m-d', strtotime('+1 day'))]);
    $this->get('/core1/hotel/reservations?new=1')->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'new')
        ->where('data.stay', ['arrival' => date('Y-m-d'), 'departure' => date('Y-m-d', strtotime('+1 day')), 'adults' => 2, 'children' => 0])
        ->where('data.quotes.0', ['type_id' => 'type-1', 'name' => 'Deluxe', 'max_guests' => 2, 'free' => 0, 'nights' => 1, 'total' => 3000, 'rate' => 3000, 'fits' => true])
        ->where('data.quotes.1.free', 1));
    $from = date('Y-m-d', strtotime('+10 days'));
    $this->get('/core1/hotel/reservations?tab=new&arrival='.$from.'&departure='.date('Y-m-d', strtotime('+13 days')).'&adults=3')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('data.stay.adults', 3)->where('data.quotes.0.fits', false)->where('data.quotes.0.free', 1)->where('data.quotes.1.total', 15000)->where('data.quotes.1.nights', 3));
    // Dates that make no sense become a one-night stay.
    $this->get('/core1/hotel/reservations?tab=new&arrival=2020-01-01&departure=2020-02-31')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('data.stay.arrival', date('Y-m-d'))->where('data.stay.departure', date('Y-m-d', strtotime('+1 day'))));
});

it('leaves guests in house to the front desk', function (): void {
    booking(1, more: ['status' => 'Checked in', 'room_id' => 'room-1']);
    $this->post('/core1/hotel/reservations/r1/assign', ['room_id' => 'room-1'])->assertSessionHas('danger', 'This guest is already in a room. Use Move room at the front desk, so the bill and housekeeping follow.');
});

it('opens a booking under the tab it belongs to', function (): void {
    booking(1);
    booking(2, 'g2', ['status' => 'Cancelled']);
    $opened = fn (string $id): array => $this->get("/core1/hotel/reservations?id=$id")->assertOk()->viewData('page')['props'];
    $active = fn (array $props): array => array_column(array_filter($props['shell']['tabs'], static fn (array $tab): bool => $tab['active']), 'href');
    expect($active($opened('r1')))->toBe(['/core1/hotel/reservations?tab=upcoming'])->and($active($opened('r2')))->toBe(['/core1/hotel/reservations?tab=all']);
});
