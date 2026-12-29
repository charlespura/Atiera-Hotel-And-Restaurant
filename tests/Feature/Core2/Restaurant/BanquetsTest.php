<?php

use App\Core2\Restaurant\BanquetService;
use App\Exceptions\RuleViolation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Hr4\Hr4Schema;

function banquetsSchema(): void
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
    Hr4Schema::access();
    Schema::create('facilities', function (Blueprint $table): void {
        $table->string('facility_id')->primary();
        $table->string('name');
        $table->string('type');
        $table->integer('capacity')->nullable();
        $table->boolean('is_active')->default(true);
    });
    Schema::create('facility_reservations', function (Blueprint $table): void {
        $table->string('reservation_id')->primary();
        $table->string('facility_id');
        $table->string('employee_id');
        $table->string('purpose');
        $table->dateTime('start_at');
        $table->dateTime('end_at');
        $table->integer('attendees')->default(1);
        $table->string('status');
        $table->string('requested_by')->nullable();
        $table->string('reviewed_by')->nullable();
        $table->dateTime('reviewed_at')->nullable();
        $table->string('review_note')->nullable();
    });
    Schema::create('fin_accounts', function (Blueprint $table): void {
        $table->string('account_code')->primary();
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->boolean('is_cash')->default(false);
    });
    Schema::create('fin_customers', function (Blueprint $table): void {
        $table->string('customer_id')->primary();
        $table->string('code')->unique();
        $table->string('name');
        $table->string('type')->default('Individual');
        $table->string('contact_person')->nullable();
        $table->string('email')->nullable();
        $table->string('phone')->nullable();
        $table->integer('terms_days')->default(0);
        $table->boolean('is_active')->default(true);
    });
    Schema::create('fin_collections', function (Blueprint $table): void {
        $table->string('collection_id')->primary();
        $table->string('receipt_no')->unique();
        $table->string('customer_id');
        $table->date('received_date');
        $table->decimal('amount', 12, 2);
        $table->string('method');
        $table->string('reference_no')->nullable();
        $table->string('deposit_account');
        $table->string('notes')->nullable();
        $table->string('received_by')->nullable();
    });
    Schema::create('fin_invoices', function (Blueprint $table): void {
        $table->string('invoice_id')->primary();
        $table->string('invoice_no')->unique();
        $table->string('customer_id');
        $table->date('invoice_date');
        $table->date('due_date');
        $table->string('description');
        $table->string('source');
        $table->string('source_id');
        $table->decimal('net_amount', 12, 2);
        $table->decimal('vat_amount', 12, 2);
        $table->decimal('total', 12, 2);
        $table->decimal('paid_amount', 12, 2)->default(0);
        $table->string('status')->default('Unpaid');
        $table->string('created_by')->nullable();
    });
    Schema::create('fin_invoice_lines', function (Blueprint $table): void {
        $table->string('line_id')->primary();
        $table->string('invoice_id');
        $table->string('description');
        $table->string('account_code');
        $table->string('department_id')->nullable();
        $table->decimal('amount', 12, 2);
    });
    Schema::create('fin_journal', function (Blueprint $table): void {
        $table->string('entry_id')->primary();
        $table->string('entry_no')->unique();
        $table->date('entry_date');
        $table->string('description');
        $table->string('source');
        $table->string('source_id')->nullable();
        $table->string('status');
        $table->string('created_by')->nullable();
        $table->string('approved_by')->nullable();
        $table->dateTime('posted_at')->nullable();
        $table->unique(['source', 'source_id']);
    });
    Schema::create('fin_journal_lines', function (Blueprint $table): void {
        $table->string('line_id')->primary();
        $table->string('entry_id');
        $table->string('account_code');
        $table->string('department_id')->nullable();
        $table->decimal('debit', 14, 2)->default(0);
        $table->decimal('credit', 14, 2)->default(0);
        $table->string('memo')->nullable();
    });
    Schema::create('rest_events', function (Blueprint $table): void {
        $table->string('event_id')->primary();
        $table->string('event_no')->unique();
        $table->string('customer_id');
        $table->string('contact_name')->nullable();
        $table->string('contact_phone')->nullable();
        $table->string('event_name');
        $table->string('event_type');
        $table->date('event_date');
        $table->time('start_time');
        $table->time('end_time');
        $table->string('facility_id');
        $table->integer('pax');
        $table->string('package')->nullable();
        $table->decimal('price_per_head', 12, 2);
        $table->decimal('other_charges', 12, 2)->default(0);
        $table->decimal('service_charge', 12, 2)->default(0);
        $table->decimal('service_charge_net', 12, 2)->default(0);
        $table->decimal('total', 12, 2);
        $table->decimal('deposit_required', 12, 2)->default(0);
        $table->decimal('deposit_paid', 12, 2)->default(0);
        $table->string('status')->default('Inquiry');
        $table->string('facility_reservation_id')->nullable();
        $table->string('invoice_id')->nullable();
        $table->string('coordinator_id')->nullable();
        $table->text('notes')->nullable();
        $table->string('created_by')->nullable();
    });

    DB::table('fin_accounts')->insert([
        ['account_code' => '1000', 'name' => 'Cash on hand', 'is_active' => 1, 'is_cash' => 1],
        ['account_code' => '1010', 'name' => 'Main bank', 'is_active' => 1, 'is_cash' => 1],
        ['account_code' => '1110', 'name' => 'AR city ledger', 'is_active' => 1, 'is_cash' => 0],
        ['account_code' => '2170', 'name' => 'Service charge payable', 'is_active' => 1, 'is_cash' => 0],
        ['account_code' => '2200', 'name' => 'Output VAT', 'is_active' => 1, 'is_cash' => 0],
        ['account_code' => '2300', 'name' => 'Guest deposits', 'is_active' => 1, 'is_cash' => 0],
        ['account_code' => '4200', 'name' => 'Banquet revenue', 'is_active' => 1, 'is_cash' => 0],
        ['account_code' => '4900', 'name' => 'Other income', 'is_active' => 1, 'is_cash' => 0],
    ]);
    DB::table('hr_configurable_types')->insert([
        'type_id' => 'evt-corp',
        'group_key' => 'banquet_event_type',
        'name' => 'Corporate Seminar',
        'behavior_key' => 'Corporate',
        'is_active' => 1,
    ]);
    DB::table('facilities')->insert([
        'facility_id' => 'hall-1',
        'name' => 'Grand Ballroom',
        'type' => 'Hall',
        'capacity' => 200,
        'is_active' => 1,
    ]);
}

