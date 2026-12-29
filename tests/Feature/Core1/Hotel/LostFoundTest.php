<?php

use App\Core1\Hotel\LostFoundService;
use App\Exceptions\RuleViolation;
use App\Support\ListPage;
use App\Support\Mail\SendGuestEmail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

function lostFoundTables(): void
{
    Schema::create('erp_sequences', function (Blueprint $table): void {
        $table->string('prefix');
        $table->unsignedSmallInteger('year');
        $table->unsignedInteger('last_no')->default(0);
        $table->primary(['prefix', 'year']);
    });
    Schema::create('erp_settings', function (Blueprint $table): void {
        $table->string('setting_key')->primary();
        $table->string('value');
    });
    Schema::create('hr_configurable_types', function (Blueprint $table): void {
        $table->string('type_id')->primary();
        $table->string('group_key');
        $table->string('name');
        $table->string('system_key')->nullable();
        $table->string('behavior_key')->nullable();
        $table->integer('sort_order')->default(0);
        $table->boolean('is_active')->default(true);
    });
    Schema::create('employees', function (Blueprint $table): void {
        $table->string('employee_id')->primary();
        $table->string('user_id')->nullable();
        $table->string('first_name');
        $table->string('last_name');
    });
    Schema::create('hotel_rooms', function (Blueprint $table): void {
        $table->string('room_id')->primary();
        $table->string('room_no');
        $table->integer('floor')->default(1);
        $table->boolean('is_active')->default(true);
    });
    Schema::create('rest_outlets', function (Blueprint $table): void {
        $table->string('outlet_id')->primary();
        $table->string('name');
        $table->boolean('is_active')->default(true);
    });
    Schema::create('hotel_guests', function (Blueprint $table): void {
        $table->string('guest_id')->primary();
        $table->string('first_name');
        $table->string('last_name');
        $table->string('email')->nullable();
        $table->string('phone')->nullable();
    });
    Schema::create('hotel_reservations', function (Blueprint $table): void {
        $table->string('reservation_id')->primary();
        $table->string('res_no')->unique();
        $table->string('guest_id');
        $table->string('room_id')->nullable();
        $table->date('arrival');
        $table->date('departure');
        $table->string('status');
    });
    Schema::create('lost_inquiries', function (Blueprint $table): void {
        $table->string('inquiry_id')->primary();
        $table->string('ref_no')->unique();
        $table->string('source');
        $table->string('guest_name');
        $table->string('email')->nullable();
        $table->string('phone')->nullable();
        $table->string('guest_id')->nullable();
        $table->string('reservation_id')->nullable();
        $table->string('category')->nullable();
        $table->string('description');
        $table->string('lost_place')->nullable();
        $table->date('lost_on')->nullable();
        $table->string('status')->default('Open');
        $table->string('item_id')->nullable();
        $table->string('close_note')->nullable();
        $table->string('created_by')->nullable();
        $table->dateTime('closed_at')->nullable();
        $table->dateTime('created_at')->useCurrent();
    });
    Schema::create('lost_items', function (Blueprint $table): void {
        $table->string('item_id')->primary();
        $table->string('tag_no')->unique();
        $table->string('category');
        $table->string('behavior')->default('standard');
        $table->string('description');
        $table->string('found_area');
        $table->string('room_id')->nullable();
        $table->string('outlet_id')->nullable();
        $table->string('found_place')->nullable();
        $table->dateTime('found_at');
        $table->string('found_by_employee_id')->nullable();
        $table->string('reported_by');
        $table->string('photo_path')->nullable();
        $table->string('notes')->nullable();
        $table->string('status')->default('Reported');
        $table->string('storage_location')->nullable();
        $table->string('seal_no')->nullable();
        $table->string('second_custodian')->nullable();
        $table->decimal('cash_amount', 12, 2)->nullable();
        $table->string('fin_receipt_no')->nullable();
        $table->string('received_by')->nullable();
        $table->dateTime('received_at')->nullable();
        $table->date('hold_until')->nullable();
        $table->string('inquiry_id')->nullable();
        $table->string('claim_code_hash')->nullable();
        $table->string('release_method')->nullable();
        $table->string('claimant_name')->nullable();
        $table->string('claimant_id_type')->nullable();
        $table->string('authorization_path')->nullable();
        $table->string('ship_address')->nullable();
        $table->string('courier')->nullable();
        $table->string('tracking_no')->nullable();
        $table->string('released_by')->nullable();
        $table->dateTime('released_at')->nullable();
        $table->string('disposal_reason')->nullable();
        $table->string('disposal_proposed_by')->nullable();
        $table->dateTime('disposal_proposed_at')->nullable();
        $table->string('disposal_method')->nullable();
        $table->string('disposal_witness')->nullable();
        $table->string('disposed_by')->nullable();
        $table->dateTime('disposed_at')->nullable();
        $table->dateTime('updated_at')->useCurrent();
    });
    Schema::create('lost_item_events', function (Blueprint $table): void {
        $table->string('event_id')->primary();
        $table->string('item_id');
        $table->string('action');
        $table->string('note')->nullable();
        $table->string('user_id')->nullable();
        $table->dateTime('created_at')->useCurrent();
    });

    DB::table('hr_configurable_types')->insert([
        ['type_id' => 'cat-val', 'group_key' => 'lost_item_category', 'name' => 'Jewelry', 'behavior_key' => 'valuable', 'is_active' => 1],
        ['type_id' => 'cat-std', 'group_key' => 'lost_item_category', 'name' => 'Umbrella', 'behavior_key' => 'standard', 'is_active' => 1],
        ['type_id' => 'id-pass', 'group_key' => 'visitor_id_type', 'name' => 'Passport', 'behavior_key' => null, 'is_active' => 1],
    ]);
    DB::table('hotel_rooms')->insert(['room_id' => 'rm-101', 'room_no' => '101', 'floor' => 1, 'is_active' => 1]);
}

