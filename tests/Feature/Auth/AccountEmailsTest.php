<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Hr4\Hr4Schema;

/** Account links go out from the queue: the page never waits for the mail server, and never says whether an email has an account. */
beforeEach(function (): void {
    $this->withoutVite();
    Hr4Schema::access();
    Schema::table('users', function (Blueprint $table): void {
        $table->string('email')->nullable();
        $table->string('verification_token')->nullable();
        $table->dateTime('verification_expires')->nullable();
    });
    DB::unprepared((string) file_get_contents(database_path('migrations/20270109_queue_jobs.sql')));
    config(['queue.default' => 'database', 'mail.default' => 'array']);
    Hr4Schema::user('ana');
    DB::table('users')->where('user_id', 'ana')->update(['email' => 'ana@example.com']);
});

/** @return array{string, string} the message and its type after asking for a reset link */
function askForReset(string $email): array
{
    $props = [];
    test()->post('/shared/user/forgot-password.php', ['send_reset' => '1', 'email' => $email])->assertOk()
        ->assertInertia(function ($page) use (&$props): void {
            $props = $page->toArray()['props'];
        });

    return [$props['message'], $props['messageType']];
}

function workAccountEmails(): void
{
    test()->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--memory' => 4096, '--quiet' => true]);
}

it('queues the reset link, keeps it unreadable while it waits, and sends only the newest one', function (): void {
    expect(askForReset('ana@example.com')[1])->toBe('success')->and(DB::table('jobs')->count())->toBe(1)
        ->and(DB::table('jobs')->value('payload'))->not->toContain('ana@example.com', 'forgot-password.php?token=');
    askForReset('ana@example.com');
    $newest = DB::table('users')->where('user_id', 'ana')->value('verification_token');

    workAccountEmails();
    $sent = app('mailer')->getSymfonyTransport()->messages();
    expect($sent)->toHaveCount(1)->and(DB::table('jobs')->count())->toBe(0);
    $email = $sent[0]->getOriginalMessage();
    preg_match('/token=([a-f0-9]{64})/', (string) $email->getHtmlBody(), $link);
    expect($email->getTo()[0]->getAddress())->toBe('ana@example.com')->and(hash('sha256', $link[1]))->toBe($newest);
});

it('answers the same for an email with no account and when the mail server is down', function (): void {
    $unknown = askForReset('nobody@example.com');
    expect(DB::table('jobs')->count())->toBe(0);
    config(['queue.default' => 'sync']);
    Mail::shouldReceive('html')->once()->andThrow(new RuntimeException('Mail server is down'));
    expect(askForReset('ana@example.com'))->toBe($unknown);
});
