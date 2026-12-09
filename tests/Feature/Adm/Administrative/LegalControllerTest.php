<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    config(['atiera.legacy_bridge' => false]);
    $this->withoutVite();
    Schema::create('roles', fn (Blueprint $t) => [$t->string('role_id'), $t->string('name')]);
    Schema::create('permissions', fn (Blueprint $t) => [$t->string('permission_id'), $t->string('name')]);
    Schema::create('role_permissions', fn (Blueprint $t) => [$t->string('role_id'), $t->string('permission_id'), $t->string('scope')]);
    Schema::create('user_roles', fn (Blueprint $t) => [$t->string('user_id'), $t->string('role_id')]);
    Schema::create('employees', function (Blueprint $t): void {
        $t->string('employee_id');
        $t->string('department_id');
        $t->string('user_id');
        $t->string('first_name');
        $t->string('last_name');
    });
    Schema::create('departments', fn (Blueprint $t) => [$t->string('department_id'), $t->string('name')]);
    Schema::create('hr_configurable_types', function (Blueprint $t): void {
        $t->string('group_key');
        $t->string('name');
        $t->string('behavior_key')->nullable();
        $t->boolean('is_active')->default(true);
        $t->integer('sort_order')->default(0);
    });
    Schema::create('legal_matters', function (Blueprint $t): void {
        $t->string('matter_id')->primary();
        foreach (['type', 'title', 'counterparty', 'reference_no', 'department_id', 'next_action', 'document_id', 'supplier_id', 'owner_name', 'created_by'] as $field) {
            $t->string($field)->nullable();
        }
        foreach (['start_date', 'end_date', 'next_action_date'] as $field) {
            $t->date($field)->nullable();
        }
        $t->decimal('amount', 14, 2)->nullable();
        $t->string('status')->default('Open');
    });
    Schema::create('legal_notes', function (Blueprint $t): void {
        $t->string('note_id')->primary();
        $t->string('matter_id');
        $t->string('note');
        $t->string('created_by_name');
        $t->timestamp('created_at')->useCurrent();
    });
    Schema::create('records_documents', function (Blueprint $t): void {
        $t->string('document_id');
        $t->string('title');
        $t->string('category');
        $t->string('status');
        $t->string('access')->default('All staff');
        $t->string('department_id')->nullable();
    });
    Schema::create('suppliers', fn (Blueprint $t) => [$t->string('supplier_id'), $t->string('name'), $t->string('status')]);
    DB::table('departments')->insert([
        ['department_id' => 'd1', 'name' => 'ADM'],
        ['department_id' => 'd2', 'name' => 'Finance'],
    ]);
    DB::table('hr_configurable_types')->insert([
        ['group_key' => 'legal_type', 'name' => 'Contract', 'behavior_key' => null],
        ['group_key' => 'legal_type', 'name' => 'Case', 'behavior_key' => 'case'],
    ]);
});

function legalPilotUser(string $permission, string $scope): User
{
    DB::table('roles')->insert(['role_id' => 'r1', 'name' => 'Tester']);
    DB::table('permissions')->insert(['permission_id' => 'p1', 'name' => $permission]);
    DB::table('role_permissions')->insert(['role_id' => 'r1', 'permission_id' => 'p1', 'scope' => $scope]);
    DB::table('user_roles')->insert(['user_id' => 'u1', 'role_id' => 'r1']);
    DB::table('employees')->insert([
        'employee_id' => 'e1', 'department_id' => 'd1', 'user_id' => 'u1', 'first_name' => 'Mia', 'last_name' => 'Santos',
    ]);

    return (new User)->forceFill(['user_id' => 'u1', 'is_active' => true, 'username' => 'mia']);
}