it('preserves legacy lost and found redirects with query parameters', function (): void {
    $this->get('/core1/hotel/lost-found.php?tab=inquiries')
        ->assertStatus(308)
        ->assertRedirect('/core1/hotel/lost-found?tab=inquiries');
});

it('tracks lost item custody from report to match and claim-code pickup', function (): void {
    lostFoundTables();
    $service = app(LostFoundService::class);
    $me = ['user_id' => 'desk-1', 'employee_id' => 'emp-1', 'name' => 'Desk Clerk'];

    $item = $service->report($me, true, [
        'category' => 'Jewelry',
        'description' => 'Gold watch',
        'found_area' => 'Room',
        'room_id' => 'rm-101',
        'found_at' => date('Y-m-d\TH:i', strtotime('-1 hour')),
    ], null);

    $service->receive($item, $me, [
        'storage_location' => 'Main Safe',
        'seal_no' => 'SEAL-09',
        'second_custodian' => 'Ana Supervisor',
    ]);

    $inquiry = $service->createInquiry([
        'guest_name' => 'Elena Cruz',
        'phone' => '09171234567',
        'email' => '',
        'category' => 'Jewelry',
        'description' => 'Left gold watch in room 101',
    ], 'Phone', $me);

    $stored = $service->find((string) $item['item_id']);
    $code = $service->match($stored, $inquiry, $me);
    expect($code)->toHaveLength(6);

    $matched = $service->find((string) $item['item_id']);
    expect(fn () => $service->release($matched, $me, [
        'method' => 'Pickup',
        'claim_code' => 'WRONG1',
        'claimant_name' => 'Elena Cruz',
        'claimant_id_type' => 'Passport',
    ], null))->toThrow(RuleViolation::class, 'claim code');

    $note = $service->release($matched, $me, [
        'method' => 'Pickup',
        'claim_code' => $code,
        'claimant_name' => 'Elena Cruz',
        'claimant_id_type' => 'Passport',
    ], null);

    expect($note)->toContain('Elena Cruz');
    expect($service->find((string) $item['item_id'])['status'])->toBe('Claimed');
    expect($service->findInquiry((string) $inquiry['inquiry_id'])['status'])->toBe('Resolved');
});

it('prevents the disposal proposer from approving their own disposal', function (): void {
    lostFoundTables();
    $service = app(LostFoundService::class);
    $proposer = ['user_id' => 'desk-1', 'employee_id' => 'emp-1', 'name' => 'Desk Clerk'];
    $approver = ['user_id' => 'mgr-1', 'employee_id' => 'emp-2', 'name' => 'Manager'];

    $item = $service->report($proposer, true, [
        'category' => 'Umbrella',
        'description' => 'Black folding umbrella',
        'found_area' => 'Other',
        'found_place' => 'Lobby',
        'found_at' => date('Y-m-d\TH:i', strtotime('-2 hours')),
    ], null);
    $service->receive($item, $proposer, ['storage_location' => 'Shelf A1']);

    $stored = $service->find((string) $item['item_id']);
    $service->proposeDisposal($stored, $proposer, 'Damaged beyond use');

    $forDisposal = $service->find((string) $item['item_id']);
    expect(fn () => $service->decideDisposal($forDisposal, $proposer, false, 'Destroy', 'Witness', ''))
        ->toThrow(RuleViolation::class, 'proposed this disposal');

    $result = $service->decideDisposal($forDisposal, $approver, false, 'Destroy', 'Witness', 'Broken frame');
    expect($result)->toBe('destroy');
    expect($service->find((string) $item['item_id'])['status'])->toBe('Disposed');
});

