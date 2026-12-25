<?php

use App\Core1\Hotel\LoyaltyMembers;
use App\Core1\Hotel\LoyaltyRules;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Booking\BookingSchema;
use Tests\Feature\Booking\ReadsGuestPages;
use Tests\Feature\Core1\Hotel\LoyaltySchema;

uses(ReadsGuestPages::class);

/** The loyalty part of the guest's website account: joining, the points and their history. */
beforeEach(function (): void {
    $this->withoutVite();
    $this->withoutMiddleware(PreventRequestForgery::class);
    config(['mail.default' => 'array']);
    BookingSchema::base();
    BookingSchema::qr();
    BookingSchema::accounts();
    DB::unprepared("
            ALTER TABLE hotel_guests ADD COLUMN created_at datetime NULL;
            ALTER TABLE employees ADD COLUMN first_name varchar(64) NULL;
            ALTER TABLE employees ADD COLUMN last_name varchar(64) NULL;
        ");
    DB::unprepared('CREATE TABLE IF NOT EXISTS erp_sequences (prefix varchar(8) NULL, year smallint(6) NULL, last_no int(11) NULL DEFAULT 0, PRIMARY KEY (prefix, year))');
    foreach (['lia' => 'Lia', 'ben' => 'Ben'] as $id => $name) {
        DB::table('booking_customers')->insert(['customer_id' => $id, 'email' => "$id@example.test", 'password_hash' => password_hash('secret123', PASSWORD_BCRYPT, ['cost' => 4]),
            'first_name' => $name, 'last_name' => 'Tan', 'phone' => '+639171234567', 'email_verified_at' => now()]);
    }
});

function accountPost(array $data): TestResponse
{
    return test()->post('/booking/account.php', $data);
}

function signInGuest(string $id): void
{
    accountPost(['action' => 'login', 'email' => "$id@example.test", 'password' => 'secret123'])->assertRedirect('/booking/account.php');
}

it('lets a signed-in guest join once and see the points, but not the reasons staff wrote', function (): void {
    accountPost(['action' => 'loyalty-join', 'consent' => '1'])->assertRedirect('/booking/account.php'); // not signed in
    expect(DB::table('loyalty_members')->count())->toBe(0);
    signInGuest('lia');
    $page = $this->props($this->get('/booking/account.php'));
    expect($page['loyalty']['member'])->toBeNull()->and($page['loyalty']['rules'])->toEqual(['pesos' => 100, 'value' => 1, 'min' => 100, 'percent' => 50, 'months' => 12]);

    accountPost(['action' => 'loyalty-join']);
    expect(DB::table('loyalty_members')->count())->toBe(0);
    accountPost(['action' => 'loyalty-join', 'consent' => '1', 'birth_month' => '2', 'birth_day' => '31']);
    expect(DB::table('loyalty_members')->count())->toBe(0);
    accountPost(['action' => 'loyalty-join', 'consent' => '1'])->assertRedirect('/booking/account.php#loyalty');
    $member = app(LoyaltyMembers::class)->ofEmail('Lia@example.test');
    expect($member)->toMatchArray(['join_source' => 'Website', 'created_by' => null, 'first_name' => 'Lia', 'phone' => '+639171234567']);
    $page = $this->get('/booking/account.php');
    expect(implode(' ', $this->flashes($page)))->toContain('Welcome to ATIERA Loyalty. Your member number is '.$member['member_no'])
        ->toContain('Please agree to how ATIERA uses your points and email.');
    accountPost(['action' => 'loyalty-join', 'consent' => '1']);
    expect(DB::table('loyalty_members')->count())->toBe(1);

    LoyaltySchema::give($member, 650, 60000);
    DB::table('loyalty_points')->insert(['member_id' => $member['member_id'], 'kind' => 'Adjusted', 'points' => -50, 'source' => 'manual', 'source_id' => 'k', 'description' => 'Suspected abuse',
        'requested_by' => 'u1', 'created_at' => now()->format('Y-m-d H:i:s')]);
    $shown = $this->props($this->get('/booking/account.php'))['loyalty']['member'];
    expect($shown)->toMatchArray(['member_no' => $member['member_no'], 'level' => 'Silver', 'points' => 600, 'has_birthday' => false, 'use_by' => today()->addMonthsNoOverflow(12)->toDateString()])
        ->and($shown['next_level'])->toEqual(['level' => 'Gold', 'pesos' => 90000])
        ->and($shown['history'][0])->toMatchArray(['kind' => 'Adjusted', 'points' => -50, 'description' => null])
        ->and(json_encode($shown))->not->toContain('Suspected')->not->toContain('requested_by');

    // Another guest sees only their own membership.
    accountPost(['action' => 'logout']);
    signInGuest('ben');
    expect($this->props($this->get('/booking/account.php'))['loyalty']['member'])->toBeNull();
});

it('saves a birthday once', function (): void {
    signInGuest('lia');
    accountPost(['action' => 'loyalty-birthday', 'birth_month' => '5', 'birth_day' => '6']);
    accountPost(['action' => 'loyalty-join', 'consent' => '1']);
    expect(DB::table('loyalty_members')->value('birth_month'))->toBeNull();
    accountPost(['action' => 'loyalty-birthday', 'birth_month' => '5', 'birth_day' => '6']);
    accountPost(['action' => 'loyalty-birthday', 'birth_month' => '7', 'birth_day' => '8']);
    expect((array) DB::table('loyalty_members')->select('birth_month', 'birth_day')->first())->toEqual(['birth_month' => 5, 'birth_day' => 6]);
    expect(implode(' ', $this->flashes($this->get('/booking/account.php'))))->toContain('Please ask the front desk to change your birthday.');
});

it('uses the guest profile the hotel already has, and says little to a blacklisted guest', function (): void {
    DB::table('hotel_guests')->insert(['guest_id' => 'g1', 'first_name' => 'Amelia', 'last_name' => 'Tan', 'email' => 'lia@example.test']);
    DB::table('hotel_guests')->insert(['guest_id' => 'g2', 'first_name' => 'Ben', 'last_name' => 'Tan', 'email' => 'ben@example.test', 'blacklisted' => 1]);
    signInGuest('lia');
    accountPost(['action' => 'loyalty-join', 'consent' => '1']);
    expect(DB::table('loyalty_members')->value('guest_id'))->toBe('g1');
    accountPost(['action' => 'logout']);
    signInGuest('ben');
    accountPost(['action' => 'loyalty-join', 'consent' => '1']);
    $flash = implode(' ', $this->flashes($this->get('/booking/account.php')));
    expect($flash)->toContain('We could not add you online. Please ask the front desk.')->not->toContain('blacklist')->and(DB::table('loyalty_members')->count())->toBe(1);
});

it('hides the program from guests who did not join while it is paused', function (): void {
    signInGuest('lia');
    accountPost(['action' => 'loyalty-join', 'consent' => '1']);
    app(LoyaltyRules::class)->save(['loyalty_enabled' => '0']);
    $loyalty = $this->props($this->get('/booking/account.php'))['loyalty'];
    expect($loyalty['enabled'])->toBeFalse()->and($loyalty['member']['use_by'])->toBeNull();
    accountPost(['action' => 'logout']);
    signInGuest('ben');
    expect($this->props($this->get('/booking/account.php'))['loyalty'])->toBeNull();
});
