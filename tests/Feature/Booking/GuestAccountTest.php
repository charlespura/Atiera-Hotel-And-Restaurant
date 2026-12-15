<?php

namespace Tests\Feature\Booking;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class GuestAccountTest extends TestCase
{
    use ReadsGuestPages;

    private string $url = '/booking/account.php';

    /** @var list<string> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutMiddleware(PreventRequestForgery::class);
        config(['mail.default' => 'array']);
        BookingSchema::base();
        BookingSchema::qr();
        BookingSchema::accounts();
    }

    /** The last link the guest was emailed. */
    private function lastLink(): string
    {
        $messages = app('mailer')->getSymfonyTransport()->messages();
        $html = $messages->last()->getOriginalMessage()->getHtmlBody();
        preg_match('~href="([^"]+)"~', (string) $html, $m);

        return html_entity_decode($m[1]);
    }

    private function register(array $override = []): TestResponse
    {
        return $this->post($this->url, $override + ['action' => 'register', 'first_name' => 'Lia', 'last_name' => 'Tan', 'email' => 'Lia@Example.test',
            'phone' => '09171234567', 'password' => 'secret123', 'password_confirm' => 'secret123', 'consent' => '1']);
    }

    public function test_register_verify_sign_in_and_see_bookings(): void
    {
        $this->assertSame('login', $this->props($this->get($this->url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'same-origin'))['view']);
        $this->register(['password_confirm' => 'other', 'phone' => '12', 'consent' => null])->assertRedirect($this->url.'?tab=register');
        $flashes = implode(' | ', $this->flashes($this->get($this->url.'?tab=register')));
        foreach (['The two passwords do not match.', 'Enter a mobile number such as', 'Please agree to how ATIERA uses your account and booking details.'] as $message) {
            $this->assertStringContainsString($message, $flashes);
        }

        $this->register()->assertRedirect($this->url.'?action=verify-pending');
        $account = (array) DB::table('booking_customers')->first();
        $this->assertSame(['lia@example.test', '+639171234567', null], [$account['email'], $account['phone'], $account['email_verified_at']]);
        $this->assertTrue(password_verify('secret123', $account['password_hash']));
        $this->register()->assertRedirect($this->url.'?tab=register');
        $this->assertContains('An account may already use that email. Sign in or reset its password.', $this->flashes($this->get($this->url.'?tab=register')));

        // Not verified yet: sign-in sends a new link.
        $this->post($this->url, ['action' => 'login', 'email' => 'lia@example.test', 'password' => 'wrong'])->assertRedirect($this->url);
        $this->assertContains('Email or password is incorrect.', $this->flashes($this->get($this->url)));
        $this->post($this->url, ['action' => 'login', 'email' => 'lia@example.test', 'password' => 'secret123'])->assertRedirect($this->url.'?action=verify-pending');

        $link = $this->lastLink();
        $this->assertStringContainsString('/booking/account.php?action=verify&token=', $link);
        $token = substr($link, strpos($link, 'token=') + 6);
        $this->assertSame('verify', $this->props($this->get($this->url.'?action=verify&token='.$token))['view']);
        $this->assertSame('verify-invalid', $this->props($this->get($this->url.'?action=verify&token=bad'))['view']);
        $this->post($this->url, ['action' => 'verify', 'token' => $token])->assertRedirect($this->url);
        $this->assertNotNull(DB::table('booking_customers')->value('email_verified_at'));

        DB::table('hotel_guests')->insert(['guest_id' => 'g1', 'first_name' => 'Lia', 'last_name' => 'Tan', 'email' => 'lia@example.test']);
        DB::table('hotel_room_types')->insert(['type_id' => 'ty', 'name' => 'Deluxe']);
        DB::table('hotel_reservations')->insert(['reservation_id' => 'r1', 'res_no' => 'RES-2030-0001', 'guest_id' => 'g1', 'type_id' => 'ty', 'arrival' => '2030-01-10',
            'departure' => '2030-01-12', 'status' => 'Request', 'stay_total' => 5000]);
        DB::table('rest_outlets')->insert(['outlet_id' => 'o1', 'name' => 'Hearth Cafe']);
        DB::table('rest_table_bookings')->insert(['booking_id' => 'b1', 'booking_no' => 'TBL-2020-0001', 'outlet_id' => 'o1', 'guest_name' => 'Lia', 'email' => 'lia@example.test',
            'party_size' => 2, 'reserved_at' => '2020-05-01 19:00:00', 'status' => 'Cancelled', 'review_note' => 'Full that night']);
        $page = $this->get($this->url);
        $this->assertContains('Your email is verified. Your bookings are ready to view.', $this->flashes($page));
        $props = $this->props($page);
        $this->assertSame(['dashboard', 'Lia'], [$props['view'], $props['customer']['first_name']]);
        $this->assertSame(['RES-2030-0001', 'Waiting for confirmation', 'TBL-2020-0001', 'Not available', 'Full that night'],
            [$props['rows'][0]['ref'], $props['rows'][0]['label'], $props['rows'][1]['ref'], $props['rows'][1]['label'], $props['rows'][1]['note']]);
        $this->assertStringContainsString('₱5,000.00', $props['rows'][0]['when']);

        // Thirty minutes idle signs the guest out.
        $this->travel(31)->minutes();
        $page = $this->get($this->url);
        $this->assertSame('login', $this->props($page)['view']);
        $this->assertStringContainsString('You were signed out after 30 minutes without activity.', implode(' ', $this->flashes($page)));
    }