test('legal department viewers see only their own department and cannot add items', function () {
    DB::table('legal_matters')->insert([
        ['matter_id' => 'mine', 'title' => 'Renew permit', 'type' => 'Contract', 'department_id' => 'd1', 'end_date' => now()->toDateString()],
        ['matter_id' => 'other', 'title' => 'Finance case', 'type' => 'Case', 'department_id' => 'd2', 'end_date' => now()->toDateString()],
    ]);
    $this->actingAs(legalPilotUser('legal.view', 'department'))
        ->get('/adm/administrative/legal')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('adm/administrative/legal')
            ->has('items', 1)->where('items.0.matter_id', 'mine')->where('items.0.status_label', 'Expires today')
            ->where('canManage', false));
    $this->get('/adm/administrative/legal?id=other')->assertForbidden();
    $this->post('/adm/administrative/legal/matters', ['type' => 'Contract', 'title' => 'Denied'])->assertForbidden();
});

test('legal managers can link a supplier, add notes and close or reopen the matter', function () {
    DB::table('suppliers')->insert(['supplier_id' => 's1', 'name' => 'Example supplier', 'status' => 'Active']);
    $url = '/adm/administrative/legal';
    $this->actingAs(legalPilotUser('legal.manage', 'all'))->post($url . '/matters', [
        'type' => 'Contract', 'title' => 'Equipment maintenance', 'supplier_id' => 's1', 'note' => 'Initial note',
    ])->assertRedirect();
    $matter = DB::table('legal_matters')->first();
    expect($matter->counterparty)->toBe('Example supplier')
        ->and($matter->supplier_id)->toBe('s1');
    $action = $url . '/matters/' . $matter->matter_id;
    $this->from($url . '?id=' . $matter->matter_id)->post($action . '/notes', ['note' => 'Renewal filed'])->assertRedirect();
    $this->post($action . '/status', ['status' => 'Closed'])->assertRedirect();
    $this->get($url)->assertInertia(fn ($page) => $page->has('items', 0));
    $this->get($url . '?closed=1')->assertInertia(fn ($page) => $page->where('items.0.status_label', 'Closed'));
    $this->post($action . '/status', ['status' => 'Open'])->assertRedirect();
    $this->get($url . '?id=' . $matter->matter_id)->assertInertia(fn ($page) => $page->where('view.status', 'Open')->has('notes', 4));
});

test('a record download checks the same department scope for old and new links', function () {
    $disk = Storage::fake('legacy_private');
    config(['filesystems.disks.legacy_private.root' => $disk->path('')]);
    $file = 'records/2026/' . str_repeat('a', 32) . '.pdf';
    $disk->put($file, "%PDF-1.4\n%%EOF\n");
    Schema::create('records_versions', function (Blueprint $t): void {
        $t->string('version_id');
        $t->string('document_id');
        $t->integer('version_no');
        $t->string('file_path');
    });
    DB::table('records_documents')->insert([
        ['document_id' => 'mine', 'title' => 'ADM memo', 'category' => 'Memo', 'status' => 'Active', 'access' => 'Department', 'department_id' => 'd1'],
        ['document_id' => 'other', 'title' => 'Private memo', 'category' => 'Memo', 'status' => 'Active', 'access' => 'Department', 'department_id' => 'd2'],
    ]);
    DB::table('records_versions')->insert([
        ['version_id' => 'one', 'document_id' => 'mine', 'version_no' => 1, 'file_path' => $file],
        ['version_id' => 'two', 'document_id' => 'other', 'version_no' => 1, 'file_path' => $file],
    ]);

    $this->actingAs(legalPilotUser('records.view', 'department'))
        ->get('/adm/administrative/records.php?download=one')
        ->assertRedirect('/adm/administrative/records/downloads/one');
    $this->get('/adm/administrative/records/downloads/one')
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get('/adm/administrative/records/downloads/two')->assertForbidden();
    DB::table('records_documents')->where('document_id', 'mine')->update(['status' => 'Disposed']);
    $this->get('/adm/administrative/records/downloads/one')->assertForbidden();
});