it('preserves legacy banquets redirect with query parameters', function (): void {
    $this->get('/core2/restaurant/banquets.php?tab=tobill')
        ->assertStatus(308)
        ->assertRedirect('/core2/restaurant/banquets?tab=tobill');
});

it('books hall on confirm, prevents double-booking, records deposit, and bills banquet', function (): void {
    banquetsSchema();
    $service = app(BanquetService::class);
    $me = ['user_id' => 'user-1', 'employee_id' => 'emp-1'];
    $today = date('Y-m-d');

    $fields = $service->fields([
        'event_name' => 'Annual Gala',
        'event_type' => 'Corporate Seminar',
        'facility_id' => 'hall-1',
        'event_date' => $today,
        'start_time' => '18:00',
        'end_time' => '22:00',
        'pax' => '100',
        'price_per_head' => '1000',
        'other_charges' => '0',
    ]);
    [$id1] = $service->create($fields, ['new_customer' => 'Acme Corp'], $me);
    [$id2] = $service->create($fields, ['new_customer' => 'Beta Inc'], $me);

    $evt1 = $service->find($id1);
    $service->confirm($evt1, $me);

    $evt2 = $service->find($id2);
    expect(fn () => $service->confirm($evt2, $me))->toThrow(RuleViolation::class, 'booked then');

    $evt1 = $service->find($id1);
    [$receipt, $dep] = $service->deposit($evt1, 50000.00, 'Bank transfer', '1010', 'BPI-999', $me);
    expect($receipt)->toStartWith('OR-');
    expect($dep)->toBe(50000.0);

    $evt1 = $service->find($id1);
    [$invoiceNo, $total] = $service->complete($evt1, 100, 0.0, $me);
    expect($invoiceNo)->toStartWith('SI-');
    expect($total)->toBe(100000.0);

    $evt1 = $service->find($id1);
    expect($evt1['status'])->toBe('Completed');
    expect($evt1['invoice_status'])->toBe('Partially paid');
    expect((float) $evt1['invoice_balance'])->toBe(50000.0);
});

