<?php

use App\Core1\Hotel\HotelOperations;
use App\Core1\Hotel\ReservationService;
use App\Core2\Restaurant\TableService;
use App\Exceptions\RuleViolation;
use App\Support\Db;
use App\Support\Mail\SendGuestEmail;
use App\Support\Mail\StaffNote;
use App\System\SystemStatus;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mime\Email;
use Tests\Feature\Core1\Hotel\LoyaltySchema;
use Tests\Feature\Hr4\Hr4Schema;

/** Emails to guests go out from the queue: the page never waits for them, failed ones are tried again, and staff hear of a lost one. */
beforeEach(function (): void {
    $this->withoutVite();
    LoyaltySchema::hotelAndRestaurant();
    if (! Schema::hasTable('jobs')) {
        LaravelDB::unprepared((string) file_get_contents(database_path('migrations/20270109_queue_jobs.sql')));
    }
    config(['queue.default' => 'database', 'mail.default' => 'array']);
    $this->actingAs(Hr4Schema::user('clerk', ['reservation.manage' => 'all', 'table.manage' => 'all']));
    Hr4Schema::user('desk2', ['reservation.manage' => 'all']);
    LaravelDB::table('hotel_guests')->insert(['guest_id' => 'g1', 'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'ana@example.com']);
    LaravelDB::table('hotel_reservations')->insert(['reservation_id' => 'r1', 'res_no' => 'RES-1', 'guest_id' => 'g1', 'type_id' => 'type-1', 'status' => 'Request',
        'arrival' => date('Y-m-d', strtotime('+3 days')), 'departure' => date('Y-m-d', strtotime('+5 days')), 'rate' => 3000, 'stay_total' => 6000]);
});

/** @return list<Email> */
function sentEmails(): array
{
    return app('mailer')->getSymfonyTransport()->messages()->map(fn ($sent) => $sent->getOriginalMessage())->all();
}

function guestEmailJobs(): int
{
    return LaravelDB::table('jobs')->where('payload', 'like', '%SendGuestEmail%')->count();
}

/** Run the worker over every guest email that is due (the whole test process counts as its memory, so raise the limit). */
function workGuestEmails(): void
{
    test()->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--memory' => 4096, '--quiet' => true]);
}

/** @return list<string> who was told that an email did not go out */
function toldOfLostEmail(): array
{
    return LaravelDB::table('notifications')->where('title', 'like', '%not sent%')->orderBy('recipient_id')->pluck('recipient_id')->all();
}

it('confirms a booking at once and lets the worker email the guest', function (): void {
    $this->post('/core1/hotel/reservations/r1/confirm')->assertSessionHas('success');
    expect(LaravelDB::table('hotel_reservations')->value('status'))->toBe('Confirmed')->and(guestEmailJobs())->toBe(1)->and(sentEmails())->toBe([]);

    workGuestEmails();
    $email = sentEmails()[0];
    expect(sentEmails())->toHaveCount(1)->and(guestEmailJobs())->toBe(0)->and($email->getTo()[0]->getAddress())->toBe('ana@example.com')
        ->and($email->getSubject())->toBe('Your ATIERA booking RES-1 is confirmed')->and($email->getHtmlBody())->toContain('Dear Ana Reyes', 'is confirmed (reference RES-1)')
        ->and(toldOfLostEmail())->toBe([]);
});

it('tries a failed email four times, then tells everyone who manages reservations, and leaves nothing in failed_jobs', function (): void {
    Mail::shouldReceive('html')->times(4)->andThrow(new RuntimeException('Mail server is down'));
    $this->post('/core1/hotel/reservations/r1/decline', ['note' => 'Fully booked'])->assertSessionHas('info');
    expect(LaravelDB::table('hotel_reservations')->value('status'))->toBe('Cancelled');
    auth()->logout(); // the worker has nobody signed in

    foreach ([30, 120, 600] as $try => $wait) {
        workGuestEmails();
        expect(guestEmailJobs())->toBe(1)->and(toldOfLostEmail())->toBe([], 'still being tried after try '.($try + 1));
        $this->travel($wait + 1)->seconds();
    }
    workGuestEmails();
    expect(guestEmailJobs())->toBe(0)->and(LaravelDB::table('failed_jobs')->count())->toBe(0)->and(toldOfLostEmail())->toBe(['clerk', 'desk2'])
        ->and((array) LaravelDB::table('notifications')->where('title', 'like', '%not sent%')->first(['source_table', 'source_id', 'title', 'message']))->toBe([
            'source_table' => 'hotel_reservations', 'source_id' => 'r1', 'title' => 'Guest email not sent: RES-1',
            'message' => 'The email telling Ana Reyes that the request was declined could not be sent to ana@example.com. Please call or message the guest.',
        ]);
});

it('keeps what the email says unreadable while it waits', function (): void {
    SendGuestEmail::later('ana@example.com', 'Welcome', '<p>https://hotel.example/secret-link</p>', new StaffNote('reservation.manage', null, 'employees', 'e1', 'x', 'y'));
    expect(LaravelDB::table('jobs')->value('payload'))->not->toContain('secret-link', 'ana@example.com');
});

it('waits for the data to be saved, and sends nothing when it is undone', function (): void {
    $note = new StaffNote('reservation.manage', null, 'hotel_reservations', 'r1', 'x', 'y');
    Db::tx(function () use ($note): void {
        SendGuestEmail::later('ana@example.com', 'Saved', '<p>Saved</p>', $note);
        expect(guestEmailJobs())->toBe(0);
    });
    expect(guestEmailJobs())->toBe(1);
    try {
        Db::tx(function () use ($note): void {
            SendGuestEmail::later('ana@example.com', 'Undone', '<p>Undone</p>', $note);
            throw new RuleViolation('No');
        });
    } catch (RuleViolation) {
    }
    expect(guestEmailJobs())->toBe(1);
});

it('saves the booking and tells staff when the email cannot be queued, or when there is no queue and it fails', function (array $config): void {
    config($config);
    Mail::shouldReceive('html')->andThrow(new RuntimeException('Mail server is down'));
    $this->post('/core1/hotel/reservations/r1/confirm')->assertSessionHas('success');
    expect(LaravelDB::table('hotel_reservations')->value('status'))->toBe('Confirmed')->and(toldOfLostEmail())->toBe(['desk2']);
})->with(['no jobs table' => [['queue.connections.database.table' => 'no_such_table']], 'sync' => [['queue.default' => 'sync']]]);

it('emails the answer to a table request from the queue', function (): void {
    LaravelDB::unprepared('CREATE TABLE rest_table_bookings (booking_id char(36) NOT NULL PRIMARY KEY, booking_no varchar(20) NULL, outlet_id char(36) NULL, table_id char(36) NULL, guest_name varchar(120) NULL,
        email varchar(128) NULL, party_size int NULL, reserved_at datetime NULL, status varchar(20) NULL, review_note varchar(255) NULL, created_by char(36) NULL)');
    $request = ['booking_no' => 'TBL-1', 'guest_name' => 'Ben Cruz', 'email' => 'ben@example.com', 'party_size' => 4, 'reserved_at' => date('Y-m-d 19:00:00', strtotime('+2 days')), 'status' => 'Requested'];
    LaravelDB::table('rest_table_bookings')->insert([['booking_id' => 'b1'] + $request, ['booking_id' => 'b2'] + $request]);
    $tables = app(TableService::class);
    $tables->confirm(['booking_id' => 'b1', 'outlet_id' => 'o1', 'outlet_name' => 'Hearth Cafe'] + $request, '', 'clerk');
    $tables->decline(['booking_id' => 'b2', 'outlet_id' => 'o1', 'outlet_name' => 'Hearth Cafe'] + $request, 'Try 8 PM', 'clerk');
    expect(LaravelDB::table('rest_table_bookings')->orderBy('booking_id')->pluck('status')->all())->toBe(['Booked', 'Cancelled'])->and(guestEmailJobs())->toBe(2)->and(sentEmails())->toBe([]);

    workGuestEmails();
    expect(array_map(fn ($email) => $email->getSubject(), sentEmails()))->toBe(['Your table is confirmed: TBL-1', 'About your table request TBL-1'])
        ->and(sentEmails()[1]->getHtmlBody())->toContain('Try 8 PM', 'Reference: <strong>TBL-1</strong>');
});

it('still emails no guest on a local install', function (): void {
    $this->app->detectEnvironment(fn (): string => 'local');
    app(ReservationService::class)->confirm((array) app(HotelOperations::class)->findReservation('r1'), 'clerk');
    expect(LaravelDB::table('hotel_reservations')->value('status'))->toBe('Confirmed')->and(guestEmailJobs())->toBe(0);
});

it('shows on System status when no worker picks the emails up', function (): void {
    SendGuestEmail::later('ana@example.com', 'Hello', '<p>Hello</p>', new StaffNote('reservation.manage', null, 'hotel_reservations', 'r1', 'x', 'y'));
    expect(app(SystemStatus::class)->email()['jobs_late'])->toBe(0);
    $this->travel(11)->minutes();
    expect(app(SystemStatus::class)->email()['jobs_late'])->toBe(1);
});

it('drops an old claim code when a newer one was sent or the match was undone', function (): void {
    $note = new StaffNote('lostfound.manage', null, 'lost_inquiries', 'q1', 'x', 'y');
    foreach (['Old code', 'New code'] as $subject) {
        SendGuestEmail::later('ana@example.com', $subject, '<p>x</p>', $note, topic: 'claim-code:i1');
    }
    SendGuestEmail::later('ana@example.com', 'Other item', '<p>x</p>', $note, topic: 'claim-code:i2');
    SendGuestEmail::later('ana@example.com', 'Undone', '<p>x</p>', $note, topic: 'claim-code:i3');
    SendGuestEmail::cancel('claim-code:i3');
    workGuestEmails();
    expect(array_map(fn ($email) => $email->getSubject(), sentEmails()))->toBe(['New code', 'Other item'])->and(guestEmailJobs())->toBe(0);

    // A code still goes out when the cache was cleared while it waited.
    SendGuestEmail::later('ana@example.com', 'After a clear', '<p>x</p>', $note, topic: 'claim-code:i4');
    cache()->flush();
    workGuestEmails();
    expect(sentEmails()[2]->getSubject())->toBe('After a clear');
});
