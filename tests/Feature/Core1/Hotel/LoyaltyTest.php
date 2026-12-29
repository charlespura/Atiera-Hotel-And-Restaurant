<?php

use App\Core1\Hotel\Folio;
use App\Core1\Hotel\FrontDeskService;
use App\Core1\Hotel\HotelOperations;
use App\Core1\Hotel\LoyaltyMembers;
use App\Core1\Hotel\LoyaltyPoints;
use App\Core1\Hotel\LoyaltyRules;
use App\Core2\Restaurant\PosService;
use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Shared\Notifications\NotificationRoutes;
use App\Support\Mail\SendGuestEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core1\Hotel\LoyaltySchema;
use Tests\Feature\Hr4\Hr4Schema;

/** Loyalty: members, earning points on stays and restaurant bills, and the changes a manager approves. */
beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    LoyaltySchema::hotelAndRestaurant();
    $this->clerk = Hr4Schema::user('clerk', ['loyalty.enroll' => 'all', 'frontdesk.manage' => 'all', 'pos.use' => 'all']);
    DB::table('users')->where('user_id', 'clerk')->update(['email' => 'clerk@example.com']);
});

function balanceOf(array $member): int
{
    return app(LoyaltyPoints::class)->balance($member['member_id']);
}

it('shows the pages by permission', function (): void {
    $member = LoyaltySchema::member(points: 250);
    $this->get('/core1/hotel/loyalty')->assertRedirect('/index.php');
    $this->get('/core1/hotel/loyalty.php?tab=enroll')->assertStatus(308)->assertRedirect('/core1/hotel/loyalty?tab=enroll');
    $this->actingAs(Hr4Schema::user('nobody'))->get('/core1/hotel/loyalty')->assertForbidden();

    $this->actingAs($this->clerk)->get('/core1/hotel/loyalty')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('core1/hotel/loyalty')->where('tab', 'members')->where('canEnroll', true)->where('canManage', false)
        ->where('data.members.rows.0.member_no', $member['member_no'])->where('data.members.rows.0.balance', 250)->where('data.counts.owed', 250));
    // The rules are for managers: the front desk gets the member list instead, and cannot save or pause.
    $this->get('/core1/hotel/loyalty?tab=rules')->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'members'));
    $this->post('/core1/hotel/loyalty/rules', [])->assertForbidden();
    $this->post("/core1/hotel/loyalty/{$member['member_id']}/status", ['paused' => true, 'note' => 'x'])->assertForbidden();
    $this->get('/core1/hotel/loyalty?id='.$member['member_id'])->assertInertia(fn (AssertableInertia $page) => $page
        ->where('member.guest_name', 'Ana Reyes')->where('member.balance', 250)->where('member.level', 'Member')->has('member.history', 1));

    $manager = DB::table('users')->where('user_id', 'boss')->value('user_id');
    $this->actingAs(User::findOrFail($manager))->get('/core1/hotel/loyalty?tab=rules')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'rules')->where('data.rules.loyalty_pesos_per_point', 100));
    $this->post('/core1/hotel/loyalty', ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'x@example.com', 'consent' => true])->assertForbidden();
});