it('releases hall and handles deposit on banquet cancellation', function (): void {
    banquetsSchema();
    $service = app(BanquetService::class);
    $me = ['user_id' => 'user-1', 'employee_id' => 'emp-1'];

    $fields = $service->fields([
        'event_name' => 'Board Dinner',
        'event_type' => 'Corporate Seminar',
        'facility_id' => 'hall-1',
        'event_date' => date('Y-m-d', strtotime('+3 days')),
        'start_time' => '19:00',
        'end_time' => '22:00',
        'pax' => '20',
        'price_per_head' => '1500',
    ]);
    [$id] = $service->create($fields, ['new_customer' => 'Delta Co'], $me);
    $evt = $service->find($id);
    $service->confirm($evt, $me);

    $evt = $service->find($id);
    $service->deposit($evt, 10000.00, 'Cash', '1000', '', $me);

    $evt = $service->find($id);
    $kept = $service->cancel($evt, 'Postponed', true, '1010', $me);
    expect($kept)->toBeFalse();
    expect(DB::table('facility_reservations')->where('reservation_id', $evt['facility_reservation_id'])->value('status'))->toBe('Cancelled');
    expect($service->find($id)['status'])->toBe('Cancelled');
});

/** A confirmed event held today, 100 guests at 1,000 each. */
function confirmedBanquet(): string
{
    $service = app(BanquetService::class);
    $me = ['user_id' => 'user-1', 'employee_id' => 'emp-1'];
    [$id] = $service->create($service->fields([
        'event_name' => 'Reyes Wedding', 'event_type' => 'Corporate Seminar', 'facility_id' => 'hall-1', 'event_date' => date('Y-m-d'),
        'start_time' => '18:00', 'end_time' => '22:00', 'pax' => '100', 'price_per_head' => '1000',
    ]), ['new_customer' => 'Ana Reyes'], $me);
    $service->confirm($service->find($id), $me);

    return $id;
}

it('records a deposit once when the same form is sent twice', function (): void {
    banquetsSchema();
    $service = app(BanquetService::class);
    $me = ['user_id' => 'user-1', 'employee_id' => 'emp-1'];
    $id = confirmedBanquet();
    $key = '11111111-1111-4111-8111-111111111111';
    $opened = $service->find($id); // both presses start from the page as it was

    $first = $service->deposit($opened, 10000, 'Cash', '1000', '', $me, $key);
    expect($service->deposit($opened, 10000, 'Cash', '1000', '', $me, $key))->toBe($first)
        ->and(DB::table('fin_collections')->count())->toBe(1)
        ->and(DB::table('fin_journal')->where('source', 'Collection')->count())->toBe(1)
        ->and((float) $service->find($id)['deposit_paid'])->toBe(10000.0);

    // A real second deposit of the same amount comes from a new form.
    $service->deposit($opened, 10000, 'Cash', '1000', '', $me, '22222222-2222-4222-8222-222222222222');
    expect(DB::table('fin_collections')->count())->toBe(2)
        ->and((float) $service->find($id)['deposit_paid'])->toBe(20000.0);
});

it('bills an event once, with every deposit taken before the bill', function (): void {
    banquetsSchema();
    $service = app(BanquetService::class);
    $me = ['user_id' => 'user-1', 'employee_id' => 'emp-1'];
    $id = confirmedBanquet();
    $key = '11111111-1111-4111-8111-111111111111';
    $opened = $service->find($id);
    [$receipt] = $service->deposit($opened, 10000, 'Cash', '1000', '', $me, $key);

    [$invoiceNo, , $deposit] = $service->complete($opened, 100, 0.0, $me);
    expect($deposit)->toBe(10000.0)
        ->and(fn () => $service->complete($opened, 100, 0.0, $me))->toThrow(RuleViolation::class, "already billed as $invoiceNo")
        ->and(DB::table('fin_invoices')->count())->toBe(1)
        ->and(DB::table('fin_journal')->where('source', 'Sales invoice')->count())->toBe(1)
        ->and((float) $service->find($id)['invoice_balance'])->toBe(90000.0);

    // The deposit form sent again after the bill still answers with its receipt; a new deposit is refused.
    expect($service->deposit($opened, 10000, 'Cash', '1000', '', $me, $key)[0])->toBe($receipt)
        ->and(fn () => $service->deposit($opened, 500, 'Cash', '1000', '', $me))->toThrow(RuleViolation::class, 'Only an open event');
});

