<?php

use App\Core1\Hotel\Folio;
use App\Core1\Hotel\PaymentSlips;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Core1\Hotel\LoyaltySchema;
use Tests\Feature\Hr4\Hr4Schema;

/** Every deposit and payment has its own numbered slip, and printing one records no money. */
beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    config(['atiera.data_key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    LoyaltySchema::hotelAndRestaurant();
    DB::table('erp_settings')->insert([['setting_key' => 'employer_name', 'value' => 'ATIERA Hotel & Restaurant'], ['setting_key' => 'employer_tin', 'value' => '000-123-456-00000']]);
    $this->actingAs(Hr4Schema::user('clerk', ['frontdesk.manage' => 'all', 'reservation.manage' => 'all']));
    DB::table('hotel_guests')->insert(['guest_id' => 'g1', 'first_name' => 'Lola', 'last_name' => 'Santos']);
    LoyaltySchema::stay('1', 'g1');
});

/** @return array<string, mixed> the paper of the copy that pressing Print slip makes */
function printedSlip(string $itemId): array
{
    $to = (string) test()->post("/core1/hotel/payment-slips/$itemId")->assertRedirect()->headers->get('Location');
    test()->get($to)->assertOk()->assertHeader('Content-Type', 'application/pdf');

    return app(PaymentSlips::class)->paper($itemId, basename($to));
}

it('gives each payment its own number, and a second copy the same number', function (): void {
    foreach ([['amount' => 1000, 'method' => 'Cash'], ['amount' => 500.5, 'method' => 'Card', 'reference' => 'APPR-77']] as $payment) {
        $this->post('/core1/hotel/frontdesk/1/payment', $payment)->assertSessionHasNoErrors();
    }
    $id = fn (float $amount): string => (string) DB::table('hotel_folio_items')->where('amount', -$amount)->value('item_id');
    $money = fn (): array => [DB::table('hotel_folio_items')->count(), DB::table('fin_journal')->count(), app(Folio::class)->balance('1')];
    $before = $money();

    $cash = printedSlip($id(1000));
    $card = printedSlip($id(500.5));
    $again = printedSlip($id(1000));
    $year = date('Y');

    expect($cash)->toMatchArray(['slip_no' => "PS-$year-0001", 'copy' => 1, 'kind' => 'Payment', 'amount' => 1000.0, 'method' => 'Cash', 'reference' => ''])
        ->and($card)->toMatchArray(['slip_no' => "PS-$year-0002", 'copy' => 1, 'amount' => 500.5, 'method' => 'Card', 'reference' => 'APPR-77'])
        ->and($again)->toMatchArray(['slip_no' => "PS-$year-0001", 'copy' => 2])
        ->and($money())->toBe($before);
    expect(view('pdf.payment-slip', $cash)->render())->toContain('₱1,000.00', 'Lola Santos', 'RES-1', '000-123-456-00000')->not->toContain('Reprint')
        ->and(view('pdf.payment-slip', $again)->render())->toContain('Reprint · copy 2')
        ->and(view('pdf.payment-slip-footer', $cash)->render())->toContain('This is not an official invoice.');
    expect(DB::table('user_audit_logs')->where('action', 'core1.payment_slip.print')->count())->toBe(3);
});

it('prints a deposit before check-in, for the people who take reservations too', function (): void {
    DB::table('hotel_folio_items')->delete();
    DB::table('hotel_reservations')->update(['status' => 'Confirmed', 'arrival' => today()->addDay()->toDateString(), 'departure' => today()->addDays(2)->toDateString()]);
    $this->actingAs(Hr4Schema::user('booker', ['reservation.manage' => 'all']));
    $this->post('/core1/hotel/reservations/1/deposit', ['amount' => 1500, 'method' => 'Cash'])->assertSessionHasNoErrors();

    $slip = printedSlip((string) DB::table('hotel_folio_items')->value('item_id'));
    expect($slip)->toMatchArray(['kind' => 'Deposit', 'amount' => 1500.0])
        ->and(view('pdf.payment-slip', $slip)->render())->toContain('This deposit is taken off your bill.');
});

it('prints no slip for a charge, a refund or a line that is not there', function (): void {
    LoyaltySchema::folio('1', 'Refund', 100, 'manual', 'refund');
    foreach ([...DB::table('hotel_folio_items')->pluck('item_id'), 'gone'] as $id) {
        $this->post("/core1/hotel/payment-slips/$id")->assertSessionHas('danger', 'A slip is printed for a deposit or a payment. Choose one on the bill.');
    }
    LoyaltySchema::folio('1', 'Payment', -100, 'manual', 'paid');
    $this->get('/core1/hotel/payment-slips/1-Payment-paid/gone')->assertSessionHas('danger', 'This payment slip was not found.');
    expect(DB::table('hotel_payment_slips')->count())->toBe(0);
});

it('refuses people without the front desk or reservations', function (): void {
    LoyaltySchema::folio('1', 'Payment', -100, 'manual', 'paid');
    $this->actingAs(Hr4Schema::user('waiter', ['pos.use' => 'all']));
    $this->post('/core1/hotel/payment-slips/1-Payment-paid')->assertForbidden();
    $this->get('/core1/hotel/payment-slips/1-Payment-paid/any')->assertForbidden();
});
