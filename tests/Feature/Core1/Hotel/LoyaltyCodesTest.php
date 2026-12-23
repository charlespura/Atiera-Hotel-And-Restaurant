<?php

use App\Core1\Hotel\Folio;
use App\Core1\Hotel\FrontDeskService;
use App\Core1\Hotel\LoyaltyMembers;
use App\Core1\Hotel\LoyaltyPoints;
use App\Core1\Hotel\LoyaltyRules;
use App\Core2\Restaurant\PosService;
use App\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core1\Hotel\LoyaltySchema;
use Tests\Feature\Hr4\Hr4Schema;

/** Using points on a stay and on a restaurant bill: the guest's one-time code, the limits, and taking points off again. */
beforeEach(function (): void {
    $this->withoutVite();
    LoyaltySchema::hotelAndRestaurant();
    $this->actingAs(Hr4Schema::user('clerk', ['loyalty.enroll' => 'all', 'frontdesk.manage' => 'all', 'pos.use' => 'all']));
    $this->mails = [];
    Mail::shouldReceive('html')->andReturnUsing(function (string $html): void {
        $this->mails[] = $html;
    });
});

/** The six digits in the last email the guest got. */
function emailedCode(array $mails): string
{
    preg_match('/code is (\d{6})/', (string) end($mails), $match);

    return $match[1] ?? 'none';
}

function wrongCode(string $right): string
{
    return $right === '111111' ? '222222' : '111111';
}

function pointsOf(array $member): int
{
    return app(LoyaltyPoints::class)->balance($member['member_id']);
}

it('takes points off a stay with the code from the guest, up to half of the bill', function (): void {
    $member = LoyaltySchema::member(points: 5000);
    $stay = LoyaltySchema::stay('1', $member['guest_id'], ['Minibar' => 1000]);
    $url = '/core1/hotel/frontdesk/1/points';
    $this->get('/core1/hotel/frontdesk?id=1')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('view.loyalty.use', ['min' => 100, 'max' => 2000, 'points' => 0, 'amount' => 0])->where('view.loyalty.pending', null));

    $this->post("$url-code", ['points' => 2001])->assertSessionHas('danger', 'Between 100 and 2,000 points can be used on this bill now.');
    $this->post("$url-code", ['points' => 99])->assertSessionHas('danger');
    $this->post($url, ['code' => '123456'])->assertSessionHas('danger'); // no code was sent yet
    $this->post("$url-code", ['points' => 1500])->assertSessionHas('success')->assertSessionMissing('info');
    $code = emailedCode($this->mails);
    expect(DB::table('loyalty_codes')->value('code_hash'))->not->toContain($code)->and((string) end($this->mails))->toContain('1,500 points');

    $this->post($url, ['code' => wrongCode($code)])->assertSessionHas('danger', 'The code is not correct. Ask the guest to read it again.');
    expect(pointsOf($member))->toBe(5000);
    $this->post($url, ['code' => $code])->assertSessionHas('success');
    $this->post($url, ['code' => $code])->assertSessionHas('danger'); // used once only
    expect(pointsOf($member))->toBe(3500)->and(app(Folio::class)->balance('1'))->toBe(2500.0);

    // Half of 4,000 less the 1,500 already used: 500 more. The journal books it as a discount and stays balanced.
    $this->get('/core1/hotel/frontdesk?id=1')->assertInertia(fn (AssertableInertia $page) => $page->where('view.loyalty.use', ['min' => 100, 'max' => 500, 'points' => 1500, 'amount' => 1500]));
    $line = DB::table('hotel_folio_items')->where('source', 'loyalty_codes')->first();
    expect($line->kind)->toBe('Discount')->and($line->requested_by)->toBeNull()
        ->and(round((float) DB::table('fin_journal_lines')->where('entry_id', $line->entry_id)->sum(DB::raw('debit - credit')), 2))->toBe(0.0)
        ->and((float) DB::table('fin_journal_lines')->where('entry_id', $line->entry_id)->where('account_code', '1100')->sum(DB::raw('credit - debit')))->toBe(1500.0);

    // Points are earned on what is left to pay after them.
    app(FrontDeskService::class)->payment($stay, 2500, 'Cash', '', '1000');
    expect(app(FrontDeskService::class)->checkOut($stay, today()->toDateString())['points'])->toBe(25)->and(pointsOf($member))->toBe(3525);
    $this->delete($url)->assertSessionHas('danger'); // the stay is closed
    expect(pointsOf($member))->toBe(3525);
});

