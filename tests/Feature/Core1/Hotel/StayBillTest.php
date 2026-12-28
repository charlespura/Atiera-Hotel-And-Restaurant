<?php

use App\Core1\Hotel\StayBill;
use App\Core1\Hotel\StayBillPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core1\Hotel\LoyaltySchema;
use Tests\Feature\Hr4\Hr4Schema;

/** The paper bill of a stay: it says what the screen and the books say, every copy counts, and only the front desk prints it. */
beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    config(['atiera.data_key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    LoyaltySchema::hotelAndRestaurant();
    DB::table('erp_settings')->insert([
        ['setting_key' => 'employer_name', 'value' => 'ATIERA Hotel & Restaurant'],
        ['setting_key' => 'employer_address', 'value' => '123 Sample Avenue'],
        ['setting_key' => 'employer_tin', 'value' => '000-123-456-00000'],
    ]);
    DB::table('hr_configurable_types')->insert(['type_id' => 'tt', 'group_key' => 'fleet_trip_type', 'name' => 'Guest transfer', 'behavior_key' => 'guest_transfer']);
    $this->actingAs(Hr4Schema::user('clerk', ['frontdesk.manage' => 'all', 'pos.use' => 'all', 'reservation.manage' => 'all']));
    DB::table('hotel_guests')->insert(['guest_id' => 'g1', 'first_name' => 'Lola', 'last_name' => 'Santos']);
    // Three nights at 3,000 that end today, nothing on the folio yet.
    DB::table('hotel_reservations')->insert(['reservation_id' => '1', 'res_no' => 'RES-1', 'guest_id' => 'g1', 'type_id' => 'type-1', 'room_id' => 'room-1', 'arrival' => today()->subDays(3)->toDateString(),
        'departure' => today()->toDateString(), 'rate' => 3000, 'stay_total' => 9000, 'status' => 'Checked in']);
    $this->url = '/core1/hotel/frontdesk/1';
});

/** @return array<string, mixed> the paper of the copy that pressing Print bill makes */
function printedBill(string $url): array
{
    $to = (string) test()->post("$url/bill")->assertRedirect()->headers->get('Location');

    return app(StayBill::class)->paper('1', basename($to));
}

/** @param array<string, mixed> $bill what its printed rows add up to */
function rowsAddUp(array $bill): void
{
    $sum = static fn (string $part): float => round(array_sum(array_column($bill[$part], 'amount')), 2);
    expect(round($sum('charges') + $sum('off'), 2))->toBe($bill['charged'])
        ->and($sum('payments'))->toBe($bill['paid'])
        ->and(round($bill['charged'] - $bill['paid'], 2))->toBe($bill['balance'])
        ->and(round($bill['balance'] + $bill['nights_amount'] + $sum('transfers'), 2))->toBe($bill['due']);
}

/** The output VAT of every journal entry (each test has one stay). */
function vatInBooks(): float
{
    return round((float) DB::table('fin_journal_lines')->where('account_code', '2200')->sum(DB::raw('credit - debit')), 2);
}

/** Everything that can be on a bill: an audited night, extras, a restaurant order, a senior, a discount and a payment. */
function busyStay(string $url): void
{
    test()->post('/core1/hotel/frontdesk/night-audit', ['date' => today()->subDays(3)->toDateString()])->assertSessionHasNoErrors();
    test()->post("$url/charge", ['kind' => 'Laundry', 'amount' => 1120, 'description' => 'Barong, dry clean'])->assertSessionHasNoErrors();
    LoyaltySchema::bill('5', 1000, 'Dine-in');
    test()->post('/core2/restaurant/pos/5/room', ['reservation_id' => '1'])->assertSessionHasNoErrors();
    test()->post("$url/senior-pwd", ['sharing' => 2, 'people' => [['kind' => 'Senior citizen', 'full_name' => 'Lola Santos', 'id_no' => 'QC-2020-12345']]])->assertSessionHasNoErrors();
    test()->post("$url/charge", ['discount' => 1, 'amount' => 100, 'description' => 'Complained about the noise'])->assertSessionHasNoErrors();
    test()->post("$url/payment", ['amount' => 2000, 'method' => 'Card', 'reference' => 'APPR-77'])->assertSessionHasNoErrors();
}

it('prints the bill so far with the total of the screen and the VAT of the books', function (): void {
    busyStay($this->url);
    $paper = printedBill($this->url);
    $bill = $paper['bill'];

    expect($paper)->toMatchArray(['paper' => 'Bill so far', 'copy' => 1, 'nights' => 3])
        ->and($paper['hotel'])->toBe(['name' => 'ATIERA Hotel & Restaurant', 'address' => '123 Sample Avenue', 'tin' => '000-123-456-00000'])
        ->and($bill['nights'])->toBe(2)
        ->and($bill['vat'])->toBe(vatInBooks())->toBeGreaterThan(0.0);
    rowsAddUp($bill);
    $this->get('/core1/hotel/frontdesk?id=1')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('view.due.total', fn ($total): bool => (float) $total === $bill['due'])->where('view.balance', fn ($balance): bool => (float) $balance === $bill['balance']));

    // One line per restaurant order; the kind before what the desk typed; the reason of a discount stays in the hotel.
    expect(array_column($bill['charges'], 'text'))->toContain('Cafe Atiera · ORD-5', 'Laundry: Barong, dry clean')
        ->and(array_column($bill['off'], 'text'))->toBe(['Discount', 'Senior/PWD: no VAT', 'Senior/PWD: 20% off'])
        ->and(array_column($bill['payments'], 'text'))->toBe(['Payment · Card · APPR-77'])
        ->and($paper['people'][0]['id_no'])->toEndWith('2345')->not->toContain('QC');
    expect(DB::table('hotel_reservations')->value('status'))->toBe('Checked in');
});

