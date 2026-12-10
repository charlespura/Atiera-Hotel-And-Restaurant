<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function hr1RecognitionTables(): void
{
    Schema::create('users', function (Blueprint $table): void {
        $table->string('user_id')->primary();
        $table->string('username');
        $table->string('email')->nullable();
        $table->text('password_hash')->nullable();
        $table->boolean('is_active')->default(true);
        $table->boolean('is_verified')->default(false);
        $table->dateTime('created_at')->nullable();
        $table->string('created_by')->nullable();
    });
    Schema::create('roles', function (Blueprint $table): void {
        $table->string('role_id')->primary();
        $table->string('name');
    });
    Schema::create('permissions', function (Blueprint $table): void {
        $table->string('permission_id')->primary();
        $table->string('name')->unique();
    });
    Schema::create('role_permissions', function (Blueprint $table): void {
        $table->string('role_id');
        $table->string('permission_id');
        $table->string('scope');
        $table->primary(['role_id', 'permission_id']);
    });
    Schema::create('user_roles', function (Blueprint $table): void {
        $table->string('user_id');
        $table->string('role_id');
        $table->primary(['user_id', 'role_id']);
    });
    Schema::create('departments', function (Blueprint $table): void {
        $table->string('department_id')->primary();
        $table->string('name');
    });
    Schema::create('employees', function (Blueprint $table): void {
        $table->string('employee_id')->primary();
        $table->string('user_id')->nullable();
        $table->string('department_id')->nullable();
        $table->string('first_name');
        $table->string('last_name');
        $table->unsignedTinyInteger('status')->default(1);
    });
    Schema::create('hr_configurable_types', function (Blueprint $table): void {
        $table->string('type_id')->primary();
        $table->string('group_key');
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->integer('sort_order')->default(0);
        $table->unique(['group_key', 'name']);
    });
    Schema::create('recognitions', function (Blueprint $table): void {
        $table->string('recognition_id')->primary();
        $table->string('from_employee_id');
        $table->string('to_employee_id');
        $table->string('badge');
        $table->string('message', 500);
        $table->boolean('is_hidden')->default(false);
        $table->dateTime('created_at')->useCurrent();
    });
    Schema::create('notifications', function (Blueprint $table): void {
        $table->id();
        foreach (['recipient_role', 'recipient_id', 'department_id', 'source_table', 'source_id', 'title', 'message'] as $field) {
            $table->string($field)->nullable();
        }
        $table->boolean('is_enabled')->default(true);
        $table->boolean('needs_action')->default(false);
        $table->dateTime('created_at')->useCurrent();
    });
    Schema::create('notification_department_status', function (Blueprint $table): void {
        $table->string('department')->primary();
        $table->boolean('is_enabled')->default(true);
    });

    DB::table('departments')->insert([
        ['department_id' => 'recognition-d1', 'name' => 'Front Office'],
        ['department_id' => 'recognition-d2', 'name' => 'Kitchen'],
    ]);
    DB::table('hr_configurable_types')->insert([
        ['type_id' => 'badge-team', 'group_key' => 'recognition_badge', 'name' => 'Team Player', 'is_active' => true, 'sort_order' => 10],
        ['type_id' => 'badge-service', 'group_key' => 'recognition_badge', 'name' => 'Service Star', 'is_active' => true, 'sort_order' => 20],
        ['type_id' => 'badge-retired', 'group_key' => 'recognition_badge', 'name' => 'Retired badge', 'is_active' => false, 'sort_order' => 30],
    ]);
}

function hr1RecognitionUser(string $id, string $departmentId, array $permissions = []): User
{
    DB::table('users')->insert([
        'user_id' => $id,
        'username' => $id,
        'email' => $id.'@example.test',
        'is_active' => true,
    ]);
    $roleId = 'role-'.$id;
    DB::table('roles')->insert(['role_id' => $roleId, 'name' => 'Test '.$id]);
    DB::table('user_roles')->insert(['user_id' => $id, 'role_id' => $roleId]);
    DB::table('employees')->insert([
        'employee_id' => 'employee-'.$id,
        'user_id' => $id,
        'department_id' => $departmentId,
        'first_name' => ucfirst($id),
        'last_name' => 'Tester',
    ]);

    foreach ($permissions as $name => $scope) {
        $permissionId = DB::table('permissions')->where('name', $name)->value('permission_id');
        if ($permissionId === null) {
            $permissionId = 'permission-'.substr(sha1($name), 0, 16);
            DB::table('permissions')->insert(['permission_id' => $permissionId, 'name' => $name]);
        }
        DB::table('role_permissions')->insert([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'scope' => $scope,
        ]);
    }

    return (new User)->forceFill(['user_id' => $id, 'username' => $id, 'is_active' => true]);
}

function hr1RecognitionPost(string $id, string $from, string $to, bool $hidden = false, ?string $createdAt = null): void
{
    DB::table('recognitions')->insert([
        'recognition_id' => $id,
        'from_employee_id' => $from,
        'to_employee_id' => $to,
        'badge' => 'Team Player',
        'message' => 'Thank you for your help.',
        'is_hidden' => $hidden,
        'created_at' => $createdAt ?? now()->toDateTimeString(),
    ]);
}

beforeEach(function (): void {
    hr1RecognitionTables();
});

