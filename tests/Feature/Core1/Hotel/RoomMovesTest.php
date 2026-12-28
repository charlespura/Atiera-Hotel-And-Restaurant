<?php

use App\Core1\Hotel\Folio;
use App\Core1\Hotel\HotelOperations;
use App\Core1\Hotel\RoomMoves;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core1\Hotel\LoyaltySchema;
use Tests\Feature\Hr4\Hr4Schema;

/** Moving a guest to another room during the stay, and settling and checking out in one step. */
beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    LoyaltySchema::hotelAndRestaurant();
    $this->actingAs(Hr4Schema::user('clerk', ['frontdesk.manage' => 'all']));
    DB::table('hotel_guests')->insert([['guest_id' => 'g1', 'first_name' => 'Ana', 'last_name' => 'Reyes'], ['guest_id' => 'g2', 'first_name' => 'Ben', 'last_name' => 'Cruz']]);
    LoyaltySchema::stay('1', 'g1');
    DB::table('hotel_reservations')->where('reservation_id', '1')->update(['departure' => date('Y-m-d', strtotime('+2 days')), 'stay_total' => 9000]);
});

function moveTo(object $test, array $in = [])
{
    return $test->post('/core1/hotel/frontdesk/1/move', ['room_id' => 'room-9', 'reason' => 'Air conditioning is broken', ...$in]);
}

function stayOf(string $id = '1'): array
{
    return app(HotelOperations::class)->findReservation($id);
}

it('moves the guest at the old price, and sends the old room to housekeeping', function (): void {
    LoyaltySchema::suite();
    $this->get('/core1/hotel/frontdesk?id=1')->assertInertia(fn (AssertableInertia $page) => $page->has('view.moveRooms', 1)
        ->where('view.moveRooms.0.room_no', '901')->where('view.moveRooms.0.rate', 5000)->where('view.moveRooms.0.same_type', false)->has('view.moves', 0));

    moveTo($this)->assertSessionHas('success', 'Ana Reyes moved to room 901, at ₱3,000.00 a night. Housekeeping was told about room 101.');
    expect(stayOf())->toMatchArray(['room_no' => '901', 'type_id' => 'type-2', 'rate' => 3000, 'stay_total' => 9000]);
    $this->assertDatabaseHas('hotel_rooms', ['room_id' => 'room-1', 'housekeeping_status' => 'Dirty']);
    $this->assertDatabaseHas('hotel_hk_tasks', ['room_id' => 'room-1', 'notes' => 'Guest moved to room 901']);
    $this->get('/core1/hotel/frontdesk?id=1')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('view.moves.0.from_room', '101')->where('view.moves.0.to_room', '901')->where('view.moves.0.reason', 'Air conditioning is broken'));
});

it('charges the new room\'s price from tonight, and keeps the nights already slept', function (): void {
    LoyaltySchema::suite();
    DB::table('hotel_reservations')->where('reservation_id', '1')->update(['arrival' => date('Y-m-d', strtotime('-2 days')), 'stay_total' => 12000]);
    moveTo($this, ['new_rate' => 1]);
    // Two nights slept at 3,000 (one of them was not on the bill yet), two to come at 5,000.
    expect(stayOf())->toMatchArray(['rate' => 5000, 'stay_total' => 16000])
        ->and(app(Folio::class)->balance('1'))->toBe(6000.0)
        ->and(DB::table('hotel_folio_items')->where('source', 'Room night')->count())->toBe(2);
});

it('takes a broken room out of order', function (): void {
    LoyaltySchema::suite();
    DB::table('hotel_reservations')->insert(['reservation_id' => '2', 'res_no' => 'RES-2', 'guest_id' => 'g2', 'type_id' => 'type-1', 'room_id' => 'room-1', 'status' => 'Confirmed',
        'arrival' => date('Y-m-d', strtotime('+5 days')), 'departure' => date('Y-m-d', strtotime('+6 days')), 'rate' => 3000, 'stay_total' => 3000]);
    moveTo($this, ['needs_repair' => 1])->assertSessionHas('success');
    $this->assertDatabaseHas('hotel_rooms', ['room_id' => 'room-1', 'housekeeping_status' => 'Out of order', 'status_note' => 'Air conditioning is broken']);
    expect(stayOf('2')['room_id'])->toBeNull(); // the next guest needs another room
});