it('prints the final bill after check-out, and marks the second copy as a reprint', function (): void {
    busyStay($this->url);
    $due = printedBill($this->url)['bill']['due'];
    $this->post("$this->url/settle", ['total' => $due, 'method' => 'Cash', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();

    $final = printedBill($this->url);
    // Its first copy, although the bill so far was printed before.
    expect($final)->toMatchArray(['paper' => 'Final bill', 'copy' => 1])
        ->and($final['bill'])->toMatchArray(['balance' => 0.0, 'due' => 0.0, 'nights' => 0, 'vat' => vatInBooks()])
        ->and($final['bill']['paid'])->toBe(round(2000 + $due, 2));
    rowsAddUp($final['bill']);

    $again = printedBill($this->url);
    expect($again['copy'])->toBe(2)
        ->and(view('pdf.stay-bill', $final)->render())->not->toContain('Reprint')
        ->and(view('pdf.stay-bill', $again)->render())->toContain('Reprint · copy 2')
        ->and(app(StayBillPdf::class)->make($again))->toStartWith('%PDF-');
});

it('shows a deposit, a refund, a company and used points where they belong', function (): void {
    foreach ([['Deposit', -1000, 'Deposit · Cash'], ['Refund', 200, 'Refund of overpayment'], ['City ledger', -500, 'Moved to Acme Travel (SI-1)']] as [$kind, $amount, $text]) {
        LoyaltySchema::folio('1', $kind, $amount, 'manual', $kind);
        DB::table('hotel_folio_items')->where('kind', $kind)->update(['description' => $text]);
    }
    LoyaltySchema::folio('1', 'Discount', -300, 'loyalty_codes', 'code');
    LoyaltySchema::folio('1', 'Discount', 100, 'loyalty_return', 'code-back');

    $bill = printedBill($this->url)['bill'];
    expect(array_column($bill['payments'], 'amount', 'text'))->toEqualCanonicalizing(['Deposit' => 1000.0, 'Refund' => -200.0, 'Billed to Acme Travel (SI-1)' => 500.0])
        ->and($bill['off'])->toBe([['text' => 'Loyalty points', 'amount' => -200.0]])
        ->and($bill['paid'])->toBe(1300.0)->and($bill['due'])->toBe(round(9000 - 200 - 1300, 2));
    rowsAddUp($bill);
});

it('adds a transfer that is not finished yet to what the guest pays when leaving', function (): void {
    $trip = fn (string $no, string $status, float $fee, string $type = 'Guest transfer') => DB::table('fleet_trips')->insert(['trip_id' => $no, 'trip_no' => $no, 'trip_type' => $type, 'reservation_id' => '1',
        'depart_at' => '2026-12-30 14:00:00', 'status' => $status, 'charge_amount' => $fee]);
    $trip('TRP-1', 'Approved', 1500);
    $trip('TRP-2', 'Cancelled', 1500);
    $trip('TRP-3', 'Approved', 0);
    $trip('TRP-4', 'Requested', 900, 'Delivery');

    $paper = printedBill($this->url);
    expect(array_column($paper['bill']['transfers'], 'amount', 'text'))->toBe(['Transfer TRP-1' => 1500.0])
        ->and($paper['bill'])->toMatchArray(['charged' => 0.0, 'nights_amount' => 9000.0, 'total' => 10500.0, 'due' => 10500.0])
        ->and(view('pdf.stay-bill', $paper)->render())->toContain('Transfer TRP-1 on Dec 30, 2:00 PM, not finished yet');
    rowsAddUp($paper['bill']);
});

it('opens a copy as a PDF, until the bill is no longer what was printed', function (): void {
    $copy = (string) $this->post("$this->url/bill")->headers->get('Location');
    $this->get($copy)->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $this->post("$this->url/charge", ['kind' => 'Minibar', 'amount' => 80, 'description' => 'Water']);
    $this->get($copy)->assertRedirect('/core1/hotel/frontdesk?id=1')->assertSessionHas('danger', 'The bill changed after this copy. Print it again.');
    $this->get("$this->url/bill/gone")->assertSessionHas('danger', 'This printed bill was not found.');
});

it('records who printed each copy, and refuses people without the front desk', function (): void {
    $copy = (string) $this->post("$this->url/bill")->headers->get('Location');
    $this->post("$this->url/bill");
    expect(DB::table('hotel_bill_prints')->orderBy('copy_no')->pluck('printed_by', 'copy_no')->all())->toBe([1 => 'clerk', 2 => 'clerk'])
        ->and(DB::table('user_audit_logs')->where('action', 'core1.bill.print')->count())->toBe(2);

    $this->actingAs(Hr4Schema::user('waiter', ['pos.use' => 'all', 'reservation.manage' => 'all']));
    $this->post("$this->url/bill")->assertForbidden();
    $this->get($copy)->assertForbidden();
    expect(DB::table('hotel_bill_prints')->count())->toBe(2);
});

it('prints nothing before check-in or for a stay that is not there', function (): void {
    DB::table('hotel_reservations')->update(['status' => 'Confirmed']);
    $this->post("$this->url/bill")->assertSessionHas('danger', 'The bill can be printed once the guest has checked in.');
    $this->post('/core1/hotel/frontdesk/gone/bill')->assertSessionHas('danger', 'Reservation not found.');
    expect(DB::table('hotel_bill_prints')->count())->toBe(0);
});

it('sends the desk to the payment slip after a payment, not to a second receipt in FIN', function (): void {
    $this->post("$this->url/payment", ['amount' => 100, 'method' => 'Cash'])
        ->assertSessionHas('success', 'Payment of ₱100.00 recorded. Press Print slip beside it on the bill if the guest wants it on paper.');
});