it('enrolls a guest once, with their agreement', function (): void {
    DB::table('hotel_guests')->insert([
        ['guest_id' => 'g1', 'first_name' => 'Ben', 'last_name' => 'Cruz', 'email' => 'ben@example.com', 'blacklisted' => 0],
        ['guest_id' => 'g2', 'first_name' => 'Bad', 'last_name' => 'Guest', 'email' => 'bad@example.com', 'blacklisted' => 1],
    ]);
    $form = ['guest_id' => 'g1', 'email' => 'someone.else@example.com', 'birth_month' => 2, 'birth_day' => 29];
    $this->actingAs($this->clerk);
    $this->post('/core1/hotel/loyalty', $form)->assertSessionHasErrors('consent');
    $this->post('/core1/hotel/loyalty', $form + ['consent' => true])->assertSessionHas('success');

    // The profile's own email is kept, not the one typed in: the code for using points goes there.
    $member = (array) DB::table('loyalty_members')->first();
    expect($member['email'])->toBe('ben@example.com')->and($member['member_no'])->toBe('LM-'.date('Y').'-0001')
        ->and($member['guest_id'])->toBe('g1')->and($member['birth_day'])->toBe(29);

    $members = app(LoyaltyMembers::class);
    $again = fn (array $data) => fn () => $members->enroll($data, 'clerk');
    expect($again(['guest_id' => 'g1']))->toThrow(RuleViolation::class, 'already a member')
        ->and($again(['first_name' => 'Ben', 'last_name' => 'C', 'email' => 'BEN@example.com']))->toThrow(RuleViolation::class, 'already a member')
        ->and($again(['guest_id' => 'g2']))->toThrow(RuleViolation::class, 'blacklist')
        ->and($again(['first_name' => 'No', 'last_name' => 'Email', 'email' => 'nope']))->toThrow(RuleViolation::class, 'valid email')
        ->and($again(['first_name' => 'My', 'last_name' => 'Self', 'email' => 'clerk@example.com']))->toThrow(RuleViolation::class, 'enroll yourself')
        ->and($again(['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.com', 'birth_month' => 2, 'birth_day' => 30]))->toThrow(RuleViolation::class, 'birthday');
    expect(DB::table('loyalty_members')->count())->toBe(1);
});

it('gives points at check-out for what the guest paid, once', function (): void {
    $member = LoyaltySchema::member();
    // 3,000 room + 1,100 restaurant (100 of it service charge) + 550 minibar − 500 discount − 1,000 to a company.
    $stay = LoyaltySchema::stay('1', $member['guest_id'], ['Minibar' => 550, 'Discount' => -500, 'City ledger' => -1000]);
    DB::table('rest_orders')->insert(['order_id' => 'room-bill', 'order_no' => 'ORD-R', 'outlet_id' => 'out-1', 'order_type' => 'Room service', 'service_charge' => 100, 'total' => 1100, 'status' => 'Charged to room']);
    LoyaltySchema::folio('1', 'Restaurant', 1100, 'rest_orders', 'room-bill');
    $desk = app(FrontDeskService::class);

    expect($desk->checkOut($stay, today()->toDateString()))->toMatchArray(['balance' => 3150.0]);
    expect(balanceOf($member))->toBe(0);
    LoyaltySchema::folio('1', 'Payment', -3150, 'manual', 'pay-1');
    $out = $desk->checkOut($stay, today()->toDateString());

    // 3,150 paid − 100 service charge = 3,050 pesos → 30 points; the part of a point is dropped.
    expect($out['points'])->toBe(30)->and(balanceOf($member))->toBe(30)
        ->and((float) DB::table('loyalty_points')->value('amount'))->toBe(3050.0);

    // The second click carries the stay as the page loaded it: refused, and no second row.
    expect(fn () => $desk->checkOut($stay, today()->toDateString()))->toThrow(RuleViolation::class, 'not in house');
    app(LoyaltyPoints::class)->earnStay($stay);
    expect(balanceOf($member))->toBe(30);
});

