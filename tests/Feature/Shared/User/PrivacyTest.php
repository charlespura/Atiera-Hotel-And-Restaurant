<?php

namespace Tests\Feature\Shared\User;

use App\Exceptions\RuleViolation;
use App\Hr3\TimeCheck\FaceService;
use App\Shared\User\PrivacyConsents;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class PrivacyTest extends TestCase
{
    private string $url = '/shared/user/privacy';

    private string $root;

    private string $photo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::table('users', fn (Blueprint $t) => $t->string('reference_image')->nullable());
        self::table();
        $this->root = sys_get_temp_dir().'/atiera-privacy-'.bin2hex(random_bytes(4));
        config(['filesystems.disks.private_files.root' => $this->root]);
        File::ensureDirectoryExists($this->root.'/faces');
        $this->photo = 'faces/'.str_repeat('a', 32).'.jpg';
        file_put_contents($this->root.'/'.$this->photo, 'photo');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    /** privacy_consents on SQLite; the other tests that need it call this too. */
    public static function table(): void
    {
        Schema::create('privacy_consents', function (Blueprint $t) {
            $t->increments('consent_id');
            foreach (['user_id', 'notice', 'version', 'decision'] as $column) {
                $t->string($column);
            }
            $t->string('ip_address')->nullable();
            $t->dateTime('decided_at');
        });
    }

    public static function agree(string $userId): void
    {
        DB::table('privacy_consents')->insert(['user_id' => $userId, 'notice' => PrivacyConsents::FACE,
            'version' => PrivacyConsents::VERSIONS[PrivacyConsents::FACE], 'decision' => 'given', 'decided_at' => '2026-12-01 08:00:00']);
    }

    private function signIn(): void
    {
        $this->actingAs(Hr4Schema::user('u-ana'));
        DB::table('users')->where('user_id', 'u-ana')->update(['reference_image' => 'private:'.$this->photo]);
    }

    public function test_the_step_asks_until_both_questions_are_answered(): void
    {
        $this->signIn();
        $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/user/privacy')
            ->where('privacy', ['notice' => true, 'face' => true])->where('notice', null)->where('face', null)->where('history', []));

        $this->from($this->url)->post($this->url, [])->assertSessionHasErrors(['acknowledge', 'face']);
        $this->from($this->url)->post($this->url, ['acknowledge' => false, 'face' => 'yes'])->assertSessionHasErrors('acknowledge');
        $this->from($this->url)->post($this->url, ['acknowledge' => true, 'face' => 'maybe'])->assertSessionHasErrors('face');
        $this->assertDatabaseCount('privacy_consents', 0);

        $this->from($this->url)->post($this->url, ['acknowledge' => true])->assertSessionHasNoErrors();
        $this->get($this->url)->assertInertia(fn (AssertableInertia $page) => $page->where('privacy', ['notice' => false, 'face' => true]));
        $this->from($this->url)->post($this->url, ['face' => 'yes'])->assertRedirect($this->url)->assertSessionHas('success');
        $this->get($this->url)->assertInertia(fn (AssertableInertia $page) => $page->where('privacy', null)
            ->where('notice.decision', 'acknowledged')->where('face.decision', 'given')->has('history', 2));
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'user.privacy.face', 'target_user_id' => 'u-ana']);

        // The same answer again adds nothing.
        $this->post($this->url, ['acknowledge' => true, 'face' => 'yes']);
        $this->assertDatabaseCount('privacy_consents', 2);
    }

    public function test_a_new_version_asks_again(): void
    {
        $this->signIn();
        foreach ([PrivacyConsents::HR_DATA => 'acknowledged', PrivacyConsents::FACE => 'given'] as $notice => $decision) {
            DB::table('privacy_consents')->insert(['user_id' => 'u-ana', 'notice' => $notice, 'version' => '2020-01-01', 'decision' => $decision, 'decided_at' => '2020-01-01 08:00:00']);
        }
        $this->assertSame(['notice' => true, 'face' => true], app(PrivacyConsents::class)->pending('u-ana'));
        $this->assertFalse(app(PrivacyConsents::class)->agreedToFace('u-ana'));
    }

    public function test_only_people_who_agreed_reach_the_face_service(): void
    {
        $this->signIn();
        $sent = fn (): array => array_column(app(FaceService::class)->referenceUsers(), 'user_id');
        $this->assertSame([], $sent());
        $this->post($this->url, ['face' => 'yes']);
        $this->assertSame(['u-ana'], $sent());

        $this->post($this->url, ['face' => 'no']);
        $this->assertSame([], $sent());
        $this->assertSame(['given', 'withdrawn'], DB::table('privacy_consents')->orderBy('consent_id')->pluck('decision')->all());
    }

    public function test_saying_no_deletes_the_reference_photo_and_blocks_a_new_one(): void
    {
        $this->signIn();
        $this->post($this->url, ['face' => 'no']);
        $this->assertDatabaseHas('privacy_consents', ['user_id' => 'u-ana', 'decision' => 'declined']);
        $this->assertNull(DB::table('users')->where('user_id', 'u-ana')->value('reference_image'));
        $this->assertFileDoesNotExist($this->root.'/'.$this->photo);
        $this->expectException(RuleViolation::class);
        app(PrivacyConsents::class)->requireFace('u-ana');
    }

    public function test_a_photo_another_account_still_uses_is_kept(): void
    {
        $this->signIn();
        Hr4Schema::user('u-ben');
        DB::table('users')->where('user_id', 'u-ben')->update(['reference_image' => 'private:'.$this->photo]);
        $this->post($this->url, ['face' => 'no']);
        $this->assertFileExists($this->root.'/'.$this->photo);
    }

    public function test_pages_still_open_before_the_table_is_installed(): void
    {
        $this->signIn();
        Schema::drop('privacy_consents');
        $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('privacy', null)->where('ready', false));
        $this->assertSame([], app(FaceService::class)->referenceUsers());
        $this->from($this->url)->post($this->url, ['face' => 'yes'])->assertRedirect($this->url)->assertSessionHas('danger');
    }

    public function test_a_guest_cannot_answer(): void
    {
        $this->post($this->url, ['face' => 'yes'])->assertRedirect('/index.php');
        $this->assertDatabaseCount('privacy_consents', 0);
    }
}