it('answers a double click on the page with one receipt and one invoice', function (): void {
    banquetsSchema();
    $id = confirmedBanquet();
    $this->actingAs(Hr4Schema::user('coordinator', ['banquet.manage' => 'all']));
    $url = "/core2/restaurant/banquets/$id";
    $form = ['amount' => 10000, 'method' => 'Cash', 'cash_account' => '1000', 'form_key' => '11111111-1111-4111-8111-111111111111'];

    $this->post("$url/deposit", ['form_key' => null] + $form)->assertSessionHasErrors('form_key');
    $this->post("$url/deposit", $form)->assertSessionHas('success');
    $receipt = DB::table('fin_collections')->value('receipt_no');
    $this->post("$url/deposit", $form)->assertSessionHas('success', fn (string $message): bool => str_contains($message, $receipt));
    $this->assertDatabaseCount('fin_collections', 1);

    $this->post("$url/complete", ['final_pax' => 100])->assertSessionHas('success');
    $invoiceNo = DB::table('fin_invoices')->value('invoice_no');
    $this->post("$url/complete", ['final_pax' => 100])->assertSessionHas('danger', "This event is already billed as $invoiceNo.");
    $this->assertDatabaseCount('fin_invoices', 1);
});

it('saves a new inquiry once, and books and cancels an event once', function (): void {
    banquetsSchema();
    $service = app(BanquetService::class);
    $me = ['user_id' => 'user-1', 'employee_id' => 'emp-1'];
    $this->actingAs(Hr4Schema::user('coordinator', ['banquet.manage' => 'all']));
    DB::table('employees')->insert(['employee_id' => 'emp-2', 'user_id' => 'coordinator', 'first_name' => 'Cora', 'last_name' => 'Diaz']);
    $form = [
        'new_customer' => 'Ana Reyes', 'event_name' => 'Reyes Wedding', 'event_type' => 'Corporate Seminar', 'facility_id' => 'hall-1', 'event_date' => date('Y-m-d'),
        'start_time' => '18:00', 'end_time' => '22:00', 'pax' => 100, 'price_per_head' => 1000, 'form_key' => '11111111-1111-4111-8111-111111111111',
    ];
    $base = '/core2/restaurant/banquets';
    $this->post($base, ['form_key' => null] + $form)->assertSessionHasErrors('form_key');
    $this->post($base, $form)->assertSessionHas('success');
    $this->post($base, $form)->assertSessionHas('success')->assertRedirect("$base?id=".$form['form_key']);
    $this->assertDatabaseCount('rest_events', 1);
    $this->assertDatabaseCount('fin_customers', 1);

    $opened = $service->find($form['form_key']); // the page as it was before each press
    $url = "$base/".$form['form_key'];
    $this->post("$url/confirm")->assertSessionHas('success');
    $this->post("$url/confirm")->assertSessionHas('danger', 'This event is already confirmed.');
    expect(fn () => $service->confirm($opened, $me))->toThrow(RuleViolation::class, 'already confirmed');
    $this->assertDatabaseCount('facility_reservations', 1);

    // A page opened before the booking and the deposit still releases the hall and refunds everything held.
    $service->deposit($opened, 10000, 'Cash', '1000', '', $me);
    $service->cancel($opened, 'Postponed', true, '1010', $me);
    expect(fn () => $service->cancel($opened, 'Postponed', true, '1010', $me))->toThrow(RuleViolation::class, 'already cancelled')
        ->and(DB::table('facility_reservations')->value('status'))->toBe('Cancelled')
        ->and((float) DB::table('fin_journal_lines')->where('memo', 'Refund')->sum('credit'))->toBe(10000.0);
});
