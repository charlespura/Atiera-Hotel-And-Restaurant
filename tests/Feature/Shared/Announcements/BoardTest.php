<?php

namespace Tests\Feature\Shared\Announcements;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class BoardTest extends TestCase
{
    private string $base = '/shared/announcements/board';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::shared();
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$p) => implode('', array_map(fn ($v) => (string) $v, $p)));
        Schema::create('hr_configurable_types', function (Blueprint $t) {
            $t->string('type_id')->primary();
            $t->string('group_key');
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->integer('sort_order')->default(0);
        });
        Schema::create('announcements', function (Blueprint $t) {
            $t->string('announcement_id')->primary();
            $t->string('title');
            $t->text('body');
            $t->string('category')->default('Announcement');
            $t->string('department_id')->nullable();
            $t->boolean('requires_ack')->default(false);
            $t->string('attachment_path')->nullable();
            $t->date('expires_on')->nullable();
            $t->string('status')->default('Published');
            $t->string('posted_by');
            $t->string('posted_by_name');
            $t->dateTime('published_at')->useCurrent();
        });
        Schema::create('announcement_acknowledgments', function (Blueprint $t) {
            $t->string('announcement_id');
            $t->string('employee_id');
            $t->dateTime('acknowledged_at')->useCurrent();
            $t->primary(['announcement_id', 'employee_id']);
        });
        DB::table('hr_configurable_types')->insert([
            ['type_id' => 't1', 'group_key' => 'announcement_category', 'name' => 'Announcement', 'is_active' => 1, 'sort_order' => 1],
            ['type_id' => 't2', 'group_key' => 'announcement_category', 'name' => 'Policy', 'is_active' => 1, 'sort_order' => 2],
            ['type_id' => 't3', 'group_key' => 'announcement_category', 'name' => 'Old', 'is_active' => 0, 'sort_order' => 3],
        ]);
        DB::table('departments')->insert([['department_id' => 'd1', 'name' => 'Kitchen'], ['department_id' => 'd2', 'name' => 'Hotel']]);
        foreach ([['u-hr', 'd2', 'Hana', 'Rivera'], ['u-mgr', 'd1', 'Mia', 'Manager'], ['u-cook', 'd1', 'Cy', 'Cook'], ['u-desk', 'd2', 'Dee', 'Desk']] as [$u, $d, $f, $l]) {
            DB::table('employees')->insert(['employee_id' => 'e-'.$u, 'user_id' => $u, 'department_id' => $d, 'first_name' => $f, 'last_name' => $l, 'status' => '1']);
        }
    }

    public function test_hr_posts_a_policy_to_everyone_and_people_acknowledge_it(): void
    {
        $this->actingAs(Hr4Schema::user('u-hr', ['announcement.manage' => 'all']));
        foreach (['u-mgr', 'u-cook', 'u-desk'] as $u) {
            Hr4Schema::user($u);
        }
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/announcements/board')
            ->where('manageScope', 'all')->where('categories', ['Announcement', 'Policy'])->has('departments', 2));

        $this->post($this->base, ['action' => 'post', 'title' => 'x', 'body' => 'y', 'category' => 'Old'])
            ->assertSessionHas('danger', 'Choose an active announcement type.');
        $this->post($this->base, ['action' => 'post', 'title' => ' ', 'body' => 'y', 'category' => 'Policy'])
            ->assertSessionHas('danger', 'Enter a title and the message.');
        $this->post($this->base, ['action' => 'post', 'title' => 'Uniform policy', 'body' => 'Wear the new uniform.', 'category' => 'Policy', 'requires_ack' => '1', 'expires_on' => 'nope'])
            ->assertRedirect($this->base)->assertSessionHas('success', 'Posted. 3 people were notified.');
        $id = DB::table('announcements')->value('announcement_id');
        $this->assertDatabaseHas('announcements', ['title' => 'Uniform policy', 'department_id' => null, 'requires_ack' => 1, 'expires_on' => null, 'posted_by' => 'u-hr']);
        $this->assertSame(3, DB::table('notifications')->where('source_table', 'announcements')->count());
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'u-cook', 'title' => 'Policy: Uniform policy', 'message' => 'Please read it and click "I have read this".']);

        $this->actingAs(User::findOrFail('u-cook'));
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('manageScope', null)->has('feed', 1)
            ->where('feed.0.acknowledged_at', null)->where('feed.0.has_attachment', false)->missing('feed.0.attachment_path')->has('managed', 0));
        $this->post($this->base, ['action' => 'ack', 'announcement_id' => $id])->assertSessionHas('success', 'Thank you. Your acknowledgment was recorded.');
        $this->post($this->base, ['action' => 'ack', 'announcement_id' => $id])->assertSessionHas('success');
        $this->assertSame(1, DB::table('announcement_acknowledgments')->count());
        $this->post($this->base, ['action' => 'post', 'title' => 'x', 'body' => 'y', 'category' => 'Policy'])->assertForbidden();
        $this->get($this->base.'?report='.$id)->assertForbidden();

        $this->actingAs(User::findOrFail('u-hr'));
        $this->get($this->base.'?report='.$id)->assertInertia(fn (AssertableInertia $page) => $page->has('report.people', 4)
            ->where('report.forEveryone', true)->where('report.people.0.name', 'Cy Cook')->whereNot('report.people.0.acknowledged_at', null)
            ->where('report.people.1.acknowledged_at', null));
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('managed.0.acks', 1)->where('managed.0.audience', 4));
    }

    public function test_a_manager_posts_only_to_their_department_and_archives(): void
    {
        $this->actingAs(Hr4Schema::user('u-mgr', ['announcement.manage' => 'department']));
        foreach (['u-cook', 'u-desk'] as $u) {
            Hr4Schema::user($u);
        }
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('manageScope', 'department')->has('departments', 0));
        $this->post($this->base, ['action' => 'post', 'title' => 'Kitchen cleaning', 'body' => "Deep clean\n on Friday.", 'category' => 'Announcement', 'department_id' => 'd2'])
            ->assertSessionHas('success', 'Posted. 1 people were notified.');
        $this->assertDatabaseHas('announcements', ['title' => 'Kitchen cleaning', 'department_id' => 'd1']);
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'u-cook', 'message' => 'Deep clean on Friday.']);
        $id = DB::table('announcements')->value('announcement_id');

        // Someone in another department neither sees nor acknowledges it.
        $this->actingAs(User::findOrFail('u-desk'));
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->has('feed', 0));
        $this->post($this->base, ['action' => 'ack', 'announcement_id' => $id])->assertSessionHas('warning', 'This announcement is not addressed to you.');
        $this->post($this->base, ['action' => 'archive', 'announcement_id' => $id])->assertForbidden();

        $this->actingAs(User::findOrFail('u-mgr'));
        $this->post($this->base, ['action' => 'archive', 'announcement_id' => $id])->assertSessionHas('info', 'Archived. It no longer shows to employees.');
        $this->assertDatabaseHas('announcements', ['announcement_id' => $id, 'status' => 'Archived']);
        $this->actingAs(User::findOrFail('u-cook'));
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->has('feed', 0));
    }

    public function test_the_attachment_opens_only_for_its_audience(): void
    {
        $private = sys_get_temp_dir().'/announce-test-'.bin2hex(random_bytes(4));
        config(['filesystems.disks.legacy_private.root' => $private]);
        $file = 'announcements/2026/'.str_repeat('c', 32).'.pdf';
        File::ensureDirectoryExists(dirname($private.'/'.$file));
        File::put($private.'/'.$file, '%PDF-1.4 policy');
        DB::table('announcements')->insert(['announcement_id' => 'a1', 'title' => 'Kitchen rules', 'body' => 'b', 'department_id' => 'd1', 'attachment_path' => $file, 'posted_by' => 'u-hr', 'posted_by_name' => 'HR']);

        $this->actingAs(Hr4Schema::user('u-cook'));
        $response = $this->get($this->base.'?file=a1')->assertOk();
        $this->assertStringContainsString('Kitchen-rules.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('feed.0.has_attachment', true));
        $this->actingAs(Hr4Schema::user('u-desk'));
        $this->get($this->base.'?file=a1')->assertForbidden();
        $this->get('/shared/announcements/board.php?file=a1')->assertRedirect($this->base.'?file=a1')->assertStatus(308);
        File::deleteDirectory($private);
    }
}