it('changes nothing for a guest who is not a member, a paused member or a paused program', function (): void {
    DB::table('hotel_guests')->insert(['guest_id' => 'g9', 'first_name' => 'Walk', 'last_name' => 'In']);
    $member = LoyaltySchema::member();
    $earn = fn (array $stay): int => app(LoyaltyPoints::class)->earnStay($stay); // a new request each time: the rules are read once per request
    $stay = fn (string $id, string $guest): array => LoyaltySchema::stay($id, $guest, ['Payment' => -3000]);

    expect(app(FrontDeskService::class)->checkOut($stay('1', 'g9'), today()->toDateString())['points'])->toBe(0);
    app(LoyaltyMembers::class)->setPaused($member['member_id'], true, 'Shared card', 'boss');
    expect($earn($stay('2', $member['guest_id'])))->toBe(0);
    app(LoyaltyMembers::class)->setPaused($member['member_id'], false, '', 'boss');
    app(LoyaltyRules::class)->save(['loyalty_enabled' => '0']);
    expect($earn($stay('3', $member['guest_id'])))->toBe(0)
        ->and(fn () => LoyaltySchema::member('Late'))->toThrow(RuleViolation::class, 'paused');
    app(LoyaltyRules::class)->save(['loyalty_enabled' => '1']);
    expect($earn($stay('4', $member['guest_id'])))->toBe(30)->and(DB::table('loyalty_points')->count())->toBe(1);
});

it('gives points when a restaurant bill is paid, but not twice for a bill charged to a room', function (): void {
    $member = LoyaltySchema::member();
    $pos = app(PosService::class);
    $this->actingAs($this->clerk);

    $bill = LoyaltySchema::bill('1', 1000, 'Dine-in');
    $this->post('/core2/restaurant/pos/1/member', ['lookup' => 'LM-0000-0000'])->assertSessionHas('danger');
    $this->post('/core2/restaurant/pos/1/member', ['lookup' => '+63 917 123 4567'])->assertSessionHas('success');
    $this->get('/core2/restaurant/pos?order=1')->assertInertia(fn (AssertableInertia $page) => $page->where('bill.loyalty.member.member_no', $member['member_no'])
        ->where('bill.loyalty.member.masked_email', 'an***@example.com')->missing('bill.loyalty.member.email'));
    // 1,000 food + 100 service charge: the service charge belongs to the staff and earns nothing.
    $this->post('/core2/restaurant/pos/1/pay', ['method' => 'Cash', 'tendered' => 1100])->assertSessionHas('info', 'The guest earned 10 loyalty points.');
    expect(balanceOf($member))->toBe(10);
    expect(fn () => $pos->close($bill, 'pay', ['method' => 'Cash', 'tendered' => 1100]))->toThrow(RuleViolation::class, 'already closed');
    expect(balanceOf($member))->toBe(10);

    $stay = LoyaltySchema::stay('7', $member['guest_id']);
    LoyaltySchema::bill('2', 1000);
    $pos->attachMember($pos->order('2'), $member['email'], 'clerk');
    $pos->close($pos->order('2'), 'room', ['reservation_id' => '7']);
    expect(balanceOf($member))->toBe(10); // the meal waits for check-out
    app(FrontDeskService::class)->payment($stay, 4000, 'Cash', '', '1000');
    expect(app(FrontDeskService::class)->checkOut($stay, today()->toDateString())['points'])->toBe(40)->and(balanceOf($member))->toBe(50);
});

it('finds a member at the restaurant only by an exact number, email or phone', function (): void {
    $ana = LoyaltySchema::member();
    LoyaltySchema::member('Bea', phone: '(0917) 123-4567');
    LoyaltySchema::member('Cora', phone: '0998 765 4321');
    $find = fn (string $value) => app(LoyaltyMembers::class)->lookup($value)['first_name'];

    expect($find(strtolower($ana['member_no'])))->toBe('Ana')->and($find(' ANA@example.com '))->toBe('Ana')->and($find('09987654321'))->toBe('Cora');
    expect(fn () => $find('Ana'))->toThrow(RuleViolation::class, 'No loyalty member')
        ->and(fn () => $find('4321'))->toThrow(RuleViolation::class, 'No loyalty member')
        ->and(fn () => $find('09171234567'))->toThrow(RuleViolation::class, 'More than one member');

    // Staff cannot put themselves on a bill.
    DB::table('users')->where('user_id', 'clerk')->update(['email' => 'ana@example.com']);
    $bill = LoyaltySchema::bill('1', 500);
    expect(fn () => app(PosService::class)->attachMember($bill, $ana['member_no'], 'clerk'))->toThrow(RuleViolation::class, 'their own membership');
});

