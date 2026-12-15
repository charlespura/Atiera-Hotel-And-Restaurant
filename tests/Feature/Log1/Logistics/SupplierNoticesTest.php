<?php

use App\Log1\Logistics\SupplierService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function supplierNoticeTables(): void
{
    DB::connection()->getPdo()->sqliteCreateFunction('NOW', fn () => now()->format('Y-m-d H:i:s'));
    Schema::create('suppliers', function (Blueprint $table): void {
        $table->string('supplier_id')->primary();
        $table->string('name');
        $table->string('tin')->nullable();
        $table->string('status')->default('Pending');
        $table->string('status_note')->nullable();
        $table->string('reviewed_by')->nullable();
        $table->dateTime('reviewed_at')->nullable();
        $table->string('created_by')->nullable();
    });
    Schema::create('purchase_orders', function (Blueprint $table): void {
        $table->string('po_id')->primary();
        $table->string('supplier_id');
        $table->string('status');
    });
    Schema::create('employees', function (Blueprint $table): void {
        $table->string('employee_id')->primary();
        $table->string('user_id')->nullable();
        $table->string('department_id')->nullable();
    });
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
    DB::table('permissions')->insert([['permission_id' => 'p-po', 'name' => 'purchase.order'], ['permission_id' => 'p-sup', 'name' => 'supplier.manage']]);
    DB::table('role_permissions')->insert([['role_id' => 'buyer', 'permission_id' => 'p-po', 'scope' => 'all'], ['role_id' => 'proc', 'permission_id' => 'p-sup', 'scope' => 'all']]);
    foreach (['clerk' => 'proc', 'head' => 'proc', 'buyer-1' => 'buyer'] as $user => $role) {
        DB::table('users')->insert(['user_id' => $user]);
        DB::table('user_roles')->insert(['role_id' => $role, 'user_id' => $user]);
    }
}

it('tells who added a supplier how its review went, and the buyers when open orders are affected', function (): void {
    supplierNoticeTables();
    config(['mail.notifications.realtime' => false]);
    DB::table('suppliers')->insert(['supplier_id' => 's-1', 'name' => 'Bakery Supply', 'tin' => '201-555-999-000', 'created_by' => 'clerk']);
    $service = app(SupplierService::class);
    $notices = fn () => DB::table('notifications')->orderBy('notification_id')->get(['recipient_id', 'source_table', 'title'])->map(fn ($row) => (array) $row)->all();

    $this->actingAs((new App\Models\User)->forceFill(['user_id' => 'head']));
    $service->review('s-1', 'Accredited', '', 'head');
    expect($notices())->toBe([['recipient_id' => 'clerk', 'source_table' => 'suppliers', 'title' => 'Supplier accredited: Bakery Supply']]);

    // saving the same status again sends nothing new
    $service->review('s-1', 'Accredited', '', 'head');
    expect($notices())->toHaveCount(1);

    DB::table('purchase_orders')->insert(['po_id' => 'po-1', 'supplier_id' => 's-1', 'status' => 'Issued']);
    $service->review('s-1', 'Blacklisted', 'Spoiled goods', 'head');
    $last = array_slice($notices(), 1);
    expect($last)->toBe([
        ['recipient_id' => 'clerk', 'source_table' => 'suppliers', 'title' => 'Supplier blacklisted: Bakery Supply'],
        ['recipient_id' => 'buyer-1', 'source_table' => 'suppliers', 'title' => 'Supplier blacklisted: Bakery Supply'],
    ]);
    expect(DB::table('notifications')->where('recipient_id', 'buyer-1')->value('message'))->toContain('Note: Spoiled goods')->toContain('1 open purchase order(s)');

    // the person who added it is not told about their own review
    DB::table('suppliers')->insert(['supplier_id' => 's-2', 'name' => 'Fish Market', 'tin' => '201-111-222-000', 'created_by' => 'head']);
    $service->review('s-2', 'Accredited', '', 'head');
    expect($notices())->toHaveCount(3);
});
