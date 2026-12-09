<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('audit details hide secrets and mask personal and banking numbers', function () {
    $clean = app(App\Support\Audit\AuditTrail::class)->clean([
        'password' => 'do-not-store',
        'api_key' => 'also-secret',
        'tin_number' => '123-456-789',
        'bank_account' => '001234567890',
        'name' => 'Visible name',
    ]);

    expect($clean['password'])->toBe('[hidden]')
        ->and($clean['api_key'])->toBe('[hidden]')
        ->and($clean['tin_number'])->toBe('••••6789')
        ->and($clean['bank_account'])->toBe('••••7890')
        ->and($clean['name'])->toBe('Visible name');
});

test('audit trail writes to the legacy table shape while keeping added details', function () {
    Schema::create('user_audit_logs', function (Blueprint $table): void {
        $table->string('audit_id', 36)->primary();
        $table->string('actor_user_id', 36)->nullable();
        $table->string('target_user_id', 36)->nullable();
        $table->string('action', 128);
        $table->text('details')->nullable();
        $table->dateTime('created_at')->nullable();
    });
    config(['atiera.audit_retention_days' => 0]);

    $saved = app(App\Support\Audit\AuditTrail::class)->log('leave.request.submit', [
        'password' => 'must-not-persist',
        'employee_name' => 'Alex Example',
    ]);
    $row = DB::table('user_audit_logs')->first();
    $details = json_decode($row->details, true);

    expect($saved)->toBeTrue()
        ->and($row->action)->toBe('leave.request.submit')
        ->and($details['password'])->toBe('[hidden]')
        ->and($details['employee_name'])->toBe('Alex Example')
        ->and($details['_audit']['module'])->toBe('leave')
        ->and($details['_audit']['action_group'])->toBe('update');
});

test('audit details put a size bound on nested data and file payloads', function () {
    $service = app(App\Support\Audit\AuditTrail::class);
    $clean = $service->clean([
        'payload' => 'data:application/pdf;base64,' . str_repeat('A', 3000),
        'nested' => ['one' => ['two' => ['three' => ['four' => ['five' => 'hidden']]]]],
        'items' => range(1, 65),
    ]);

    expect($clean['payload'])->toStartWith('[file data,')
        ->and($clean['nested']['one']['two']['three'])->toBe('[nested data]')
        ->and($clean['items'])->toHaveKey('…');
});