test('employees can recognize another active coworker and notify them', function (): void {
    $sender = hr1RecognitionUser('recognition-sender', 'recognition-d1', ['recognition.post' => 'all']);
    $recipient = hr1RecognitionUser('recognition-recipient', 'recognition-d2');

    $this->actingAs($sender)->get('/hr1/recognition/wall')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('hr1/recognition/wall')
            ->where('canModerate', false)
            ->has('employees', 1)
            ->where('employees.0.value', 'employee-recognition-recipient')
            ->where('badges', ['Team Player', 'Service Star'])
            ->has('posts', 0));

    $this->from('/hr1/recognition/wall')->post('/hr1/recognition/wall', [
        'action' => 'post',
        'to_employee_id' => 'employee-recognition-recipient',
        'badge' => 'Team Player',
        'message' => '  Thanks for covering my shift yesterday.  ',
    ])->assertRedirect('/hr1/recognition/wall')
        ->assertSessionHas('success', 'Recognition posted. Thank you for appreciating your co-worker!');

    $post = DB::table('recognitions')->sole();
    $notice = DB::table('notifications')->sole();
    expect($post->from_employee_id)->toBe('employee-recognition-sender')
        ->and($post->to_employee_id)->toBe('employee-recognition-recipient')
        ->and($post->message)->toBe('Thanks for covering my shift yesterday.')
        ->and($notice->recipient_id)->toBe($recipient->user_id)
        ->and($notice->source_table)->toBe('recognitions')
        ->and($notice->source_id)->toBe($post->recognition_id);

    $this->from('/hr1/recognition/wall')->post('/hr1/recognition/wall', [
        'action' => 'post', 'to_employee_id' => 'employee-recognition-sender',
        'badge' => 'Team Player', 'message' => 'You cannot recognize yourself.',
    ])->assertSessionHas('danger', 'Recognize a co-worker, not yourself.');
    $this->from('/hr1/recognition/wall')->post('/hr1/recognition/wall', [
        'action' => 'post', 'to_employee_id' => 'employee-recognition-recipient',
        'badge' => 'Retired badge', 'message' => 'This badge is no longer active.',
    ])->assertSessionHas('danger', 'Choose a badge and write at least a short message (10+ characters).');
    $this->from('/hr1/recognition/wall')->post('/hr1/recognition/wall', [
        'action' => 'post', 'to_employee_id' => 'employee-recognition-recipient',
        'badge' => 'Team Player', 'message' => '    short    ',
    ])->assertSessionHas('danger', 'Choose a badge and write at least a short message (10+ characters).');
    expect(DB::table('recognitions')->count())->toBe(1);
});

test('moderators can hide and restore posts while the wall and leaderboard omit hidden and old posts', function (): void {
    $author = hr1RecognitionUser('recognition-author', 'recognition-d1', ['recognition.post' => 'all']);
    $moderator = hr1RecognitionUser('recognition-moderator', 'recognition-d1', [
        'recognition.post' => 'all',
        'recognition.moderate' => 'all',
    ]);
    hr1RecognitionUser('recognition-recipient', 'recognition-d2');

    hr1RecognitionPost('recognition-visible', 'employee-recognition-author', 'employee-recognition-recipient');
    hr1RecognitionPost('recognition-hidden', 'employee-recognition-author', 'employee-recognition-recipient', true);
    hr1RecognitionPost(
        'recognition-old',
        'employee-recognition-author',
        'employee-recognition-recipient',
        false,
        now()->subDays(91)->toDateTimeString(),
    );

    $this->actingAs($author)->get('/hr1/recognition/wall')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('posts', 2)
            ->has('leaders', 1)
            ->where('leaders.0.count', 1)
            ->where('canModerate', false));
    $this->actingAs($moderator)->get('/hr1/recognition/wall')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('posts', 3)
            ->where('canModerate', true)
            ->where('canManageBadges', true));

    $this->actingAs($author)->post('/hr1/recognition/wall', ['action' => 'hide', 'id' => 'recognition-visible'])
        ->assertForbidden();
    $this->actingAs($moderator)->from('/hr1/recognition/wall')->post('/hr1/recognition/wall', [
        'action' => 'hide', 'id' => 'recognition-visible',
    ])->assertRedirect('/hr1/recognition/wall')->assertSessionHas('info', 'Post hidden.');
    expect((bool) DB::table('recognitions')->where('recognition_id', 'recognition-visible')->value('is_hidden'))->toBeTrue();

    $this->actingAs($author)->get('/hr1/recognition/wall')
        ->assertInertia(fn ($page) => $page->has('posts', 1));
    $this->actingAs($moderator)->from('/hr1/recognition/wall')->post('/hr1/recognition/wall', [
        'action' => 'show', 'id' => 'recognition-visible',
    ])->assertSessionHas('info', 'Post visible again.');
    expect((bool) DB::table('recognitions')->where('recognition_id', 'recognition-visible')->value('is_hidden'))->toBeFalse();

    $this->actingAs($author)->get('/hr1/recognition/wall.php?tab=wall')
        ->assertRedirect('/hr1/recognition/wall?tab=wall');
    $viewer = hr1RecognitionUser('recognition-viewer', 'recognition-d1');
    $this->actingAs($viewer)->get('/hr1/recognition/wall')->assertForbidden();
});
