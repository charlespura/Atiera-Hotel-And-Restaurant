<?php

namespace Tests\Feature\Shared\User;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class SettingTest extends TestCase
{
    private string $base = '/shared/user/setting';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::table('users', fn (Blueprint $t) => $t->boolean('two_factor_enabled')->default(false));
        Schema::create('employee_discord', function (Blueprint $t) {
            $t->string('employee_id')->primary();
            $t->string('discord_id');
            $t->string('username')->nullable();
        });
        Schema::create('chatbot_review_items', function (Blueprint $t) {
            $t->string('review_id')->primary();
            $t->string('user_id');
            $t->string('reason');
            $t->text('question');
            $t->string('status')->default('New');
            $t->dateTime('created_at');
            $t->dateTime('expires_at');
        });
        $this->travelTo('2026-12-12 10:00:00');
    }

    public function test_the_page_shows_two_factor_shared_answers_and_discord(): void
    {
        $user = Hr4Schema::user('u-ana');
        DB::table('users')->where('user_id', 'u-ana')->update(['two_factor_enabled' => 1]);
        DB::table('employees')->insert(['employee_id' => 'e-ana', 'user_id' => 'u-ana', 'first_name' => 'Ana', 'last_name' => 'Reyes']);
        DB::table('employee_discord')->insert(['employee_id' => 'e-ana', 'discord_id' => '123', 'username' => 'ana#1']);
        DB::table('chatbot_review_items')->insert([
            ['review_id' => 'r1', 'user_id' => 'u-ana', 'reason' => 'wrong', 'question' => str_repeat('a', 130), 'created_at' => '2026-12-10 09:00:00', 'expires_at' => '2027-03-10 09:00:00'],
            ['review_id' => 'r2', 'user_id' => 'u-ana', 'reason' => 'wrong', 'question' => 'Old', 'created_at' => '2026-09-01 09:00:00', 'expires_at' => '2026-11-30 09:00:00'],
            ['review_id' => 'r3', 'user_id' => 'u-other', 'reason' => 'wrong', 'question' => 'Not mine', 'created_at' => '2026-12-11 09:00:00', 'expires_at' => '2027-03-11 09:00:00'],
        ]);
        $this->actingAs($user);

        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/user/setting')
            ->where('twoFactor', true)->where('reviewReady', true)->where('hasEmployee', true)->where('discord.username', 'ana#1')
            ->has('shared', 1)->where('shared.0.review_id', 'r1')->where('shared.0.question', str_repeat('a', 119).'…'));
        $this->assertDatabaseMissing('chatbot_review_items', ['review_id' => 'r2']);

        $this->post($this->base, ['action' => 'delete_chatbot_shared'])->assertRedirect($this->base)->assertSessionHas('success', 'Deleted the answer you shared.');
        $this->assertDatabaseMissing('chatbot_review_items', ['review_id' => 'r1']);
        $this->assertDatabaseHas('chatbot_review_items', ['review_id' => 'r3']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'chatbot.review_shared_deleted', 'actor_user_id' => 'u-ana']);

        $this->post($this->base, ['action' => 'disconnect_discord'])->assertSessionHas('success', 'Discord account disconnected successfully.');
        $this->assertDatabaseMissing('employee_discord', ['employee_id' => 'e-ana']);
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('discord', null)->has('shared', 0));
        $this->get($this->base.'.php')->assertStatus(308)->assertRedirect($this->base);
    }

    public function test_accounts_without_an_employee_record_cannot_link_discord(): void
    {
        Schema::drop('chatbot_review_items');
        $this->actingAs(Hr4Schema::user('u-sys'));
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('twoFactor', false)->where('reviewReady', false)->where('hasEmployee', false)->where('discord', null)->has('shared', 0));
        $this->post($this->base, ['action' => 'disconnect_discord'])->assertForbidden();
        $this->get($this->base.'/discord-connect')->assertForbidden();
    }
}