it('gives Silver and Gold members extra points', function (): void {
    $member = LoyaltySchema::member();
    $points = app(LoyaltyPoints::class);
    LoyaltySchema::give($member, 1, 60000, now()->subMonths(13)->format('Y-m-d H:i:s')); // too long ago to count
    expect($points->level($member['member_id']))->toBe('Member');
    LoyaltySchema::give($member, 1, 50000);
    expect($points->level($member['member_id']))->toBe('Silver');
    $before = balanceOf($member);
    $points->earnBill(['order_id' => 'a', 'order_no' => 'ORD-A', 'member_id' => $member['member_id'], 'total' => 1000, 'service_charge' => 0]);
    expect(balanceOf($member) - $before)->toBe(12); // 10 + 25% = 12.5, the half is dropped
    LoyaltySchema::give($member, 1, 100000);
    $before = balanceOf($member);
    $points->earnBill(['order_id' => 'b', 'order_no' => 'ORD-B', 'member_id' => $member['member_id'], 'total' => 1000, 'service_charge' => 0]);
    expect(balanceOf($member) - $before)->toBe(15)
        ->and(DB::table('loyalty_points')->where('source_id', 'b')->value('description'))->toBe('Bill ORD-B · Gold +50%');
});

it('changes points by hand only with a different manager and a reason, once per form', function (): void {
    $member = LoyaltySchema::member(points: 100);
    $members = app(LoyaltyMembers::class);
    $this->actingAs($this->clerk);
    $form = ['points' => 50, 'reason' => 'Missed stay', 'form_key' => '11111111-1111-4111-8111-111111111111'];
    $url = "/core1/hotel/loyalty/{$member['member_id']}/points";
    $this->post($url, $form)->assertSessionHasErrors('manager_pin');
    $this->post($url, $form + ['manager_username' => 'clerk', 'manager_pin' => '246810'])->assertSessionHas('danger');
    expect(balanceOf($member))->toBe(100);
    $approved = $form + ['manager_username' => 'boss', 'manager_pin' => '246810'];
    $this->post($url, $approved)->assertSessionHas('success');
    $this->post($url, $approved);
    expect(balanceOf($member))->toBe(150)
        ->and((array) DB::table('loyalty_points')->where('kind', 'Adjusted')->first())->toMatchArray(['requested_by' => 'clerk', 'approved_by' => 'boss', 'description' => 'Missed stay']);
    $this->assertDatabaseHas('user_audit_logs', ['action' => 'core1.loyalty.adjust']);

    expect(fn () => $members->adjust($member['member_id'], -151, 'Too many', LoyaltySchema::pin(), 'clerk', 'k2'))->toThrow(RuleViolation::class, 'only 150 points')
        ->and(fn () => $members->adjust($member['member_id'], 10, ' ', LoyaltySchema::pin(), 'clerk', 'k3'))->toThrow(RuleViolation::class, 'the reason');
    DB::table('users')->where('user_id', 'boss')->update(['email' => $member['email']]);
    expect(fn () => $members->adjust($member['member_id'], 10, 'For me', LoyaltySchema::pin(), 'clerk', 'k4'))->toThrow(RuleViolation::class, 'their own membership');
    expect(balanceOf($member))->toBe(150);
});

it('changes the membership email only with a manager, because the code is sent there', function (): void {
    $member = LoyaltySchema::member();
    LoyaltySchema::member('Bea', phone: '');
    $members = app(LoyaltyMembers::class);
    $this->actingAs($this->clerk);
    expect(fn () => $members->changeEmail($member['member_id'], 'new@example.com', [], 'clerk'))->toThrow(RuleViolation::class, 'PIN')
        ->and(fn () => $members->changeEmail($member['member_id'], 'bea@example.com', LoyaltySchema::pin(), 'clerk'))->toThrow(RuleViolation::class, 'already a member')
        ->and(fn () => $members->changeEmail($member['member_id'], 'clerk@example.com', LoyaltySchema::pin(), 'clerk'))->toThrow(RuleViolation::class, 'their own membership');
    $members->changeEmail($member['member_id'], 'New@Example.com', LoyaltySchema::pin(), 'clerk');
    expect($members->find($member['member_id'])['email'])->toBe('new@example.com');
});

