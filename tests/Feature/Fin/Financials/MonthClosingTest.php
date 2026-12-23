<?php

use App\Core1\Hotel\Folio;
use App\Core1\Hotel\HotelOperations;
use App\Exceptions\RuleViolation;
use App\Fin\Financials\ClosedMonths;
use App\Fin\Financials\JournalPoster;
use App\Fin\Financials\LedgerService;
use App\Fin\Financials\MonthClosing;
use App\Http\Middleware\RequireStepUp;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core1\Hotel\LoyaltySchema;
use Tests\Feature\Fin\Financials\ClosingSchema;
use Tests\Feature\Hr4\Hr4Schema;

/** Closing a month: nothing can be dated in it any more, and what must be done first. */
beforeEach(function (): void {
    $this->withoutVite();
    ClosingSchema::tables();
    $this->clerk = Hr4Schema::user('clerk', ['ledger.view' => 'all', 'ledger.post' => 'all']);
    $this->manager = Hr4Schema::user('manager', ['ledger.view' => 'all', 'ledger.approve' => 'all']);
    $this->actingAs($this->manager);
    $this->closing = app(MonthClosing::class);
});

it('refuses entries in a closed month, and lets later ones through', function (): void {
    ClosingSchema::entry('2026-11-10', 500, account: '1000');
    ClosingSchema::entry('2026-11-20', -200, account: '1000', other: '5900');
    $this->closing->close('2026-11', 'Handed to the accountant', 'manager', '2026-12-23');

    expect(app(ClosedMonths::class)->through())->toBe('2026-11-30')
        ->and(fn () => ClosingSchema::entry('2026-11-30', 100))->toThrow(RuleViolation::class, 'The books are closed up to Nov 30, 2026. Use a date from Dec 1, 2026.')
        ->and(fn () => ClosingSchema::entry('2025-01-05', 100))->toThrow(RuleViolation::class)
        ->and(ClosingSchema::entry('2026-12-01', 100))->toBeString();
    expect((array) DB::table('fin_month_closings')->first())->toMatchArray(['month' => '2026-11', 'action' => 'Closed', 'revenue' => 500, 'expenses' => 200, 'done_by' => 'manager', 'note' => 'Handed to the accountant']);
    $this->assertDatabaseHas('user_audit_logs', ['action' => 'fin.month.close']);
    expect(fn () => $this->closing->close('2026-11', '', 'manager', '2026-12-23'))->toThrow(RuleViolation::class, 'This month is already closed.');
});

it('books a late guest charge on the first open day', function (): void {
    DB::table('hotel_guests')->insert(['guest_id' => 'g1', 'first_name' => 'Ana', 'last_name' => 'Reyes']);
    LoyaltySchema::stay('1', 'g1');
    DB::table('erp_settings')->insert(['setting_key' => ClosedMonths::SETTING, 'value' => '2026-11-30']);
    app(Folio::class)->post(app(HotelOperations::class)->findReservation('1'), 'Room', 'Room 101 · night of Nov 30', 3000, ['source' => 'Room night', 'source_id' => '2026-11-30', 'date' => '2026-11-30']);

    $this->assertDatabaseHas('hotel_folio_items', ['source_id' => '2026-11-30', 'posted_date' => '2026-11-30']); // the guest's bill shows the real night
    $entry = DB::table('fin_journal')->where('source', 'Folio')->first();
    expect($entry->entry_date)->toBe('2026-12-01')->and($entry->description)->toBe('RES-1: Room 101 · night of Nov 30 (dated 2026-11-30)');
});

it('does not post a draft dated in a closed month', function (): void {
    $id = app(LedgerService::class);
    $entry = app(JournalPoster::class)->post('Manual', null, '2026-11-15', 'Accrual', [['account' => '5900', 'debit' => 10, 'credit' => 0], ['account' => '1000', 'debit' => 0, 'credit' => 10]], 'Draft', 'clerk');
    $row = (array) DB::table('fin_journal')->where('entry_id', $entry)->first();
    DB::table('erp_settings')->insert(['setting_key' => ClosedMonths::SETTING, 'value' => '2026-11-30']);
    expect(fn () => $id->post($row, 'manager'))->toThrow(RuleViolation::class, 'The books are closed up to Nov 30, 2026.')
        ->and(DB::table('fin_journal')->where('entry_id', $entry)->value('status'))->toBe('Draft');
});