function lostFoundNoticeTables(): void
{
    Schema::table('employees', fn (Blueprint $table) => $table->string('department_id')->nullable());
    Schema::create('users', function (Blueprint $table): void {
        $table->string('user_id')->primary();
        $table->boolean('is_active')->default(true);
    });
    foreach (['roles' => ['role_id'], 'permissions' => ['permission_id', 'name'], 'role_permissions' => ['role_id', 'permission_id', 'scope'], 'user_roles' => ['role_id', 'user_id']] as $name => $columns) {
        Schema::create($name, function (Blueprint $table) use ($columns): void {
            foreach ($columns as $column) {
                $table->string($column);
            }
        });
    }
    Schema::create('notifications', function (Blueprint $table): void {
        $table->increments('notification_id');
        foreach (['recipient_role', 'recipient_id', 'department_id', 'source_table', 'source_id', 'title', 'message'] as $column) {
            $table->string($column)->nullable();
        }
        $table->boolean('is_enabled')->default(true);
        $table->boolean('needs_action')->default(false);
    });
    DB::table('permissions')->insert(['permission_id' => 'p-manage', 'name' => 'lostfound.manage']);
    foreach (['desk-1', 'mgr-1'] as $user) {
        DB::table('users')->insert(['user_id' => $user]);
        DB::table('user_roles')->insert(['role_id' => 'lf', 'user_id' => $user]);
    }
    DB::table('role_permissions')->insert(['role_id' => 'lf', 'permission_id' => 'p-manage', 'scope' => 'all']);
}

it('tells the Lost & Found team about new reports, claim decisions and holds about to end', function (): void {
    lostFoundTables();
    lostFoundNoticeTables();
    config(['mail.notifications.realtime' => false]);
    $service = app(LostFoundService::class);
    $desk = ['user_id' => 'desk-1', 'employee_id' => 'emp-1', 'name' => 'Desk Clerk'];
    $manager = ['user_id' => 'mgr-1', 'employee_id' => 'emp-2', 'name' => 'Manager'];
    $notices = fn (string $title) => DB::table('notifications')->where('title', 'like', $title.'%')->pluck('recipient_id')->sort()->values()->all();

    $item = $service->report($desk, true, ['category' => 'Umbrella', 'description' => 'Red umbrella', 'found_area' => 'Other', 'found_place' => 'Lobby', 'found_at' => date('Y-m-d\TH:i', strtotime('-1 hour'))], null);
    expect($notices('Found item to receive'))->toBe(['desk-1', 'mgr-1']);
    $service->receive($item, $desk, ['storage_location' => 'Shelf A1']);

    // claim filed at the desk: the team hears; the person filing is told what became of it
    $this->actingAs((new App\Models\User)->forceFill(['user_id' => 'desk-1']));
    $inquiry = $service->createInquiry(['guest_name' => 'Elena Cruz', 'phone' => '09171234567', 'email' => '', 'category' => 'Umbrella', 'description' => 'Red umbrella'], 'Phone', $desk);
    expect($notices('Guest lost an item'))->toBe(['mgr-1']);

    $this->actingAs((new App\Models\User)->forceFill(['user_id' => 'mgr-1']));
    $service->match($service->find((string) $item['item_id']), $inquiry, $manager);
    expect($notices('Lost item claim matched'))->toBe(['desk-1']);
    $service->unmatch($service->find((string) $item['item_id']), $manager, 'Different umbrella');
    expect($notices('Lost item claim not matched'))->toBe(['desk-1']);
    $service->closeInquiry($service->findInquiry((string) $inquiry['inquiry_id']), 'Checked all shelves');
    expect(DB::table('notifications')->where('title', 'like', 'Lost item claim closed%')->value('message'))->toContain('the item was not found. Note: Checked all shelves');

    // hold ends in 2 days: told once, however often the daily job runs
    DB::table('lost_items')->where('item_id', $item['item_id'])->update(['hold_until' => date('Y-m-d', strtotime('+2 days'))]);
    expect($service->warnExpiring())->toBe(1);
    expect($service->warnExpiring())->toBe(0);
    expect($notices('Hold ends soon'))->toBe(['desk-1']);
});

