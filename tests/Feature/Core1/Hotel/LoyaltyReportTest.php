<?php

use App\Core1\Hotel\LoyaltyBirthdays;
use App\Core1\Hotel\LoyaltyMembers;
use App\Core1\Hotel\LoyaltyPoints;
use App\Core1\Hotel\LoyaltyRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core1\Hotel\LoyaltySchema;
use Tests\Feature\Hr4\Hr4Schema;

/** Birthday points, the extra points of Silver and Gold, and the Reports tab. */
beforeEach(function (): void {
    $this->withoutVite();
    LoyaltySchema::hotelAndRestaurant();
    $this->clerk = Hr4Schema::user('clerk', ['loyalty.enroll' => 'all']);
    $this->actingAs($this->clerk);
    $this->mails = [];
    Mail::shouldReceive('html')->andReturnUsing(function (string $html): void {
        $this->mails[] = $html;
    });
});

/** @return list<string> the member numbers that got birthday points on this day */
function birthdayPoints(string $day): array
{
    test()->travelTo("$day 09:00:00");

    return array_column(app(LoyaltyBirthdays::class)->give(), 'member_no');
}

it('gives birthday points once a year to members who still come here', function (): void {
    $this->travelTo('2026-04-01 10:00:00');
    $members = app(LoyaltyMembers::class);
    $born = function (string $name, int $month, int $day, int $points = 10) use ($members): array {
        $member = LoyaltySchema::member($name, points: $points);
        $members->setBirthday($member['member_id'], $month, $day);

        return $member;
    };
    $ana = $born('Ana', 5, 6);
    $born('Bea', 5, 6, points: 0); // never earned points
    $paused = $born('Cy', 5, 6);
    $members->setPaused($paused['member_id'], true, 'Shared', 'boss');
    $leap = $born('Dee', 2, 29);
    $this->mails = [];

    expect(birthdayPoints('2026-05-05'))->toBe([])->and(birthdayPoints('2026-05-06'))->toBe([$ana['member_no']])->and(birthdayPoints('2026-05-07'))->toBe([]);
    expect(app(LoyaltyPoints::class)->balance($ana['member_id']))->toBe(110)->and($this->mails)->toHaveCount(1)->and($this->mails[0])->toContain('100 loyalty points');
    // The expiry clock did not restart, and the bonus is not spending that counts for a level.
    expect(DB::table('loyalty_members')->where('member_id', $ana['member_id'])->value('last_activity_at'))->toStartWith('2026-04-01')
        ->and(app(LoyaltyPoints::class)->spent($ana['member_id']))->toBe(0.0);

    // February 29 is celebrated on the 28th in other years, and a run some days late still counts for that year.
    expect(birthdayPoints('2027-02-27'))->toBe([])->and(birthdayPoints('2027-03-03'))->toBe([$leap['member_no']])->and(birthdayPoints('2027-03-04'))->toBe([]);
    expect(birthdayPoints('2028-02-28'))->toBe([]); // no points earned for over 12 months
});

it('looks back over the new year, skips new members and can be turned off', function (): void {
    $this->travelTo('2026-12-01 10:00:00');
    $eve = LoyaltySchema::member('Eve', points: 10);
    app(LoyaltyMembers::class)->setBirthday($eve['member_id'], 12, 31);
    expect(birthdayPoints('2027-01-02'))->toBe([$eve['member_no']])->and(DB::table('loyalty_points')->where('kind', 'Bonus')->value('source_id'))->toBe($eve['member_id'].':2026');
    $fay = LoyaltySchema::member('Fay', points: 10);
    app(LoyaltyMembers::class)->setBirthday($fay['member_id'], 1, 1); // joined the day after this birthday
    expect(birthdayPoints('2027-01-03'))->toBe([]);
    app(LoyaltyRules::class)->save(['loyalty_birthday_points' => '0']);
    expect(birthdayPoints('2027-12-31'))->toBe([]);
});

it('reports points given, used and owed per month, staff who add members, and changes by hand', function (): void {
    $this->travelTo('2026-12-15 10:00:00');
    $ana = LoyaltySchema::member(points: 0);
    $row = fn (string $kind, int $points, float $pesos, string $day, string $id): bool => DB::table('loyalty_points')->insert(['member_id' => $ana['member_id'], 'kind' => $kind, 'points' => $points,
        'amount' => $pesos, 'source' => 'test', 'source_id' => $id, 'description' => $kind.' '.$id, 'requested_by' => $kind === 'Adjusted' ? 'clerk' : null, 'approved_by' => $kind === 'Adjusted' ? 'boss' : null, 'created_at' => "$day 12:00:00"]);
    $row('Earned', 1000, 100000, '2025-06-01', 'a'); // before the period
    $row('Earned', 500, 50000, '2026-10-31', 'b');
    $row('Used', -300, 300, '2026-10-31', 'c');
    $row('Returned', 100, 100, '2026-12-01', 'd');
    $row('Bonus', 100, 0, '2026-12-02', 'e');
    $row('Adjusted', -50, 0, '2026-12-03', 'f');
    $row('Adjusted', 20, 0, '2026-12-04', 'g');
    $row('Expired', -200, 0, '2026-12-15', 'h');
    foreach (['1' => 'Paid', '2' => 'Charged to room', '3' => 'Void', '4' => 'Open'] as $id => $status) {
        LoyaltySchema::bill((string) $id, 1000);
        DB::table('rest_orders')->where('order_id', (string) $id)->update(['status' => $status, 'member_id' => $ana['member_id'], 'member_added_by' => 'clerk', 'closed_at' => $status === 'Open' ? null : '2026-12-10 12:00:00']);
    }

    $url = '/core1/hotel/loyalty?tab=reports';
    $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'members')); // front desk staff see no reports
    $this->actingAs(Hr4Schema::user('head', ['loyalty.manage' => 'all']));
    $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'reports')->where('data.from', '2026-01-01')->where('data.to', '2026-12-15')
        ->where('data.totals', ['given' => 620, 'used' => 200, 'pesos' => 200, 'expired' => 200, 'owed' => 1170, 'owed_worth' => 1170, 'joined' => 1])
        ->has('data.months', 12)
        ->where('data.months.0', ['month' => '2026-12-01', 'given' => 120, 'used' => -100, 'pesos' => -100, 'removed' => 50, 'expired' => 200, 'owed' => 1170])
        ->where('data.months.2', ['month' => '2026-10-01', 'given' => 500, 'used' => 300, 'pesos' => 300, 'removed' => 0, 'expired' => 0, 'owed' => 1200])
        ->where('data.months.11.owed', 1000)
        ->has('data.staff', 1)->where('data.staff.0.bills', 2)->where('data.staff.0.member_no', $ana['member_no'])
        ->has('data.changes', 2)->where('data.changes.0.points', 20)->where('data.changes.1.points', -50));

    // Chosen days; wrong dates and dates in the future fall back to sensible ones.
    $this->get("$url&from=2026-12-01&to=2026-12-02")->assertInertia(fn (AssertableInertia $page) => $page->has('data.months', 1)->where('data.totals.given', 100)->has('data.changes', 0));
    $this->get("$url&from=2026-02-31&to=2099-01-01")->assertInertia(fn (AssertableInertia $page) => $page->where('data.from', '2026-01-01')->where('data.to', '2026-12-15'));
    $this->get("$url&from=1990-01-01")->assertInertia(fn (AssertableInertia $page) => $page->where('data.from', '2021-12-15'));
    $this->get("$url&from=2026-12-20&to=2026-12-10")->assertInertia(fn (AssertableInertia $page) => $page->where('data.from', '2026-12-10')->has('data.months', 1));
});
