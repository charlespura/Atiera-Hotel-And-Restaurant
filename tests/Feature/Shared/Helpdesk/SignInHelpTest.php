<?php

namespace Tests\Feature\Shared\Helpdesk;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

/** The sign-in page's help request form and the helpdesk admins' list. */
final class SignInHelpTest extends TestCase
{
    private const INPUT = ['name' => 'Ana Cruz', 'contact' => 'ana@example.test', 'issue' => 'locked', 'message' => 'Locked since this morning'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::shared();
        Schema::create('sign_in_help_requests', function (Blueprint $t) {
            $t->string('request_id')->primary();
            foreach (['request_no', 'name', 'contact', 'issue'] as $column) {
                $t->string($column);
            }
            foreach (['message', 'ip_address', 'resolution_note', 'resolved_by'] as $column) {
                $t->string($column)->nullable();
            }
            $t->string('status')->default('Open');
            $t->dateTime('created_at');
            $t->dateTime('resolved_at')->nullable();
        });
        // The columns and tables the identity checks read.
        Schema::table('users', function (Blueprint $t) {
            $t->string('email')->nullable();
            $t->dateTime('last_login')->nullable();
        });
        Schema::table('employees', function (Blueprint $t) {
            foreach (['preferred_name', 'personal_email', 'phone'] as $column) {
                $t->string($column)->nullable();
            }
        });
        Schema::table('departments', fn (Blueprint $t) => $t->string('code')->nullable());
        Schema::create('user_profiles', function (Blueprint $t) {
            $t->string('user_id')->primary();
            foreach (['first_name', 'last_name', 'phone'] as $column) {
                $t->string($column)->nullable();
            }
        });
        Schema::create('employee_statuses', function (Blueprint $t) {
            $t->integer('status_id')->primary();
            $t->string('name');
        });
        DB::table('employee_statuses')->insert([['status_id' => 1, 'name' => 'Active'], ['status_id' => 3, 'name' => 'Suspended']]);
        Schema::create('login_attempts', function (Blueprint $t) {
            $t->id();
            $t->string('user_id')->nullable();
            $t->string('lock_scope')->nullable();
            $t->dateTime('lock_expires_at')->nullable();
        });
    }

    /** Juan (HR3, locked right now) and Ana (account turned off, suspended in HR). */
    private function staff(): void
    {
        DB::table('departments')->insert(['department_id' => 'd-hr3', 'code' => 'HR3', 'name' => 'Time and Attendance']);
        DB::table('users')->insert([
            ['user_id' => 'u-juan', 'username' => 'juan', 'email' => 'juan@atiera.test', 'is_active' => 1, 'last_login' => '2026-12-10 08:05:00'],
            ['user_id' => 'u-ana', 'username' => 'ana', 'email' => 'ana@atiera.test', 'is_active' => 0, 'last_login' => null],
        ]);
        DB::table('employees')->insert([
            ['employee_id' => 'e-juan', 'user_id' => 'u-juan', 'department_id' => 'd-hr3', 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'phone' => '0917 123 4567', 'status' => '1'],
            ['employee_id' => 'e-ana', 'user_id' => 'u-ana', 'department_id' => 'd-hr3', 'first_name' => 'Ana María', 'last_name' => 'Reyes', 'phone' => null, 'status' => '3'],
        ]);
        DB::table('login_attempts')->insert([
            ['user_id' => 'u-juan', 'lock_scope' => 'account', 'lock_expires_at' => '2026-12-14 18:30:00'],
            ['user_id' => 'u-ana', 'lock_scope' => 'account', 'lock_expires_at' => '2026-12-14 09:00:00'],
        ]);
    }

    /** @param  array<string, string|null>  $row */
    private function request(string $id, array $row): void
    {
        DB::table('sign_in_help_requests')->insert($row + ['request_id' => $id, 'request_no' => 'SH-'.$id, 'issue' => 'locked', 'status' => 'Open']);
    }

    /** @return array<string, array<string, mixed>> the admin's list, by request id */
    private function listed(): array
    {
        $admin = Hr4Schema::user('u-admin', ['helpdesk.admin' => 'all']);
        $rows = $this->actingAs($admin)->get('/shared/helpdesk/sign-in-requests')->assertOk()->viewData('page')['props']['requests'];

        return array_column($rows, null, 'request_id');
    }