it('emails the guest from the queue at every step, and never puts a claim code in a staff note', function (): void {
    lostFoundTables();
    Queue::fake([SendGuestEmail::class]);
    $service = app(LostFoundService::class);
    $me = ['user_id' => 'desk-1', 'employee_id' => 'emp-1', 'name' => 'Desk Clerk'];
    $item = $service->report($me, true, ['category' => 'Jewelry', 'description' => 'Gold watch', 'found_area' => 'Other', 'found_place' => 'Lobby', 'found_at' => date('Y-m-d\TH:i', strtotime('-1 hour'))], null);
    $service->receive($item, $me, ['storage_location' => 'Main Safe', 'seal_no' => 'SEAL-09', 'second_custodian' => 'Ana Supervisor']);
    $file = fn (string $lost) => $service->createInquiry(['guest_name' => 'Elena Cruz', 'phone' => '09171234567', 'email' => 'elena@example.com', 'category' => 'Jewelry', 'description' => $lost], 'Phone', $me);
    $inquiry = $file('Gold watch');
    expect($service->match($service->find((string) $item['item_id']), $inquiry, $me))->toBeNull() // null: the code is on its way by email
        ->and($service->resendCode($service->find((string) $item['item_id']), $me))->toBeNull();
    $service->release($service->find((string) $item['item_id']), $me, ['method' => 'Courier', 'courier' => 'LBC', 'tracking_no' => 'T-1', 'ship_address' => 'Quezon City'], null);
    $service->closeInquiry($file('Silver ring'), 'Not here');

    $emails = Queue::pushed(SendGuestEmail::class);
    $ref = $inquiry['ref_no'];
    expect($emails->take(4)->pluck('subject')->all())->toBe(["We received your report ($ref)", "We found your item ($ref)", "Your new claim code ($ref)", "Your item is on its way ($ref)"])
        ->and($emails->last()->subject)->toStartWith('About your lost item')->and($emails->pluck('to')->unique()->all())->toBe(['elena@example.com'])
        ->and($emails->pluck('topic')->all())->toBe([null, 'claim-code:'.$item['item_id'], 'claim-code:'.$item['item_id'], null, null, null]);
    foreach ($emails as $email) {
        expect($email->ifNotSent->permission)->toBe('lostfound.manage')->and($email->ifNotSent->title)->toStartWith('Guest email not sent: LQ-');
        if (preg_match('/ is ([A-Z2-9]{6})\./', $email->html, $code)) {
            expect($email->ifNotSent->message)->not->toContain($code[1])->toContain('send a new claim code');
        }
    }
});

it('shows all finished items and inquiries closed as not found, by status, page and search', function (): void {
    lostFoundTables();
    foreach (range(1, 55) as $n) {
        DB::table('lost_items')->insert([
            'item_id' => "i-$n", 'tag_no' => sprintf('LF-%04d', $n), 'category' => 'Umbrella', 'description' => $n === 1 ? 'Red umbrella' : 'Umbrella', 'found_area' => 'Lobby',
            'found_at' => '2023-01-01 08:00:00', 'reported_by' => 'u-1', 'status' => $n === 55 ? 'In storage' : ($n % 2 ? 'Claimed' : 'Disposed'),
            'updated_at' => now()->subYears(3)->addMinutes($n),
        ]);
    }
    foreach (['Open', 'Not found', 'Not found'] as $n => $status) {
        DB::table('lost_inquiries')->insert(['inquiry_id' => "q-$n", 'ref_no' => "LQ-$n", 'source' => 'Front desk', 'guest_name' => "Guest $n", 'description' => 'Wallet', 'status' => $status, 'created_at' => now()->addMinutes($n)]);
    }
    $lostFound = app(LostFoundService::class);

    $second = $lostFound->history('', new ListPage(page: 2));
    expect([$second['total'], $second['pages'], array_column($second['rows'], 'tag_no')])->toBe([54, 2, ['LF-0004', 'LF-0003', 'LF-0002', 'LF-0001']])
        ->and($lostFound->historyCounts())->toBe(['Claimed' => 27, 'Disposed' => 27])
        ->and($lostFound->history('Disposed', new ListPage)['total'])->toBe(27)
        ->and(array_column($lostFound->history('', new ListPage('red'))['rows'], 'tag_no'))->toBe(['LF-0001'])
        ->and($lostFound->history('In storage', new ListPage)['total'])->toBe(54);
    expect(array_column($lostFound->closedInquiries(new ListPage)['rows'], 'ref_no'))->toBe(['LQ-2', 'LQ-1'])
        ->and(array_column($lostFound->inquiries(), 'ref_no'))->toBe(['LQ-0']);
});
