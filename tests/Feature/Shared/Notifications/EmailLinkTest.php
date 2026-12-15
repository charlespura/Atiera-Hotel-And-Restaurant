<?php

namespace Tests\Feature\Shared\Notifications;

use App\Mail\NotificationMail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

final class EmailLinkTest extends TestCase
{
    public function test_email_buttons_start_at_app_url_whatever_page_queued_the_email(): void
    {
        config(['app.url' => 'https://atiera.example.com/']);
        // the email was queued from a local XAMPP page
        URL::forceRootUrl('http://localhost/Atiera/public');

        $this->assertSame('https://atiera.example.com/include/open-notification.php?id=7', NotificationMail::openUrl(7));
        $details = (new NotificationMail(['name' => 'Ana'], ['notification_id' => 7, 'source_table' => 'leave_requests', 'title' => 'Leave approved']))->details();
        $this->assertSame('https://atiera.example.com/include/open-notification.php?id=7', $details['openUrl']);
        $this->assertStringStartsWith('https://atiera.example.com/shared/settings/', $details['allUrl']);
        $this->assertSame('View leave request', $details['label']);
    }

    public function test_mail_test_prints_the_button_link_and_confirms_the_server_answers(): void
    {
        Mail::fake();
        config(['app.url' => 'https://atiera.example.com']);
        Http::fake(['https://atiera.example.com/up' => Http::response('Application up', 200)]);

        $this->artisan('mail:test', ['to' => 'ana@example.com'])
            ->expectsOutputToContain('Email button link: https://atiera.example.com/include/open-notification.php?id=123')
            ->expectsOutputToContain('Atiera answered at APP_URL')
            ->doesntExpectOutputToContain('Warning')
            ->assertSuccessful();
    }

    public function test_mail_test_warns_when_app_url_is_local_ends_in_public_or_does_not_answer(): void
    {
        Mail::fake();
        config(['app.url' => 'http://localhost/Atiera/public']);
        Http::fake(['*' => Http::response('Not found', 404)]);

        $this->artisan('mail:test', ['to' => 'ana@example.com'])
            ->expectsOutputToContain('Email button link: http://localhost/Atiera/public/include/open-notification.php?id=123')
            ->expectsOutputToContain('APP_URL points to this computer')
            ->expectsOutputToContain('APP_URL ends in /public')
            ->expectsOutputToContain('APP_URL does not match the running server')
            ->assertSuccessful();
    }
}