    public function test_a_guest_sends_a_request_and_bad_input_is_refused(): void
    {
        $this->postJson('/sign-in-help', ['issue' => 'nope'] + self::INPUT)
            ->assertStatus(422)->assertJson(['message' => 'Choose what the problem is.']);
        $this->postJson('/sign-in-help', ['contact' => ''] + self::INPUT)->assertStatus(422);
        $this->assertDatabaseCount('sign_in_help_requests', 0);

        $response = $this->postJson('/sign-in-help', self::INPUT)->assertOk()->assertJson(['success' => true]);
        $row = (array) DB::table('sign_in_help_requests')->first();
        $this->assertSame(['Ana Cruz', 'locked', 'Open'], [$row['name'], $row['issue'], $row['status']]);
        $this->assertStringContainsString($row['request_no'], $response->json('message'));
    }

    public function test_scripts_and_floods_are_kept_out(): void
    {
        $this->postJson('/sign-in-help', ['website' => 'http://spam.test'] + self::INPUT)->assertOk();
        $this->assertDatabaseCount('sign_in_help_requests', 0);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/sign-in-help', self::INPUT)->assertOk();
        }
        $this->postJson('/sign-in-help', self::INPUT)->assertStatus(429);
        $this->assertDatabaseCount('sign_in_help_requests', 5);
    }

    public function test_only_helpdesk_admins_see_and_resolve_requests(): void
    {
        $admin = Hr4Schema::user('u-admin', ['helpdesk.admin' => 'all']);
        $this->postJson('/sign-in-help', self::INPUT)->assertOk();
        $id = DB::table('sign_in_help_requests')->value('request_id');
        // The admin is told, without any of the words the sender typed.
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'u-admin', 'source_table' => 'sign_in_help', 'message' => 'My account is locked or turned off']);

        $url = '/shared/helpdesk/sign-in-requests';
        $this->get($url)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('u-staff', ['helpdesk.handle' => 'all']))->get($url)->assertForbidden();
        $this->post($url, ['request_id' => $id, 'note' => 'x'])->assertForbidden();

        $this->actingAs($admin)->get($url)->assertInertia(fn (AssertableInertia $page) => $page->component('shared/helpdesk/sign-in-requests')->has('requests', 1));
        $this->post($url, ['request_id' => $id, 'note' => ''])->assertSessionHas('danger');
        $this->post($url, ['request_id' => $id, 'note' => 'Called and unlocked'])->assertSessionHas('success', 'Request marked resolved.');
        $this->assertDatabaseHas('sign_in_help_requests', ['request_id' => $id, 'status' => 'Resolved', 'resolved_by' => 'u-admin']);
        $this->post($url, ['request_id' => $id, 'note' => 'Again'])->assertSessionHas('danger', 'This request is already resolved or no longer exists.');
    }

    public function test_the_help_drawer_offers_a_reset_button_and_the_request_step_and_hides_sample_contacts(): void
    {
        config(['atiera.sign_in_support' => ['email' => 'it.helpdesk@example.com', 'phone' => '+63 2 8123 4567', 'hours' => 'Mon-Fri, 8:00 AM - 5:00 PM']]);
        $html = view('auth.sign-in-help')->render();

        $this->assertStringContainsString('class="ui-button ui-button-primary sih-wide" href="'.route('auth.forgot', absolute: false).'">Reset your password</a>', $html);
        $this->assertStringContainsString('data-sih-open-request>Send a request to IT</button>', $html);
        $this->assertStringContainsString('action="'.route('sign-in-help.send', absolute: false).'"', $html);
        foreach (['name="name"', 'name="contact"', 'name="issue"', 'name="message"', 'name="website"', 'data-sih-success'] as $part) {
            $this->assertStringContainsString($part, $html);
        }
        $this->assertStringNotContainsString('example.com', $html);
        $this->assertStringContainsString('href="tel:+63281234567"', $html);
        $this->assertStringContainsString('Mon-Fri, 8:00 AM - 5:00 PM', $html);

        config(['atiera.sign_in_support.email' => 'helpdesk@atiera-hotel.ph']);
        $this->assertStringContainsString('href="mailto:helpdesk@atiera-hotel.ph"', view('auth.sign-in-help')->render());

        config(['atiera.sign_in_support' => ['email' => '', 'phone' => '', 'hours' => '']]);
        $html = view('auth.sign-in-help')->render();
        $this->assertStringContainsString('Ask your supervisor for the IT helpdesk contact', $html);
        $this->assertStringContainsString('data-sih-open-request', $html);
    }

    public function test_it_sees_whose_records_a_request_matches_and_that_accounts_state(): void
    {
        $this->travelTo('2026-12-14 18:00:00');
        $this->staff();
        $this->request('r1', ['name' => 'juan  DELA-cruz', 'contact' => ' JUAN@atiera.test', 'ip_address' => '10.0.0.1', 'created_at' => '2026-12-14 17:00:00']);
        $this->request('r2', ['name' => 'Pedro Santos', 'contact' => '+63 917-123-4567', 'ip_address' => '10.0.0.2', 'created_at' => '2026-12-14 17:01:00']);
        $this->request('r3', ['name' => 'Reyes, Ana', 'contact' => 'ana.home@gmail.test', 'ip_address' => '10.0.0.3', 'created_at' => '2026-12-14 17:02:00']);
        $this->request('r4', ['name' => 'Nobody Here', 'contact' => 'nobody@gmail.test', 'ip_address' => '10.0.0.4', 'created_at' => '2026-12-14 17:03:00']);
        $rows = $this->listed();

        $this->assertSame(['tone' => 'success', 'label' => 'Matches Juan Dela Cruz, HR3'], $rows['r1']['identity']);
        $this->assertSame(['Locked until 6:30 PM', 'Last sign-in Dec 10, 2026 8:05 AM'], array_column($rows['r1']['account'], 'label'));
        $this->assertSame([], $rows['r1']['flags']);

        // The phone is Juan's in any format, but the name is someone else's.
        $this->assertSame(['tone' => 'danger', 'label' => "Phone is Juan Dela Cruz's, but the name is different"], $rows['r2']['identity']);
        $this->assertSame(['The phone is on file for someone with another name'], $rows['r2']['flags']);

        // A lock that already ended is not shown; the account being off and the HR status are.
        $this->assertSame(['tone' => 'warning', 'label' => 'Name matches Ana María Reyes, HR3, contact not on file'], $rows['r3']['identity']);
        $this->assertSame(['Disabled', 'Suspended in HR', 'Never signed in'], array_column($rows['r3']['account'], 'label'));

        $this->assertSame(['tone' => 'neutral', 'label' => 'No match'], $rows['r4']['identity']);
        $this->assertSame([[], []], [$rows['r4']['account'], $rows['r4']['flags']]);
    }

    public function test_many_requests_from_one_ip_and_one_contact_from_two_ips_are_flagged(): void
    {
        $this->travelTo('2026-12-14 18:00:00');
        foreach (['a1' => '2026-12-13 20:00:00', 'a2' => '2026-12-14 09:00:00', 'a3' => '2026-12-14 17:00:00'] as $id => $at) {
            $this->request($id, ['name' => 'Some One '.$id, 'contact' => $id.'@gmail.test', 'ip_address' => '10.9.9.9', 'created_at' => $at]);
        }
        $this->request('b1', ['name' => 'Lone Person', 'contact' => 'lone@gmail.test', 'ip_address' => '10.9.9.9', 'created_at' => '2026-12-10 08:00:00']);
        $this->request('c1', ['name' => 'Two Places', 'contact' => 'two@gmail.test', 'ip_address' => '10.1.1.1', 'created_at' => '2026-12-12 08:00:00']);
        $this->request('c2', ['name' => 'Two Places', 'contact' => 'TWO@gmail.test', 'ip_address' => '10.2.2.2', 'created_at' => '2026-12-14 08:00:00']);
        $rows = $this->listed();

        $this->assertSame(['IP 10.9.9.9 sent 3 requests within a day of this one'], $rows['a1']['flags']);
        $this->assertSame(['IP 10.9.9.9 sent 3 requests within a day of this one'], $rows['a3']['flags']);
        $this->assertSame([], $rows['b1']['flags']);
        $this->assertSame(['This email was sent from 2 IPs within 7 days (10.1.1.1, 10.2.2.2)'], $rows['c1']['flags']);
        $this->assertSame(['This email was sent from 2 IPs within 7 days (10.1.1.1, 10.2.2.2)'], $rows['c2']['flags']);
    }

    public function test_the_sender_gets_the_same_reply_whether_or_not_they_match_an_employee(): void
    {
        $this->staff();
        $reply = fn (array $input): string => (string) preg_replace('/SH-\d{6}-[0-9A-F]{6}/', 'SH-#', (string) $this->postJson('/sign-in-help', $input + self::INPUT)->assertOk()->getContent());

        $this->assertSame(
            $reply(['name' => 'Juan Dela Cruz', 'contact' => 'juan@atiera.test']),
            $reply(['name' => 'Nobody Here', 'contact' => 'nobody@gmail.test']),
        );
    }
}