    public function test_reset_also_verifies_and_signs_in(): void
    {
        $this->register();
        $this->post($this->url, ['action' => 'forgot', 'email' => 'nobody@example.test'])->assertRedirect($this->url.'?action=forgot');
        $this->assertStringContainsString('If an account uses that email, we sent a password reset link.', implode(' ', $this->flashes($this->get($this->url.'?action=forgot'))));
        $before = count(app('mailer')->getSymfonyTransport()->messages());
        $this->post($this->url, ['action' => 'forgot', 'email' => 'lia@example.test']);
        $this->assertSame($before + 1, count(app('mailer')->getSymfonyTransport()->messages()));
        $token = substr($link = $this->lastLink(), strpos($link, 'token=') + 6);

        $this->assertSame('reset', $this->props($this->get($this->url.'?action=reset&token='.$token))['view']);
        $this->post($this->url, ['action' => 'reset', 'token' => $token, 'password' => 'short', 'password_confirm' => 'short'])
            ->assertRedirect($this->url.'?action=reset&token='.$token);
        $this->post($this->url, ['action' => 'reset', 'token' => $token, 'password' => 'newsecret1', 'password_confirm' => 'newsecret1'])->assertRedirect($this->url);
        $page = $this->get($this->url);
        $this->assertContains('Your password was changed and you are signed in.', $this->flashes($page));
        $this->assertSame([], $this->props($page)['rows']);
        $account = (array) DB::table('booking_customers')->first();
        $this->assertNotNull($account['email_verified_at']);
        $this->assertNull($account['reset_token_hash']);
        $this->post($this->url, ['action' => 'reset', 'token' => $token, 'password' => 'again1234', 'password_confirm' => 'again1234'])->assertRedirect($this->url.'?action=forgot');

        $this->post($this->url, ['action' => 'logout'])->assertRedirect($this->url);
        $page = $this->get($this->url);
        $this->assertContains('You are signed out. You can still book as a guest.', $this->flashes($page));
        $this->assertSame('login', $this->props($page)['view']);
        $this->travel(2)->hours();
        DB::table('booking_customers')->update(['reset_token_hash' => hash('sha256', 'x'), 'reset_expires_at' => now()->subMinute()]);
        $this->assertSame('reset-invalid', $this->props($this->get($this->url.'?action=reset&token=x'))['view']);
    }
}
