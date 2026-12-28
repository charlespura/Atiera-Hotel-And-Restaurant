<?php

use App\Core1\Hotel\BillEmail;
use App\Core1\Hotel\HotelOperations;
use App\Core1\Hotel\SendBillEmail;
use App\Core1\Hotel\StayBill;
use App\Mail\StayBillMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core1\Hotel\LoyaltySchema;
use Tests\Feature\Hr4\Hr4Schema;

/** The final bill goes with the thank-you email, from the queue: the check-out never waits for it and never fails with it. */
beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    config(['atiera.data_key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'app.url' => 'https://hotel.example']);
    LoyaltySchema::hotelAndRestaurant();
    $this->actingAs(Hr4Schema::user('clerk', ['frontdesk.manage' => 'all']));
    Hr4Schema::user('desk2', ['frontdesk.manage' => 'all']);
    DB::table('hotel_guests')->insert(['guest_id' => 'g1', 'first_name' => 'Lola', 'last_name' => 'Santos', 'email' => 'lola@example.com']);
    LoyaltySchema::stay('1', 'g1', ['Payment' => -3000]);
    $this->url = '/core1/hotel/frontdesk/1';
});

/** @return array{string, string} the stay, and its email */
function leftWithEmail(): array
{
    return [(string) DB::table('hotel_reservations')->value('status'), (string) DB::table('hotel_bill_emails')->value('status')];
}

it('only queues the email at check-out, and the worker sends the final bill as a PDF', function (): void {
    config(['queue.default' => 'database']);
    $this->post("$this->url/checkout")->assertSessionHas('success', 'Lola Santos checked out. Room 101 is sent to housekeeping. The final bill is being emailed to lola@example.com.');
    expect(leftWithEmail())->toBe(['Checked out', 'Waiting'])->and(DB::table('jobs')->count())->toBe(1);
    Mail::assertNothingSent();

    $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--quiet' => true]);
    expect(leftWithEmail())->toBe(['Checked out', 'Sent'])->and(DB::table('jobs')->count())->toBe(0);
    Mail::assertSent(StayBillMail::class, function (StayBillMail $mail): bool {
        $mail->assertHasTo('lola@example.com')->assertHasSubject('Thank you for staying at ATIERA')->assertSeeInHtml('Your final bill is attached.')
            ->assertSeeInHtml('https://hotel.example/booking/feedback.php?t='.DB::table('hotel_reservations')->value('feedback_token'));
        $file = $mail->attachments()[0];

        return $file->as === 'Bill-RES-1.pdf' && $file->mime === 'application/pdf'
            && str_starts_with($file->attachWith(fn () => '', fn ($data) => $data()), '%PDF-');
    });
    Mail::assertSentCount(1);

    // The same job again sends nothing more, and the first copy the desk prints is still the original.
    SendBillEmail::dispatchSync('1');
    Mail::assertSentCount(1);
    $copy = basename((string) $this->post("$this->url/bill")->headers->get('Location'));
    expect(app(StayBill::class)->paper('1', $copy)['copy'])->toBe(1);
});

it('emails the bill as the books have it, without a mark of a printed copy', function (): void {
    $this->post("$this->url/checkout");
    $paper = app(StayBill::class)->emailCopy('1');
    expect($paper['paper'])->toBe('Final bill')->and($paper['bill'])->toMatchArray(['charged' => 3000.0, 'paid' => 3000.0, 'balance' => 0.0])
        ->and(view('pdf.stay-bill', $paper)->render())->toContain('Emailed')->not->toContain('Printed by', 'Reprint');
});

it('shows an email that waits too long, because no worker is running', function (): void {
    Queue::fake();
    $this->post("$this->url/checkout");
    Queue::assertPushed(SendBillEmail::class, 1);
    $seen = fn (bool $late) => $this->get('/core1/hotel/frontdesk?id=1')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('view.billEmail', ['email' => 'lola@example.com', 'status' => 'Waiting', 'late' => $late]));
    $seen(false);
    $this->travel(11)->minutes();
    $seen(true);
});

it('checks the guest out when the mail server fails, tells the desk, and can send again', function (): void {
    $fake = Mail::getFacadeRoot();
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('Mail server is down'));
    $this->post("$this->url/checkout")->assertSessionHas('success', 'Lola Santos checked out. Room 101 is sent to housekeeping.');
    expect(leftWithEmail())->toBe(['Checked out', 'Failed'])
        ->and(DB::table('notifications')->where('recipient_id', 'desk2')->where('title', 'Bill email not sent')->count())->toBe(1);

    Mail::swap($fake);
    $this->post("$this->url/bill-email")->assertSessionHas('success', 'The final bill is being emailed again.');
    expect(leftWithEmail())->toBe(['Checked out', 'Sent']);
    Mail::assertSentCount(1);
    $this->post("$this->url/bill-email")->assertSessionHas('danger', 'Only a bill email that was not sent can be sent again.');
});

it('marks the email as failed when the worker gives up', function (): void {
    Queue::fake();
    $this->post("$this->url/checkout");
    $job = new SendBillEmail('1');
    expect($job->tries)->toBe(4)->and($job->backoff())->toBe([30, 120, 600]);
    $job->failed(new RuntimeException('Mail server is down'));
    expect(leftWithEmail())->toBe(['Checked out', 'Failed']);
});

it('checks the guest out even when the email cannot be queued at all', function (): void {
    config(['queue.default' => 'database', 'queue.connections.database.table' => 'no_such_table']);
    $this->post("$this->url/checkout")->assertSessionHas('success');
    expect(leftWithEmail())->toBe(['Checked out', 'Failed']);

    DB::table('hotel_reservations')->update(['status' => 'Checked in']);
    Schema::drop('hotel_bill_emails');
    $this->post("$this->url/checkout")->assertSessionHas('success');
    expect(DB::table('hotel_reservations')->value('status'))->toBe('Checked out');
});

it('emails nobody without an address, or on a local install', function (): void {
    $this->app->detectEnvironment(fn (): string => 'local');
    expect(app(BillEmail::class)->queue((array) app(HotelOperations::class)->findReservation('1')))->toBeFalse();
    $this->app->detectEnvironment(fn (): string => 'testing');
    DB::table('hotel_guests')->update(['email' => null]);
    $this->post("$this->url/checkout");

    expect(DB::table('hotel_reservations')->value('status'))->toBe('Checked out')->and(DB::table('hotel_bill_emails')->count())->toBe(0);
    Mail::assertNothingSent();
});
