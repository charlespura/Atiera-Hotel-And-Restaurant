<?php

use App\Core1\Hotel\Folio;
use App\Core1\Hotel\FrontDeskService;
use App\Core1\Hotel\HotelOperations;
use App\Core1\Hotel\LoyaltyPoints;
use App\Core1\Hotel\SeniorPwdDiscount;
use App\Core2\Restaurant\PosService;
use App\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core1\Hotel\LoyaltySchema;
use Tests\Feature\Hr4\Hr4Schema;

/** The senior citizen and PWD discount on a stay and on a restaurant bill: the amounts, the journal, and who gets it. */
beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    config(['atiera.data_key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    LoyaltySchema::hotelAndRestaurant();
    $this->actingAs(Hr4Schema::user('clerk', ['frontdesk.manage' => 'all', 'pos.use' => 'all', 'loyalty.enroll' => 'all']));
    DB::table('hotel_guests')->insert(['guest_id' => 'g1', 'first_name' => 'Lola', 'last_name' => 'Santos']);
});

/** @return list<array<string, string>> */
function senior(string $name = 'Lola Santos', string $id = 'QC-2020-12345', string $kind = 'Senior citizen'): array
{
    return [['kind' => $kind, 'full_name' => $name, 'id_no' => $id]];
}

function stayBalance(string $id = '1'): float
{
    return app(Folio::class)->balance($id);
}

it('takes the VAT and 20% off the share of the people entitled to it', function (): void {
    $discount = app(SeniorPwdDiscount::class);
    expect($discount->split(1120))->toBe(['net' => 1000.0, 'vat' => 120.0, 'discount' => 200.0])
        ->and($discount->split(0))->toBe(['net' => 0.0, 'vat' => 0.0, 'discount' => 0.0])
        ->and(SeniorPwdDiscount::share(3000, 1, 2))->toBe(1500.0)
        ->and(SeniorPwdDiscount::share(1000, 1, 3))->toBe(333.33)
        ->and(SeniorPwdDiscount::share(3000, 0, 2))->toBe(0.0)
        ->and(SeniorPwdDiscount::share(3000, 3, 2))->toBe(3000.0); // never more than the whole amount
});

it('gives the discount on every room night, and only posts what changed', function (): void {
    LoyaltySchema::stay('1', 'g1');
    $url = '/core1/hotel/frontdesk/1/senior-pwd';

    // Two in the room, one senior: half of 3,000 is 1,500, that is 1,339.29 without VAT, less 267.86.
    $this->post($url, ['sharing' => 2, 'people' => senior()])->assertSessionHas('success', 'Senior citizen / PWD discount saved: ₱428.57 off so far. Every next night gets it too.');
    expect(stayBalance())->toBe(2571.43)
        ->and(LoyaltySchema::posted('Folio'))->toBe(['1100' => 428.57, '2200' => -160.71, '4800' => -267.86]);

    // Saving the same again changes nothing.
    $person = DB::table('senior_pwd_guests')->value('person_id');
    $this->post($url, ['sharing' => 2, 'people' => [['person_id' => $person, 'kind' => 'Senior citizen', 'full_name' => 'Lola Santos', 'id_no' => '']]])->assertSessionHasNoErrors();
    expect(DB::table('hotel_folio_items')->count())->toBe(2)->and(DB::table('fin_journal')->count())->toBe(1);

    // Alone in the room after all: the whole night, and only the difference is posted.
    $this->post($url, ['sharing' => 1, 'people' => senior()]);
    expect(stayBalance())->toBe(2142.86)->and(LoyaltySchema::posted('Folio'))->toBe(['1100' => 857.14, '2200' => -321.43, '4800' => -535.71]);

    $this->post($url, ['sharing' => 2, 'people' => []])->assertSessionHas('success', 'The senior citizen / PWD discount is off this stay.');
    expect(stayBalance())->toBe(3000.0)->and(LoyaltySchema::posted('Folio'))->toBe([])->and(DB::table('senior_pwd_guests')->count())->toBe(0);
});

it('keeps the ID number encrypted, and masked on the screen', function (): void {
    LoyaltySchema::stay('1', 'g1');
    $this->post('/core1/hotel/frontdesk/1/senior-pwd', ['sharing' => 2, 'people' => senior()]);
    expect((string) DB::table('senior_pwd_guests')->value('id_no'))->toStartWith('enc:v1:');
    $this->get('/core1/hotel/frontdesk?id=1')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('view.people.0.full_name', 'Lola Santos')->where('view.people.0.id_no', '•••••••••2345')->where('view.due.total', 2571.43));
});