it('gives the points back once when they are taken off a stay', function (): void {
    $member = LoyaltySchema::member(points: 1000);
    LoyaltySchema::stay('1', $member['guest_id']);
    $url = '/core1/hotel/frontdesk/1/points';
    $this->post("$url-code", ['points' => 1000]);
    $this->post($url, ['code' => emailedCode($this->mails)]);
    expect(pointsOf($member))->toBe(0)->and(app(Folio::class)->balance('1'))->toBe(2000.0);
    $this->delete($url)->assertSessionHas('success', 'The guest got 1,000 points back.');
    $this->delete($url)->assertSessionHas('danger', 'There are no points on this bill.');
    expect(pointsOf($member))->toBe(1000)->and(app(Folio::class)->balance('1'))->toBe(3000.0);
    // They can be used again, with a new code.
    $this->post("$url-code", ['points' => 500]);
    $this->post($url, ['code' => emailedCode($this->mails)])->assertSessionHas('success');
    expect(pointsOf($member))->toBe(500);
});

it('stops guessing, old codes and too many codes', function (): void {
    $member = LoyaltySchema::member(points: 1000);
    LoyaltySchema::stay('1', $member['guest_id']);
    $url = '/core1/hotel/frontdesk/1/points';

    $this->post("$url-code", ['points' => 200]);
    $code = emailedCode($this->mails);
    foreach (range(1, 5) as $try) {
        $this->post($url, ['code' => wrongCode($code)])->assertSessionHas('danger');
    }
    $this->post($url, ['code' => $code])->assertSessionHas('danger', 'That code no longer works. Send the guest a new one.');

    $this->post("$url-code", ['points' => 200]);
    $first = emailedCode($this->mails);
    $this->post("$url-code", ['points' => 300]);
    $second = emailedCode($this->mails);
    if ($first !== $second) {
        $this->post($url, ['code' => $first])->assertSessionHas('danger');
    }
    $this->travel(11)->minutes();
    $this->post($url, ['code' => $second])->assertSessionHas('danger', 'That code no longer works. Send the guest a new one.');
    $this->post("$url-code", ['points' => 200])->assertSessionHas('success');
    $this->post("$url-code", ['points' => 200])->assertSessionHas('success');
    $this->post("$url-code", ['points' => 200])->assertSessionHas('danger', 'Too many codes were sent to this member. Try again in an hour.');
    expect(pointsOf($member))->toBe(1000);
});

