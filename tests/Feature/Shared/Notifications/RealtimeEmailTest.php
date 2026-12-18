<?php

namespace Tests\Feature\Shared\Notifications;

use App\Mail\NotificationMail;
use App\Models\User;
use App\Shared\Notifications\EmailDelivery;
use App\Shared\Notifications\NotificationEmailLimiter;
use App\Shared\Notifications\SendNotificationEmail;
use App\Support\Notifications\Notifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

/**
 * A notification with alerts on is emailed the moment Notifier saves it: to each person its permission and scope pick
 * (RBAC), at their own address (employee personal email, else account email), unless they turned email off. Nobody
 * gets the same email twice, the every-minute job is only the backup, and the sending limits hold a burst back.
 */
final class RealtimeEmailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array', 'mail.notifications.realtime' => true, 'mail.notifications.per_minute' => 20,
            'mail.notifications.per_recipient_per_minute' => 5, 'mail.notifications.delays' => ['employee_schedules' => 300]]);
        Hr4Schema::access();
        Schema::table('users', fn (Blueprint $t) => $t->string('email')->nullable());
        Schema::table('employees', fn (Blueprint $t) => $t->string('personal_email')->nullable());
        Schema::create('notifications', function (Blueprint $t) {
            $t->increments('notification_id');
            foreach (['recipient_role', 'recipient_id', 'department_id', 'source_table', 'source_id', 'title', 'message'] as $c) {
                $t->string($c)->nullable();
            }
            $t->boolean('is_enabled')->default(true);
            $t->boolean('needs_action')->default(false);
            $t->boolean('is_read')->default(false);
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('email_log', function (Blueprint $t) {
            $t->increments('log_id');
            foreach (['notification_id', 'recipient_email', 'recipient_id', 'recipient_role', 'subject', 'status', 'error_message', 'sent_at', 'created_at'] as $c) {
                $t->string($c)->nullable();
            }
        });
        foreach (['notification_preferences', 'notification_department_preferences'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $t->string('user_id');
                if ($table === 'notification_department_preferences') {
                    $t->string('department');
                }
                foreach (['is_in_app_enabled', 'is_email_enabled', 'is_discord_enabled'] as $c) {
                    $t->boolean($c)->default(true);
                }
            });
        }
        Hr4Schema::user('u-boss', ['leave.approve' => 'department']);
        Hr4Schema::user('u-hr', ['leave.approve' => 'all']);
        Hr4Schema::user('u-other', ['leave.approve' => 'department']);
        Hr4Schema::user('u-ana');
        DB::table('users')->where('user_id', 'u-hr')->update(['email' => 'hr@work.test']);
        DB::table('users')->where('user_id', 'u-ana')->update(['email' => 'ana@work.test']);
        DB::table('employees')->insert([
            ['employee_id' => 'e-boss', 'user_id' => 'u-boss', 'department_id' => 'd1', 'first_name' => 'Bea', 'last_name' => 'Santos', 'personal_email' => 'bea@home.test'],
            ['employee_id' => 'e-hr', 'user_id' => 'u-hr', 'department_id' => 'd9', 'first_name' => 'Hal', 'last_name' => 'Reyes', 'personal_email' => null],
            ['employee_id' => 'e-other', 'user_id' => 'u-other', 'department_id' => 'd2', 'first_name' => 'Oli', 'last_name' => 'Tan', 'personal_email' => 'oli@home.test'],
            ['employee_id' => 'e-ana', 'user_id' => 'u-ana', 'department_id' => 'd1', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'personal_email' => null],
        ]);
    }

    private function notifyAna(string $title = 'Leave approved', bool $alerts = true, string $source = 'leave_requests'): int
    {
        app(Notifier::class)->user('employee', 'u-ana', 'd1', $source, '7', $title, 'Your leave request was approved.', $alerts);

        return (int) DB::table('notifications')->max('notification_id');
    }

    /** @return list<string> */
    private function statuses(int $id): array
    {
        return DB::table('email_log')->where('notification_id', $id)->orderBy('log_id')->pluck('status')->all();
    }

    public function test_notification_email_uses_the_recipients_saved_language_and_restores_the_worker_locale(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('locale')->default('en'));
        DB::table('users')->where('user_id', 'u-ana')->update(['locale' => 'fil']);
        app()->setLocale('en');
        $notification = ['notification_id' => 41, 'source_table' => 'leave_requests', 'title' => 'Custom title',
            'message' => 'A personal message stays as written.', 'created_at' => '2026-12-15 13:30:00', 'needs_action' => 1];
        $content = app(EmailDelivery::class)->content(['user_id' => 'u-ana', 'name' => 'Ana Cruz'], $notification);
        $this->assertStringContainsString('lang="fil"', $content['html']);
        $this->assertStringContainsString('Tingnan ang request sa leave', $content['html']);
        $this->assertStringContainsString('Kumusta Ana Cruz,', $content['plain']);
        $this->assertStringContainsString('A personal message stays as written.', $content['plain']);
        $this->assertSame('en', app()->getLocale());
        $english = app(EmailDelivery::class)->content(['user_id' => 'u-hr', 'name' => 'HR'], $notification);
        $this->assertStringContainsString('View leave request', $english['html']);
        $this->assertSame('en', app()->getLocale());
    }

    public function test_a_notification_queues_its_email_at_once(): void
    {
        Queue::fake();
        $id = $this->notifyAna();
        Queue::assertPushed(SendNotificationEmail::class, fn (SendNotificationEmail $job) => $job->notificationId === $id && $job->recipientId === 'u-ana' && $job->delay === null);
        $this->assertSame(EmailDelivery::QUEUED, DB::table('email_log')->where('notification_id', $id)->value('error_message'));

        $this->notifyAna('Bell only', false);
        config(['mail.notifications.realtime' => false]);
        $this->notifyAna('Real time off');
        Queue::assertPushed(SendNotificationEmail::class, 1);

        config(['mail.notifications.realtime' => true]);
        $roster = $this->notifyAna('Your schedule changed', true, 'employee_schedules');
        Queue::assertPushed(SendNotificationEmail::class, fn (SendNotificationEmail $job) => $job->notificationId === $roster && $job->delay === 300);
    }

    public function test_the_person_gets_one_email_at_their_own_address(): void
    {
        Mail::fake();
        $id = $this->notifyAna();

        Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo('ana@work.test') && $mail->hasSubject('Leave approved'));
        $this->assertSame(['sent'], $this->statuses($id));
        $this->assertSame('Leave approved', DB::table('email_log')->where('notification_id', $id)->value('subject'));

        $this->assertSame(0, app(EmailDelivery::class)->process()['processed'], 'the backup job does not send it again');
        (new SendNotificationEmail($id, 'u-ana'))->handle(app(EmailDelivery::class), app(NotificationEmailLimiter::class));
        Mail::assertSentCount(1);
    }

    public function test_approvers_are_picked_by_permission_and_scope_and_each_gets_their_own_email(): void
    {
        Mail::fake();
        $this->assertSame(2, app(Notifier::class)->permission('leave.approve', 'd1', 'leave_requests', '9', 'Leave request needs review', 'Ana Cruz filed a leave request.'));

        Mail::assertSent(NotificationMail::class, 2);
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo('bea@home.test') && $mail->hasSubject('Action needed: Ana Cruz filed a leave request'));
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo('hr@work.test'));
        Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo('oli@home.test'));
    }

    public function test_email_turned_off_means_bell_only(): void
    {
        Mail::fake();
        DB::table('notification_department_preferences')->insert(['user_id' => 'u-ana', 'department' => 'HR3', 'is_email_enabled' => 0]);
        $id = $this->notifyAna();

        Mail::assertNothingSent();
        $this->assertSame(['pending', 'pending'], $this->statuses($id));
        $this->assertSame('Email is off for this person (Notification Preferences)', DB::table('email_log')->where('notification_id', $id)->orderBy('log_id')->value('error_message'));
        $this->assertDatabaseHas('notifications', ['notification_id' => $id, 'title' => 'Leave approved']);
    }

    public function test_the_backup_job_sends_what_the_queue_left_after_15_minutes(): void
    {
        Queue::fake();
        Mail::fake();
        $id = $this->notifyAna();
        $this->assertSame(0, app(EmailDelivery::class)->process()['processed'], 'still waiting in the queue');

        $this->travel(16)->minutes();
        $result = app(EmailDelivery::class)->process();
        $this->assertSame([1, 1], [$result['processed'], $result['sent']]);
        $this->assertSame(['sent'], $this->statuses($id));

        // The worker comes back later: nobody is emailed twice.
        $this->assertSame([], app(EmailDelivery::class)->deliver($id));
        Mail::assertSentCount(1);
    }

    public function test_the_sending_limit_holds_extra_emails_for_later(): void
    {
        Queue::fake();
        Mail::fake();
        config(['queue.default' => 'database', 'mail.notifications.per_recipient_per_minute' => 2]);
        $id = $this->notifyAna();
        $limiter = app(NotificationEmailLimiter::class);
        $limiter->hit('u-ana');
        $limiter->hit('u-ana');
        $this->assertGreaterThan(0, $limiter->waitFor('u-ana'));
        $this->assertSame(0, $limiter->waitFor('u-hr'), 'the limit is per person');

        $job = (new SendNotificationEmail($id, 'u-ana'))->withFakeQueueInteractions();
        $job->handle(app(EmailDelivery::class), $limiter);
        $job->assertReleased();
        Mail::assertNothingSent();

        $this->travel(16)->minutes();
        $limiter->hit('u-ana');
        $limiter->hit('u-ana');
        $this->assertSame(1, app(EmailDelivery::class)->process()['held'], 'the backup job waits too');
        $this->travel(2)->minutes();
        $this->assertSame(1, app(EmailDelivery::class)->process()['sent']);
    }

    public function test_a_failed_send_is_retried_by_the_job_and_handed_to_the_backup_when_it_gives_up(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $id = $this->notifyAna();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $job = (new SendNotificationEmail($id, 'u-ana'))->withFakeQueueInteractions();
        try {
            $job->handle(app(EmailDelivery::class), app(NotificationEmailLimiter::class));
            $this->fail('a failed send throws so the queue retries it');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('SMTP down', $error->getMessage());
        }
        $this->assertSame(['failed', 'pending'], $this->statuses($id), 'still queued, so the backup job leaves it to the retry');
        $this->assertSame([30, 120, 600], $job->backoff());

        $job->failed(null);
        $this->assertSame(['failed'], $this->statuses($id));
    }

    public function test_the_email_has_one_button_that_opens_the_notification(): void
    {
        $content = app(EmailDelivery::class)->content(['name' => 'Ana Cruz', 'role' => 'employee'], [
            'notification_id' => 41, 'source_table' => 'overtime_requests', 'title' => 'Overtime <b>approved</b>',
            'message' => "Approved.\nSee you", 'created_at' => '2026-12-15 13:30:00', 'needs_action' => 0,
        ]);
        $this->assertSame('Overtime <b>approved</b>', $content['subject']);
        $this->assertStringContainsString('/include/open-notification.php?id=41', $content['html']);
        $this->assertStringContainsString('View overtime request', $content['html']);
        $this->assertStringContainsString('Overtime &lt;b&gt;approved&lt;/b&gt;', $content['html']);
        $this->assertStringContainsString('Approved.<br />', $content['html']);
        $this->assertStringContainsString('HR3 · Overtime', $content['html']);
        $this->assertStringContainsString('Hi Ana Cruz,', $content['plain']);
        $this->assertStringContainsString('Overtime <b>approved</b>', $content['plain'], 'plain text is not HTML-escaped');

        $this->assertSame('Action needed: Claim to review', NotificationMail::subjectFor(['title' => 'Claim to review', 'needs_action' => 1,
            'message' => 'Ana Cruz filed a claim for ₱1,200.00. It has two receipts. Review it on the Claims page.']));
        $this->assertSame('Open in Atiera', (new NotificationMail([], ['source_table' => 'fleet_trips']))->details()['label']);
    }

    public function test_a_cancelled_request_tells_the_people_asked_to_approve_it_and_its_approver(): void
    {
        Mail::fake();
        $this->actingAs(User::findOrFail('u-ana'));
        $notifier = app(Notifier::class);
        DB::table('notifications')->insert(['recipient_role' => 'employee', 'recipient_id' => 'u-boss', 'source_table' => 'leave_requests', 'source_id' => '8', 'title' => 'Leave request needs review', 'message' => 'x', 'needs_action' => 1]);

        $this->assertSame(2, $notifier->cancelled('leave.approve', 'd1', 'leave_requests', '8', 'Leave request cancelled', 'Ana Cruz cancelled their leave request.'));
        $told = DB::table('notifications')->where('title', 'Leave request cancelled')->orderBy('recipient_id')->get();
        $this->assertSame(['u-boss', 'u-hr'], $told->pluck('recipient_id')->all(), 'department and company-wide approvers, not another department or Ana');
        $this->assertSame([0, 0], $told->pluck('needs_action')->map(fn ($v) => (int) $v)->all());
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo('bea@home.test') && $mail->hasSubject('Leave request cancelled'));

        // never sent for review: only the person who approved it hears, once
        $this->assertSame(1, $notifier->cancelled('leave.approve', 'd1', 'leave_requests', '9', 'Leave request cancelled', 'Ana Cruz cancelled their approved leave request.', 'u-boss'));
        $this->assertSame(1, DB::table('notifications')->where('source_id', '9')->count());
        $this->assertSame('u-boss', DB::table('notifications')->where('source_id', '9')->value('recipient_id'));

        // the approver who also holds the permission is told once, and the person cancelling never is
        DB::table('notifications')->insert(['recipient_role' => 'employee', 'recipient_id' => 'u-boss', 'source_table' => 'leave_requests', 'source_id' => '10', 'title' => 'Review', 'message' => 'x', 'needs_action' => 1]);
        $this->assertSame(2, $notifier->cancelled('leave.approve', 'd1', 'leave_requests', '10', 'Leave request cancelled', 'x', 'u-boss'));
        $this->assertSame(0, $notifier->cancelled('leave.approve', 'd1', 'leave_requests', '11', 'Leave request cancelled', 'x', 'u-ana'));
    }
}
