<?php

use App\Core1\Hotel\LoyaltyExpiry;
use App\Core1\Hotel\LoyaltyMembers;
use App\Core1\Hotel\LoyaltyPoints;
use App\Core1\Hotel\LoyaltyRules;
use App\System\CronJobs;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core1\Hotel\LoyaltySchema;
use Tests\Feature\Hr4\Hr4Schema;

/** Points that expire after 12 months without activity, always 30 days or more after the guest was emailed. */
beforeEach(function (): void {
    $this->withoutVite();
    $this->root = sys_get_temp_dir().'/atiera-data-'.bin2hex(random_bytes(4));
    config(['atiera.data_root' => $this->root]);
    LoyaltySchema::hotelAndRestaurant();
    $this->actingAs(Hr4Schema::user('clerk', ['loyalty.enroll' => 'all']));
    $this->mails = [];
    $this->mailWorks = true;
    Mail::shouldReceive('html')->andReturnUsing(function (string $html): void {
        if (! $this->mailWorks) {
            throw new RuntimeException('SMTP is down');
        }
        $this->mails[] = $html;
    });
    $this->travelTo('2026-01-31 10:00:00');
    $this->member = LoyaltySchema::member(points: 500); // 12 months later: 2027-01-31
    $this->mails = [];
});

afterEach(fn () => File::deleteDirectory($this->root));

/** Run the morning job on this day; services are made fresh, as each run has. */
function loyaltyMorning(string $day): string
{
    test()->travelTo("$day 09:00:00");
    app(Kernel::class)->setArtisan(null);
    test()->artisan('loyalty:daily')->assertSuccessful();

    return (string) CronJobs::all()['loyalty_daily']['message'];
}

function pointsLeft(): int
{
    return app(LoyaltyPoints::class)->balance(test()->member['member_id']);
}

it('emails the guest 30 days before and takes the points off the day after the last day', function (): void {
    expect(loyaltyMorning('2026-12-31'))->toBe('0 member(s) to warn, 0 member(s) with expired points, 0 birthday(s).')->and($this->mails)->toBe([]);
    expect(loyaltyMorning('2027-01-01'))->toBe('1 member(s) to warn, 0 member(s) with expired points, 0 birthday(s).');
    expect($this->mails)->toHaveCount(1)->and($this->mails[0])->toContain('500 points, worth ₱500.00')->toContain('by January 31, 2027');
    loyaltyMorning('2027-01-02');
    expect($this->mails)->toHaveCount(1); // told once
    loyaltyMorning('2027-01-31');
    expect(pointsLeft())->toBe(500); // still good on the last day
    expect(loyaltyMorning('2027-02-01'))->toBe('0 member(s) to warn, 1 member(s) with expired points, 0 birthday(s).')->and(pointsLeft())->toBe(0);
    $row = DB::table('loyalty_points')->where('kind', 'Expired')->first();
    expect((int) $row->points)->toBe(-500)->and($row->description)->toBe('No points earned or used for 12 months');
    loyaltyMorning('2027-02-02');
    expect(DB::table('loyalty_points')->where('kind', 'Expired')->count())->toBe(1);
});

it('starts the clock again when the guest earns or uses points', function (): void {
    loyaltyMorning('2027-01-01');
    $this->travelTo('2027-01-20 12:00:00');
    DB::transaction(fn () => app(LoyaltyPoints::class)->add($this->member, 'Used', -100, 100, 'test', 'x', 'Used'));
    loyaltyMorning('2027-02-15');
    expect(pointsLeft())->toBe(400)->and($this->mails)->toHaveCount(1);
    loyaltyMorning('2027-12-21');
    expect($this->mails)->toHaveCount(2)->and($this->mails[1])->toContain('January 20, 2028');
});

