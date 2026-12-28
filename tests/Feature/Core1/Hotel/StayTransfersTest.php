<?php

use App\Core1\Hotel\Folio;
use App\Log2\Fleet\TripService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core1\Hotel\LoyaltySchema;
use Tests\Feature\Hr4\Hr4Schema;

/** The airport transfer fee is charged once: when the trip finishes, or at check-out when the guest leaves first. */
beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    config(['atiera.data_key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    LoyaltySchema::hotelAndRestaurant();
    DB::unprepared("
        ALTER TABLE fleet_trips ADD COLUMN vehicle_id char(36) NULL, ADD COLUMN department_id char(36) NULL, ADD COLUMN odometer_start int NULL, ADD COLUMN odometer_end int NULL,
            ADD COLUMN completed_at datetime NULL, ADD COLUMN review_note varchar(255) NULL, ADD COLUMN approved_by char(36) NULL, ADD COLUMN approved_at datetime NULL;
        CREATE TABLE fleet_vehicles (vehicle_id char(36) NOT NULL PRIMARY KEY, status varchar(30) NULL, odometer int NULL);
        INSERT INTO fleet_vehicles VALUES ('van-1', 'On trip', 100);
    ");
    DB::table('hr_configurable_types')->insert(['type_id' => 'tt', 'group_key' => 'fleet_trip_type', 'name' => 'Guest transfer', 'behavior_key' => 'guest_transfer']);
    $this->actingAs(Hr4Schema::user('clerk', ['frontdesk.manage' => 'all']));
    Hr4Schema::user('desk2', ['frontdesk.manage' => 'all']);
    DB::table('hotel_guests')->insert(['guest_id' => 'g1', 'first_name' => 'Lola', 'last_name' => 'Santos']);
    LoyaltySchema::stay('1', 'g1');
    DB::table('fleet_trips')->insert(['trip_id' => 'trip-1', 'trip_no' => 'TRP-1', 'trip_type' => 'Guest transfer', 'reservation_id' => '1', 'pickup' => 'Hotel', 'destination' => 'NAIA',
        'depart_at' => now()->addHour(), 'status' => 'Dispatched', 'charge_amount' => 1500, 'vehicle_id' => 'van-1', 'odometer_start' => 100]);
    $this->url = '/core1/hotel/frontdesk/1';
});

function theTransfer(): array
{
    return ['requester_user_id' => null] + (array) DB::table('fleet_trips')->where('trip_id', 'trip-1')->first();
}

function endTransfer(): string
{
    return app(TripService::class)->finish(theTransfer(), 140, ['liters' => 0, 'amount' => 0, 'station' => '', 'receipt_no' => ''], 'clerk');
}

function payAndLeave(float $total): void
{
    test()->post('/core1/hotel/frontdesk/1/settle', ['total' => $total, 'method' => 'Cash', 'form_key' => (string) Str::uuid()]);
}

function transferStay(): string
{
    return (string) DB::table('hotel_reservations')->value('status');
}

/** @return list<float> the transfer lines on the bill */
function transferFees(): array
{
    return DB::table('hotel_folio_items')->where('kind', 'Transport')->orderByDesc('amount')->pluck('amount')->map(floatval(...))->all();
}

it('takes the fee at check-out when the guest leaves before the trip ends, and not again when it ends', function (): void {
    $this->get('/core1/hotel/frontdesk?id=1')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('view.due.total', fn ($total): bool => (float) $total === 4500.0)->where('view.due.transfers.0.trip_no', 'TRP-1'));
    $this->get('/core1/hotel/frontdesk?tab=departures')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('data.reservations.0.due.total', fn ($total): bool => (float) $total === 4500.0));

    payAndLeave(4500);
    expect(transferStay())->toBe('Checked out')->and(transferFees())->toBe([1500.0])->and(app(Folio::class)->balance('1'))->toBe(0.0);
    // 1,500 with VAT: 1,339.29 transport income and 160.71 VAT, owed by the guest and paid.
    $entry = DB::table('hotel_folio_items')->where('kind', 'Transport')->value('item_id');
    expect(LoyaltySchema::posted('Folio', $entry))->toBe(['1100' => -1500.0, '2200' => 160.71, '4300' => 1339.29]);

    endTransfer();
    expect(transferFees())->toBe([1500.0])->and(app(Folio::class)->balance('1'))->toBe(0.0)
        ->and(DB::table('notifications')->where('source_table', 'hotel_reservations')->count())->toBe(0);
});