it('saves the rules within their limits', function (): void {
    $members = app(LoyaltyMembers::class);
    $rules = app(LoyaltyRules::class);
    $now = ['loyalty_enabled' => true] + array_map(fn (array $rule) => $rule['default'], LoyaltyRules::FIELDS);
    expect($members->saveRules($now))->toBeFalse()
        ->and($members->saveRules(['loyalty_pesos_per_point' => 50, 'loyalty_enabled' => false] + $now))->toBeTrue()
        ->and($rules->pointsFor(1049, 'Member'))->toBe(20)->and($rules->enabled())->toBeFalse();
    foreach ([['loyalty_pesos_per_point' => 0], ['loyalty_max_bill_percent' => 100], ['loyalty_min_redeem' => 1.5], ['loyalty_point_value' => 'x'], ['loyalty_gold_spend' => 100]] as $wrong) {
        expect(fn () => $members->saveRules($wrong + $now))->toThrow(RuleViolation::class);
    }
    $this->assertDatabaseHas('user_audit_logs', ['action' => 'core1.loyalty.rules']);
});

it('shows the membership on the stay and the guest profile', function (): void {
    $member = LoyaltySchema::member(points: 120);
    LoyaltySchema::stay('1', $member['guest_id']);
    DB::table('hotel_guests')->insert(['guest_id' => 'g9', 'first_name' => 'Walk', 'last_name' => 'In']);
    LoyaltySchema::stay('2', 'g9');
    $this->actingAs($this->clerk);
    $this->get('/core1/hotel/frontdesk?id=1')->assertInertia(fn (AssertableInertia $page) => $page->where('view.loyalty.member.balance', 120)->where('view.loyalty.enroll', null));
    $this->get('/core1/hotel/frontdesk?id=2')->assertInertia(fn (AssertableInertia $page) => $page->where('view.loyalty.member', null)
        ->where('view.loyalty.enroll', '/core1/hotel/loyalty?tab=enroll&guest=g9'));
    expect(app(Folio::class)->balance('1'))->toBe(3000.0)->and(app(HotelOperations::class)->findReservation('1')['guest_name'])->toBe('Ana Reyes');
});

it('emails a new member and an old address from the queue, and names who to call when that fails', function (): void {
    Queue::fake([SendGuestEmail::class]);
    $member = LoyaltySchema::member();
    app(LoyaltyMembers::class)->changeEmail($member['member_id'], 'new@example.com', LoyaltySchema::pin(), 'clerk');
    [$welcome, $changed] = Queue::pushed(SendGuestEmail::class)->all();
    expect([$welcome->to, $welcome->subject])->toBe(['ana@example.com', 'Welcome to ATIERA Loyalty'])->and($welcome->html)->toContain($member['member_no'], 'Hi Ana', '· Loyalty</p>')
        ->and([$changed->to, $changed->subject])->toBe(['ana@example.com', 'Your ATIERA Loyalty email was changed'])
        ->and([$welcome->ifNotSent->permission, $welcome->ifNotSent->source, $welcome->ifNotSent->sourceId])->toBe(['loyalty.enroll', 'loyalty_members', $member['member_id']]);

    $changed->failed(new RuntimeException('Mail server is down'));
    $note = (array) DB::table('notifications')->where('title', 'Loyalty email not sent: '.$member['member_no'])->first();
    expect($note['message'])->toContain('Ana Reyes', 'old address, ana@example.com')
        ->and(app(NotificationRoutes::class)->link($this->clerk, $note))->toBe('/core1/hotel/loyalty.php');
});