it('says what stands in the way of closing', function (): void {
    DB::table('hotel_guests')->insert(['guest_id' => 'g1', 'first_name' => 'Ana', 'last_name' => 'Reyes']);
    ClosingSchema::entry('2026-10-10', 500);
    app(JournalPoster::class)->post('Manual', null, '2026-11-15', 'Accrual', [['account' => '5900', 'debit' => 10, 'credit' => 0], ['account' => '1000', 'debit' => 0, 'credit' => 10]], 'Draft', 'clerk');
    // In house from Nov 29 with only the first night on the bill.
    DB::table('hotel_reservations')->insert(['reservation_id' => '1', 'res_no' => 'RES-1', 'guest_id' => 'g1', 'type_id' => 'type-1', 'room_id' => 'room-1', 'arrival' => '2026-11-29', 'departure' => '2026-12-05', 'rate' => 3000, 'status' => 'Checked in']);
    LoyaltySchema::folio('1', 'Room', 3000, 'Room night', '2026-11-29');
    DB::table('rest_orders')->insert(['order_id' => '1', 'order_no' => 'ORD-1', 'outlet_id' => 'out-1', 'order_type' => 'Take-out', 'opened_at' => '2026-11-30 21:00:00']);

    $check = $this->closing->check('2026-11', '2026-12-23');
    expect(array_column($check['blockers'], 'text'))->toBe([
        'Draft entries dated in or before this month: 1. Post or delete them.',
        'Room nights of guests in house not charged yet: 1. Run the night audit for the last day of the month.',
    ])->and(array_column($check['warnings'], 'text'))->toBe([
        '1010 Account 1010 is not matched with the bank up to the end of this month.',
        'Restaurant orders opened by then and still not paid: 1. Their sale will count on the day they are paid.',
    ])->and($check['earlier'])->toBe(1)
        ->and($this->closing->check('2026-12', '2026-12-23')['blockers'][0]['text'])->toBe('This month is not over yet.')
        ->and(fn () => $this->closing->close('2026-11', '', 'manager', '2026-12-23'))->toThrow(RuleViolation::class);

    // Warnings do not stop it.
    DB::table('fin_journal')->where('status', 'Draft')->delete();
    LoyaltySchema::folio('1', 'Room', 3000, 'Room night', '2026-11-30');
    $this->closing->close('2026-11', '', 'manager', '2026-12-23');
    expect(app(ClosedMonths::class)->through())->toBe('2026-11-30');
});

it('opens only the last closed month again, with a reason', function (): void {
    ClosingSchema::entry('2026-10-10', 500, account: '1000');
    $this->closing->close('2026-10', '', 'manager', '2026-12-23');
    $this->closing->close('2026-11', '', 'manager', '2026-12-23');
    expect(fn () => $this->closing->reopen('2026-10', 'Wrong amount', 'manager'))->toThrow(RuleViolation::class, 'Only the last closed month can be opened again.')
        ->and(fn () => $this->closing->reopen('2026-11', ' ', 'manager'))->toThrow(RuleViolation::class);
    $this->closing->reopen('2026-11', 'Wrong amount', 'manager');
    expect(app(ClosedMonths::class)->through())->toBe('2026-10-31')->and(ClosingSchema::entry('2026-11-05', 40))->toBeString();

    $months = collect($this->closing->months('2026-12-23'))->keyBy('month');
    expect($months->keys()->all())->toBe(['2026-12', '2026-11', '2026-10'])
        ->and($months->pluck('status')->all())->toBe(['Current', 'Open', 'Closed'])
        ->and($months['2026-10']['latest_closed'])->toBeTrue()->and($months['2026-10']['revenue'])->toBe(500.0)
        ->and($months['2026-11']['last']['action'])->toBe('Reopened')->and($months['2026-11']['last']['note'])->toBe('Wrong amount');
});

it('shows the page by permission, and asks for the password before closing', function (): void {
    $this->actingAs($this->clerk)->get('/fin/financials/closing')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('fin/financials/closing')->where('tab', 'months')->where('canClose', false)->where('canMatch', true)->has('data.months', 1)->missing('check'));
    $this->post('/fin/financials/closing/close', ['month' => '2026-11'])->assertForbidden();
    $this->actingAs(Hr4Schema::user('nobody'))->get('/fin/financials/closing')->assertForbidden();

    $this->actingAs($this->manager)->post('/fin/financials/closing/close', ['month' => '2026-11']);
    expect(app(ClosedMonths::class)->through())->toBeNull(); // the password was not confirmed
    $this->withoutMiddleware(RequireStepUp::class);
    $this->post('/fin/financials/closing/close', ['month' => date('Y-m', strtotime('first day of last month'))])->assertSessionHas('success');
    expect(app(ClosedMonths::class)->through())->toBe(date('Y-m-t', strtotime('first day of last month')));
    $this->post('/fin/financials/closing/statements', ['account_code' => '1010', 'date_to' => date('Y-m-d'), 'closing_balance' => 0])->assertForbidden();
});