it('takes points off a restaurant bill as its own line and keeps the service charge whole', function (): void {
    $member = LoyaltySchema::member(points: 1000);
    $pos = app(PosService::class);
    LoyaltySchema::bill('1', 1000, 'Dine-in'); // 1,000 + 100 service charge
    $url = '/core2/restaurant/pos/1/points';
    $this->post("$url-code", ['points' => 100])->assertSessionHas('danger', 'Put the loyalty member on the bill first.');
    $this->post('/core2/restaurant/pos/1/member', ['lookup' => $member['member_no']]);
    $this->post("$url-code", ['points' => 501])->assertSessionHas('danger', 'Between 100 and 500 points can be used on this bill now.');
    $this->post("$url-code", ['points' => 400]);
    $this->get('/core2/restaurant/pos?order=1')->assertInertia(fn (AssertableInertia $page) => $page->where('bill.loyalty.pending.points', 400)->where('bill.loyalty.use.max', 500));
    $this->post($url, ['code' => emailedCode($this->mails)])->assertSessionHas('success');
    expect($pos->order('1'))->toMatchArray(['subtotal' => 1000.0, 'discount' => 0.0, 'points_used' => 400, 'points_discount' => 400.0, 'service_charge' => 100.0, 'total' => 700.0]);

    // Nothing that lowers the bill or changes whose points they are, until the points are off.
    $order = $pos->order('1');
    $first = 'Take the loyalty points off the bill first.';
    expect(fn () => $pos->discount($order, 'percent', 5, 'Regular', 'clerk', []))->toThrow(RuleViolation::class, $first)
        ->and(fn () => $pos->voidLine($order, 'line-1', 'Cold', 'clerk', LoyaltySchema::pin()))->toThrow(RuleViolation::class, $first)
        ->and(fn () => $pos->remove($order, 'line-1'))->toThrow(RuleViolation::class, $first)
        ->and(fn () => $pos->attachMember($order, $member['member_no'], 'clerk'))->toThrow(RuleViolation::class, $first)
        ->and(fn () => $pos->detachMember($order))->toThrow(RuleViolation::class, $first);
    $pos->add($order, 'dish-1', 1, ''); // a new dish is fine
    expect((float) $pos->order('1')['total'])->toBe(1800.0);

    $this->post('/core2/restaurant/pos/1/pay', ['method' => 'Cash', 'tendered' => 1800])->assertSessionHas('info', 'The guest earned 16 loyalty points.');
    expect(pointsOf($member))->toBe(616);
    // Dr cash 1,800; Cr food sales and VAT 1,600, service charge and VAT 200.
    $entry = DB::table('fin_journal')->where('source', 'POS sale')->value('entry_id');
    expect(round((float) DB::table('fin_journal_lines')->where('entry_id', $entry)->sum(DB::raw('debit - credit')), 2))->toBe(0.0)
        ->and((float) DB::table('fin_journal_lines')->where('entry_id', $entry)->where('account_code', '4100')->value('credit'))->toBe(1428.57);
});

it('gives the points back when they are taken off, or the order is voided', function (): void {
    $member = LoyaltySchema::member(points: 1000);
    $pos = app(PosService::class);
    foreach (['1', '2'] as $id) {
        LoyaltySchema::bill($id, 1000);
        $this->post("/core2/restaurant/pos/$id/member", ['lookup' => $member['member_no']]);
        $this->post("/core2/restaurant/pos/$id/points-code", ['points' => 300]);
        $this->post("/core2/restaurant/pos/$id/points", ['code' => emailedCode($this->mails)]);
    }
    expect(pointsOf($member))->toBe(400);
    $this->delete('/core2/restaurant/pos/1/points')->assertSessionHas('success');
    $this->delete('/core2/restaurant/pos/1/points')->assertSessionHas('danger');
    expect(pointsOf($member))->toBe(700)->and((float) $pos->order('1')['total'])->toBe(1000.0);

    $pos->voidOrder($pos->order('2'), 'Wrong table', 'clerk', LoyaltySchema::pin());
    expect(pointsOf($member))->toBe(1000)->and($pos->order('2'))->toMatchArray(['status' => 'Void', 'points_used' => 0, 'total' => 1000.0]);
    expect(DB::table('loyalty_points')->where('kind', 'Returned')->count())->toBe(2);
});

