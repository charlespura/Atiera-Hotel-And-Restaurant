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
}
