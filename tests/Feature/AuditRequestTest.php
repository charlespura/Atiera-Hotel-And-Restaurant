<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->withoutVite();
    Schema::create('user_audit_logs', function (Blueprint $table): void {
        $table->string('audit_id', 36)->primary();
        $table->string('actor_user_id', 36)->nullable();
        $table->string('target_user_id', 36)->nullable();
        $table->string('action', 128);
        $table->text('details')->nullable();
        $table->dateTime('created_at')->nullable();
    });
    Route::middleware('web')->match(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], '/core1/audit-probe', fn () => 'ok')->name('core1.probe');
});

it('writes every changing request to the audit trail', function (string $method, string $verb): void {
    $this->call($method, '/core1/audit-probe')->assertOk();

    expect(DB::table('user_audit_logs')->pluck('action')->all())->toBe(["core1.core1.probe.$verb"]);
})->with([['POST', 'submit'], ['PUT', 'update'], ['PATCH', 'update'], ['DELETE', 'delete']]);

it('leaves reading a page out of the audit trail', function (): void {
    $this->get('/core1/audit-probe')->assertOk();

    expect(DB::table('user_audit_logs')->count())->toBe(0);
});