it('charges the next nights with the discount, also in the night audit', function (): void {
    LoyaltySchema::stay('1', 'g1');
    DB::table('hotel_reservations')->update(['departure' => date('Y-m-d', strtotime('+2 days'))]);
    $this->post('/core1/hotel/frontdesk/1/senior-pwd', ['sharing' => 2, 'people' => senior()]);
    $today = date('Y-m-d');
    expect(app(FrontDeskService::class)->nightAudit($today, $today))->toBe([1, 3000.0])
        ->and(stayBalance())->toBe(5142.86)
        ->and(app(FrontDeskService::class)->nightAudit($today, $today))->toBe([0, 0.0])
        ->and(stayBalance())->toBe(5142.86);
});

it('gives the discount on a charge only the senior used', function (): void {
    LoyaltySchema::stay('1', 'g1');
    $charge = fn (array $more = []) => $this->post('/core1/hotel/frontdesk/1/charge', ['kind' => 'Laundry', 'amount' => 1120, 'description' => 'Barong, dry clean', ...$more]);
    $charge(['own_use' => 1])->assertSessionHas('danger', 'Add the senior citizen or PWD to this stay first.');
    expect(stayBalance())->toBe(3000.0); // the charge is not left behind without its discount

    $this->post('/core1/hotel/frontdesk/1/senior-pwd', ['sharing' => 1, 'people' => senior()]);
    $charge(['own_use' => 1]);
    expect(stayBalance())->toBe(round(2142.86 + 800, 2));

    $item = DB::table('hotel_folio_items')->where('kind', 'Laundry')->value('item_id');
    $night = DB::table('hotel_folio_items')->where('kind', 'Room')->value('item_id');
    $this->post("/core1/hotel/frontdesk/1/items/$item/own-use", ['own_use' => 0]);
    expect(stayBalance())->toBe(round(2142.86 + 1120, 2));
    $this->post("/core1/hotel/frontdesk/1/items/$night/own-use", ['own_use' => 1])->assertSessionHas('danger');
});

it('refuses a list that cannot be right', function (): void {
    LoyaltySchema::stay('1', 'g1');
    $save = fn (array $people, int $sharing = 2) => $this->post('/core1/hotel/frontdesk/1/senior-pwd', ['sharing' => $sharing, 'people' => $people]);
    $save([...senior(), ...senior('Lolo Santos')])->assertSessionHasErrors('people.1.id_no');
    $save([...senior(), ...senior('Lolo Santos', 'qc 2020 12345')])->assertSessionHasErrors('people.1.id_no'); // the same number, typed another way
    $save([...senior(), ...senior('Lolo Santos', 'QC-999')], 1)->assertSessionHasErrors('sharing');
    $save(senior(id: ''))->assertSessionHasErrors('people.0.id_no');
    $save(senior(kind: 'Student'))->assertSessionHasErrors('people.0.kind');
    expect(stayBalance())->toBe(3000.0)->and(DB::table('senior_pwd_guests')->count())->toBe(0);
});

it('says what is missing when the system has no key to encrypt ID numbers', function (): void {
    config(['atiera.data_key' => '']);
    LoyaltySchema::stay('1', 'g1');
    $this->post('/core1/hotel/frontdesk/1/senior-pwd', ['sharing' => 2, 'people' => senior()])->assertRedirect()->assertSessionHas('danger');
    expect(DB::table('senior_pwd_guests')->count())->toBe(0)->and(stayBalance())->toBe(3000.0);
});

it('gives a restaurant bill the discount by the number of diners', function (): void {
    LoyaltySchema::bill('1', 1000, 'Dine-in');
    $url = '/core2/restaurant/pos/1';
    $this->post("$url/senior-pwd", ['sharing' => 2, 'people' => senior()])->assertSessionHas('success', 'Senior citizen / PWD discount applied: ₱142.86 off the bill.');

    // 500 for the senior: 446.43 without VAT, less 89.29. Service charge 10% of the other 500, and of the 357.14 the senior pays.
    expect(app(PosService::class)->order('1'))->toMatchArray(['covers' => 2, 'benefit_count' => 1, 'benefit_net' => 446.43, 'benefit_vat' => 53.57, 'benefit_discount' => 89.29,
        'service_charge' => 85.71, 'total' => 942.85]);
    $this->get('/core2/restaurant/pos?order=1')->assertInertia(fn (AssertableInertia $page) => $page->where('bill.people.0.kind', 'Senior citizen')->where('bill.people.0.id_no', '•••••••••2345'));

    $this->post("$url/pay", ['method' => 'Cash', 'tendered' => 1000])->assertSessionHas('success', 'ORD-1 paid: ₱942.85 · change ₱57.15.');
    expect(LoyaltySchema::posted('POS sale'))->toBe(['1000' => -942.85, '2170' => 80.35, '2200' => 58.93, '4100' => 892.86, '4800' => -89.29]);
});