it('refuses a room that is not ready or not free', function (string $change, string $message): void {
    LoyaltySchema::suite($change === 'dirty' ? 'Dirty' : 'Clean');
    $other = ['reservation_id' => '2', 'res_no' => 'RES-2', 'guest_id' => 'g2', 'type_id' => 'type-2', 'rate' => 5000, 'stay_total' => 5000, 'arrival' => date('Y-m-d', strtotime('+1 day')), 'departure' => date('Y-m-d', strtotime('+4 days'))];
    match ($change) {
        'taken' => DB::table('hotel_reservations')->insert(['room_id' => 'room-9', 'status' => 'Confirmed'] + $other),
        'type is full' => DB::table('hotel_reservations')->insert(['room_id' => null, 'status' => 'Confirmed'] + $other),
        'too small' => DB::table('hotel_reservations')->where('reservation_id', '1')->update(['adults' => 5]),
        default => null,
    };
    moveTo($this)->assertSessionHasErrors(['room_id' => $message]);
    expect(app(RoomMoves::class)->choices(stayOf(), date('Y-m-d')))->toBe([])->and(stayOf()['room_no'])->toBe('101')
        ->and(DB::table('hotel_room_moves')->count())->toBe(0);
})->with([
    ['dirty', 'Room 901 is dirty. Choose a clean room or ask housekeeping.'],
    ['taken', 'Room 901 is occupied or booked for part of this stay.'],
    ['type is full', 'Every Suite is booked on a night of this stay. Choose another room.'],
    ['too small', 'Suite sleeps up to 4 guests.'],
]);

it('moves only guests in house, to another room, with a reason', function (): void {
    LoyaltySchema::suite();
    moveTo($this, ['room_id' => 'room-1'])->assertSessionHasErrors('room_id');
    moveTo($this, ['reason' => ''])->assertSessionHasErrors('reason');
    DB::table('hotel_reservations')->update(['status' => 'Checked out']);
    moveTo($this)->assertSessionHas('danger', 'This guest is not in house.');
    $this->actingAs(Hr4Schema::user('nobody'));
    moveTo($this)->assertForbidden();
});

it('takes the payment and checks out in one step', function (): void {
    $key = '11111111-1111-4111-8111-111111111111';
    $settle = fn (float $total, array $in = []) => $this->post('/core1/hotel/frontdesk/1/settle', ['total' => $total, 'method' => 'Cash', 'form_key' => $key, ...$in]);
    DB::table('hotel_reservations')->where('reservation_id', '1')->update(['arrival' => date('Y-m-d', strtotime('-2 days')), 'departure' => date('Y-m-d')]);

    // One night of the two is not on the bill yet: the desk sees 6,000.
    $this->get('/core1/hotel/frontdesk?tab=departures')->assertInertia(fn (AssertableInertia $page) => $page->where('data.reservations.0.due', ['nights' => 1, 'amount' => 3000, 'transfers' => [], 'total' => 6000]));
    $settle(5000)->assertSessionHas('danger', 'The bill just changed to ₱6,000.00. Check it with the guest, then try again.');
    $settle(6000, ['method' => 'Card'])->assertSessionHas('danger', 'Enter the card approval or transfer reference.');
    expect(stayOf()['status'])->toBe('Checked in')->and(app(Folio::class)->balance('1'))->toBe(6000.0);

    $settle(6000)->assertSessionHas('success', 'Ana Reyes checked out. Room 101 is sent to housekeeping.');
    expect(stayOf()['status'])->toBe('Checked out')->and(app(Folio::class)->balance('1'))->toBe(0.0);
    $settle(6000); // sent twice: nothing is taken again
    expect(DB::table('hotel_folio_items')->where('kind', 'Payment')->count())->toBe(1);
});

it('offers each arrival the clean rooms it can have, with the room set for it first', function (): void {
    DB::table('hotel_rooms')->insert([['room_id' => 'room-2', 'room_no' => '102', 'type_id' => 'type-1', 'housekeeping_status' => 'Clean'], ['room_id' => 'room-3', 'room_no' => '103', 'type_id' => 'type-1', 'housekeeping_status' => 'Inspected'],
        ['room_id' => 'room-4', 'room_no' => '104', 'type_id' => 'type-1', 'housekeeping_status' => 'Dirty']]);
    $arrival = ['type_id' => 'type-1', 'status' => 'Confirmed', 'arrival' => date('Y-m-d'), 'departure' => date('Y-m-d', strtotime('+1 day')), 'rate' => 3000, 'stay_total' => 3000];
    DB::table('hotel_reservations')->insert([['reservation_id' => '2', 'res_no' => 'RES-2', 'guest_id' => 'g2', 'room_id' => 'room-3'] + $arrival, ['reservation_id' => '3', 'res_no' => 'RES-3', 'guest_id' => 'g1', 'room_id' => null] + $arrival]);
    $this->get('/core1/hotel/frontdesk')->assertInertia(fn (AssertableInertia $page) => $page->has('data.reservations', 2)
        ->where('data.rooms.2', [['room_id' => 'room-3', 'room_no' => '103', 'housekeeping_status' => 'Inspected'], ['room_id' => 'room-2', 'room_no' => '102', 'housekeeping_status' => 'Clean']])
        ->where('data.rooms.3', [['room_id' => 'room-2', 'room_no' => '102', 'housekeeping_status' => 'Clean']]));
    $this->post('/core1/hotel/frontdesk/2/checkin', ['room_id' => 'room-3'])->assertSessionHas('success', 'Ben Cruz checked in to room 103.');
});