it('does not let the guest leave without paying the fee', function (): void {
    payAndLeave(3000); // the total before the transfer was asked for
    expect(transferStay())->toBe('Checked in')->and(session('danger'))->toContain('4,500.00');

    DB::table('hotel_folio_items')->where('kind', 'Transport')->delete();
    LoyaltySchema::folio('1', 'Payment', -3000, 'manual', 'paid');
    $this->post("$this->url/checkout")->assertSessionHas('info', '1 airport transfer(s) were posted. Balance ₱1,500.00: record the payment or move it to the city ledger, then check out.');
    expect(transferStay())->toBe('Checked in')->and(transferFees())->toBe([1500.0]);
});

it('charges a trip that ended before check-out once', function (): void {
    expect(endTransfer())->toContain('The transfer fee of ₱1,500.00 is on the guest folio.');
    payAndLeave(4500);
    expect(transferStay())->toBe('Checked out')->and(transferFees())->toBe([1500.0]);
});

it('gives the fee back when the ride is cancelled after check-out, and tells the front desk', function (): void {
    DB::table('fleet_trips')->update(['status' => 'Approved']);
    payAndLeave(4500);
    app(TripService::class)->cancel(theTransfer(), 'No driver');

    expect(transferFees())->toBe([1500.0, -1500.0])->and(app(Folio::class)->balance('1'))->toBe(-1500.0)
        ->and(DB::table('notifications')->where('recipient_id', 'desk2')->where('title', 'Transfer fee to refund')->value('message'))->toContain('Refund ₱1,500.00');
    // Income and VAT of the ride are back to nothing.
    expect(LoyaltySchema::posted('Folio'))->not->toHaveKeys(['4300', '2200']);

    $this->post("$this->url/refund", ['cash_account' => '1000', 'manager_username' => 'boss', 'manager_pin' => '246810'])->assertSessionHas('success');
    expect(app(Folio::class)->balance('1'))->toBe(0.0);
});

it('takes the senior discount of a cancelled ride off with it', function (): void {
    DB::table('fleet_trips')->update(['status' => 'Requested']);
    $this->post("$this->url/senior-pwd", ['sharing' => 1, 'people' => [['kind' => 'Senior citizen', 'full_name' => 'Lola Santos', 'id_no' => 'QC-1']]])->assertSessionHasNoErrors();
    $before = app(Folio::class)->balance('1');
    $this->post("$this->url/checkout");
    $ride = DB::table('hotel_folio_items')->where('kind', 'Transport')->value('item_id');
    $this->post("$this->url/items/$ride/own-use", ['own_use' => 1]);
    // 1,500 / 1.12 less 20%
    expect(app(Folio::class)->balance('1'))->toBe(round($before + 1071.43, 2));

    app(TripService::class)->reject(theTransfer(), 'No van today', 'clerk');
    expect(app(Folio::class)->balance('1'))->toBe($before)
        ->and((float) DB::table('hotel_folio_items')->where('benefit_of', $ride)->sum('benefit_net'))->toBe(0.0);
    // Changing the people again finds nothing left to correct on the ride.
    $lines = DB::table('hotel_folio_items')->where('benefit_of', $ride)->count();
    $this->post("$this->url/senior-pwd", ['sharing' => 1, 'people' => []]);
    expect(DB::table('hotel_folio_items')->where('benefit_of', $ride)->count())->toBe($lines);
});

it('still charges a stay that checked out before this rule, and asks the front desk to collect', function (): void {
    DB::table('hotel_reservations')->update(['status' => 'Checked out']);
    endTransfer();
    endTransferAgain();
    expect(transferFees())->toBe([1500.0])
        ->and(DB::table('notifications')->where('recipient_id', 'desk2')->where('title', 'Transfer fee to collect')->count())->toBe(1);
});

function endTransferAgain(): void
{
    DB::table('fleet_trips')->update(['status' => 'Dispatched']);
    endTransfer();
}

it('leaves trips without a fee and trips that are not for guests off the bill', function (): void {
    DB::table('fleet_trips')->update(['trip_type' => 'Delivery']);
    payAndLeave(3000);
    expect(transferStay())->toBe('Checked out')->and(transferFees())->toBe([]);
});