it('keeps points between the member and the bill the code was made for', function (): void {
    $ana = LoyaltySchema::member(points: 1000);
    $bea = LoyaltySchema::member('Bea', points: 1000);
    $pos = app(PosService::class);
    LoyaltySchema::bill('1', 1000);
    LoyaltySchema::bill('2', 1000);
    foreach (['1', '2'] as $id) {
        $pos->attachMember($pos->order($id), $ana['member_no'], 'clerk');
    }
    $this->post('/core2/restaurant/pos/1/points-code', ['points' => 300]);
    $code = emailedCode($this->mails);
    $this->post('/core2/restaurant/pos/2/points', ['code' => $code])->assertSessionHas('danger');
    // Swapping the member after Ana's code was sent does not take Bea's points.
    $pos->attachMember($pos->order('1'), $bea['member_no'], 'clerk');
    $this->post('/core2/restaurant/pos/1/points', ['code' => $code])->assertSessionHas('danger');
    expect(pointsOf($ana))->toBe(1000)->and(pointsOf($bea))->toBe(1000);

    // Two bills cannot use the same points: the second finds too few left.
    $pos->attachMember($pos->order('1'), $ana['member_no'], 'clerk');
    LoyaltySchema::bill('3', 2000);
    $pos->attachMember($pos->order('3'), $ana['member_no'], 'clerk');
    $this->post('/core2/restaurant/pos/1/points-code', ['points' => 500]);
    $one = emailedCode($this->mails);
    $this->post('/core2/restaurant/pos/3/points-code', ['points' => 1000]);
    $two = emailedCode($this->mails);
    $this->post('/core2/restaurant/pos/1/points', ['code' => $one])->assertSessionHas('success');
    $this->post('/core2/restaurant/pos/3/points', ['code' => $two])->assertSessionHas('danger', 'Between 100 and 500 points can be used on this bill now.');
    expect(pointsOf($ana))->toBe(500);
});

it('stops using points for a paused member, a paused program, staff themselves and a company stay', function (): void {
    $member = LoyaltySchema::member(points: 1000);
    $stay = LoyaltySchema::stay('1', $member['guest_id']);
    $members = app(LoyaltyMembers::class);
    // Fresh services each time, as each request has: the rules are read once per request.
    $desk = fn (): FrontDeskService => app(FrontDeskService::class);
    $desk()->sendPointsCode($stay, 500, 'clerk');
    $code = emailedCode($this->mails);
    $refused = fn (string $why) => expect(fn () => $desk()->usePoints($stay, $code, 'clerk'))->toThrow(RuleViolation::class, $why);

    $members->setPaused($member['member_id'], true, 'Shared card', 'boss');
    $refused('No points can be used on this bill now.');
    $members->setPaused($member['member_id'], false, '', 'boss');
    app(LoyaltyRules::class)->save(['loyalty_enabled' => '0']);
    $refused('No points can be used on this bill now.');
    app(LoyaltyRules::class)->save(['loyalty_enabled' => '1']);
    DB::table('users')->where('user_id', 'clerk')->update(['email' => $member['email']]);
    $refused('Staff cannot change their own membership or points.');
    DB::table('users')->where('user_id', 'clerk')->update(['email' => 'clerk@example.com']);

    // A point worth half a peso: half of 3,000 is 3,000 points, and the guest has 1,000 of them.
    app(LoyaltyRules::class)->save(['loyalty_point_value' => '0.5']);
    expect($desk()->stayPoints($stay, app(LoyaltyPoints::class)->member($member['member_id'])))->toMatchArray(['min' => 100, 'max' => 1000]);

    // The company takes the whole balance: nothing is left for the guest to pay, so nothing for points to pay.
    LoyaltySchema::folio('1', 'City ledger', -3000, 'fin_invoices', 'inv-1');
    $refused('No points can be used on this bill now.');
    expect(pointsOf($member))->toBe(1000);
});

it('shows the code on screen in local development and says so when the email fails', function (): void {
    $member = LoyaltySchema::member(points: 1000);
    $stay = LoyaltySchema::stay('1', $member['guest_id']);
    $this->app['env'] = 'local';
    expect(app(FrontDeskService::class)->sendPointsCode($stay, 500, 'clerk'))->toMatch('/^\d{6}$/')->and($this->mails)->toHaveCount(1); // the welcome email only
    $this->app['env'] = 'testing';
    Mail::swap(new class
    {
        public function html(): void
        {
            throw new RuntimeException('SMTP is down');
        }
    });
    $this->post('/core1/hotel/frontdesk/1/points-code', ['points' => 500])->assertSessionHas('danger', 'The code could not be emailed. Try again in a moment.');
    $this->get('/core1/hotel/frontdesk?id=1')->assertInertia(fn (AssertableInertia $page) => $page->where('view.loyalty.pending', null));
});