it('posts the same sale when the bill goes to the room', function (): void {
    LoyaltySchema::stay('1', 'g1');
    LoyaltySchema::bill('5', 1000, 'Dine-in');
    $this->post('/core2/restaurant/pos/5/senior-pwd', ['sharing' => 2, 'people' => senior()]);
    $this->post('/core2/restaurant/pos/5/room', ['reservation_id' => '1'])->assertSessionHas('success');
    expect(stayBalance())->toBe(3942.85)
        ->and(LoyaltySchema::posted('Folio'))->toBe(['1100' => -942.85, '2170' => 80.35, '2200' => 58.93, '4100' => 892.86, '4800' => -89.29]);

    // The restaurant bill has its discount already: the stay's own discount leaves it alone.
    $this->post('/core1/hotel/frontdesk/1/senior-pwd', ['sharing' => 2, 'people' => senior()]);
    $bill = DB::table('hotel_folio_items')->where('source', 'rest_orders')->value('item_id');
    $this->post("/core1/hotel/frontdesk/1/items/$bill/own-use", ['own_use' => 1])->assertSessionHas('danger');
    expect(stayBalance())->toBe(round(3942.85 - 428.57, 2));
});

it('gives one discount, not two', function (): void {
    $member = LoyaltySchema::member(points: 1000);
    LoyaltySchema::bill('1', 1000, 'Dine-in');
    $url = '/core2/restaurant/pos/1';
    $this->post("$url/discount", ['kind' => 'percent', 'value' => 5, 'reason' => 'Late food'])->assertSessionHas('success');
    $this->post("$url/senior-pwd", ['sharing' => 2, 'people' => senior()])->assertSessionHas('danger', 'This bill already has a discount. A guest gets one or the other: take that discount off first.');
    $this->delete("$url/discount")->assertSessionHas('success', 'The discount is off the bill.');
    $this->post("$url/senior-pwd", ['sharing' => 2, 'people' => senior()])->assertSessionHas('success');
    $this->post("$url/discount", ['kind' => 'percent', 'value' => 5, 'reason' => 'Late food'])->assertSessionHas('danger');
    $this->post("$url/member", ['lookup' => $member['member_no']]);
    $this->post("$url/points-code", ['points' => 100])->assertSessionHas('danger');
    expect(app(LoyaltyPoints::class)->balance($member['member_id']))->toBe(1000);

    $this->post("$url/senior-pwd", ['sharing' => 2, 'people' => []])->assertSessionHas('success', 'The senior citizen / PWD discount is off this bill.');
    expect(app(PosService::class)->order('1'))->toMatchArray(['benefit_count' => 0, 'benefit_vat' => 0, 'total' => 1100]);
});

it('lists the sales to seniors and PWDs for the BIR record', function (): void {
    LoyaltySchema::stay('1', 'g1');
    $this->post('/core1/hotel/frontdesk/1/senior-pwd', ['sharing' => 2, 'people' => senior()]);
    LoyaltySchema::bill('1', 1120);
    $this->post('/core2/restaurant/pos/1/senior-pwd', ['sharing' => 1, 'people' => senior('Ben Cruz', 'PWD-778899', 'PWD')]);
    $report = fn (bool $ids): array => app(SeniorPwdDiscount::class)->report(date('Y-m-d', strtotime('-2 days')), date('Y-m-d'), $ids);
    expect($report(false)['rows'])->toHaveCount(1); // a bill counts when it is paid

    $this->post('/core2/restaurant/pos/1/pay', ['method' => 'Cash', 'tendered' => 800]);
    $now = $report(false);
    expect($now['rows'])->toHaveCount(2)->and($now['net'])->toBe(2339.29)->and($now['vat'])->toBe(280.71)->and($now['discount'])->toBe(467.86)
        ->and($now['rows'][0]['people'][0])->toBe(['kind' => 'PWD', 'full_name' => 'Ben Cruz', 'id_no' => '••••••8899'])
        ->and($report(true)['rows'][0]['people'][0]['id_no'])->toBe('PWD-778899');
});

it('is only for people who can open the front desk or the POS', function (): void {
    LoyaltySchema::stay('1', 'g1');
    LoyaltySchema::bill('1', 1000);
    $this->actingAs(Hr4Schema::user('nobody'));
    $this->post('/core1/hotel/frontdesk/1/senior-pwd', ['sharing' => 1, 'people' => senior()])->assertForbidden();
    $this->post('/core2/restaurant/pos/1/senior-pwd', ['sharing' => 1, 'people' => senior()])->assertForbidden();
    $stay = app(HotelOperations::class)->findReservation('1');
    DB::table('hotel_reservations')->update(['status' => 'Checked out']);
    expect(fn () => app(SeniorPwdDiscount::class)->saveOnStay($stay, senior(), 1, 'clerk'))->toThrow(RuleViolation::class);
});