it('gives the full warning time when the job was off or the email failed', function (): void {
    $this->mailWorks = false;
    loyaltyMorning('2027-05-01');
    expect(pointsLeft())->toBe(500)->and(DB::table('loyalty_members')->value('expiry_warned_at'))->toBeNull();
    $this->mailWorks = true;
    loyaltyMorning('2027-05-02');
    expect($this->mails[0])->toContain('by June 1, 2027');
    loyaltyMorning('2027-06-01');
    expect(pointsLeft())->toBe(500);
    loyaltyMorning('2027-06-02');
    expect(pointsLeft())->toBe(0);
});

it('takes nothing while the program or the membership is paused, and warns again after', function (): void {
    loyaltyMorning('2027-01-01');
    $members = fn (): LoyaltyMembers => app(LoyaltyMembers::class);
    $rules = fn (array $changed): bool => $members()->saveRules($changed + app(LoyaltyRules::class)->all());
    $rules(['loyalty_enabled' => false]);
    loyaltyMorning('2027-03-01');
    expect(pointsLeft())->toBe(500);
    $rules(['loyalty_enabled' => true]);
    loyaltyMorning('2027-03-02');
    expect(pointsLeft())->toBe(500)->and($this->mails)->toHaveCount(2)->and($this->mails[1])->toContain('April 1, 2027');

    $members()->setPaused($this->member['member_id'], true, 'Card shared', 'boss');
    loyaltyMorning('2027-05-01');
    $members()->setPaused($this->member['member_id'], false, '', 'boss');
    loyaltyMorning('2027-05-02');
    expect(pointsLeft())->toBe(500)->and($this->mails)->toHaveCount(3);

    $rules(['loyalty_expiry_months' => 0]);
    loyaltyMorning('2028-05-02');
    expect(pointsLeft())->toBe(500)->and($this->mails)->toHaveCount(3);
});

it('follows a change of the rules, with a new warning first', function (): void {
    $rules = app(LoyaltyRules::class)->all();
    app(LoyaltyMembers::class)->saveRules(['loyalty_expiry_months' => 3] + $rules);
    loyaltyMorning('2026-08-01'); // long past the new three months
    expect(pointsLeft())->toBe(500)->and($this->mails[0])->toContain('August 31, 2026');
    app(LoyaltyMembers::class)->saveRules(['loyalty_expiry_months' => 3, 'loyalty_expiry_warning_days' => 0] + $rules);
    loyaltyMorning('2026-08-02'); // no warning wanted: the points are past their day
    expect(pointsLeft())->toBe(0);
});

it('changes nothing in a dry run and forgets old codes that were never used', function (): void {
    foreach (['old' => '2026-11-01', 'used' => '2026-11-01', 'new' => '2027-01-20'] as $id => $day) {
        DB::table('loyalty_codes')->insert(['code_id' => $id, 'member_id' => $this->member['member_id'], 'source' => 'rest_orders', 'source_id' => $id, 'points' => 100,
            'code_hash' => 'x', 'expires_at' => $day, 'created_at' => "$day 10:00:00", 'used_at' => $id === 'used' ? $day : null]);
    }
    $this->travelTo('2027-02-01 09:00:00');
    $this->artisan('loyalty:daily --dry-run')->expectsOutputToContain('500 points until 2027-03-03')->assertSuccessful();
    expect($this->mails)->toBe([])->and(DB::table('loyalty_members')->value('expiry_warned_at'))->toBeNull()->and(DB::table('loyalty_codes')->count())->toBe(3);
    loyaltyMorning('2027-02-01');
    expect(DB::table('loyalty_codes')->orderBy('code_id')->pluck('code_id')->all())->toBe(['new', 'used']);
});

it('shows staff the last day of the points', function (): void {
    $this->travelTo('2026-03-01 10:00:00');
    $this->get('/core1/hotel/loyalty?id='.$this->member['member_id'])->assertInertia(fn (AssertableInertia $page) => $page->where('member.use_by', '2027-01-31'));
    expect(app(LoyaltyExpiry::class)->lastDay($this->member, 0))->toBeNull();
});
