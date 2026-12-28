<?php

use App\Core2\Restaurant\BillPapers;
use App\Core2\Restaurant\PosService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core1\Hotel\LoyaltySchema;
use Tests\Feature\Hr4\Hr4Schema;

/** The papers of the POS: the bill, the receipt and the room slip say what was saved and posted, and every copy counts. */
beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    config(['atiera.data_key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    LoyaltySchema::hotelAndRestaurant();
    DB::table('rest_menu_items')->insert(['menu_item_id' => 'drink-1', 'name' => 'Calamansi juice', 'category' => 'Drinks', 'kind' => 'Beverage', 'price' => 120, 'is_available' => 1]);
    DB::table('rest_tables')->insert(['table_id' => 't1', 'outlet_id' => 'out-1', 'name' => 'T1']);
    DB::table('erp_settings')->insert([
        ['setting_key' => 'employer_name', 'value' => 'ATIERA Hotel & Restaurant'],
        ['setting_key' => 'employer_address', 'value' => '123 Sample Avenue'],
        ['setting_key' => 'employer_tin', 'value' => '000-123-456-00000'],
    ]);
    $this->actingAs(Hr4Schema::user('waiter', ['pos.use' => 'all']));
    $this->post('/core2/restaurant/pos/open', ['outlet_id' => 'out-1', 'order_type' => 'Dine-in', 'table_id' => 't1', 'covers' => 4]);
    $this->order = (string) DB::table('rest_orders')->value('order_id');
    $this->url = '/core2/restaurant/pos/'.$this->order;
    $this->post("$this->url/lines", ['dishes' => [['menu_item_id' => 'dish-1', 'qty' => 2], ['menu_item_id' => 'drink-1', 'qty' => 2]]]);
});

/** @return array<string, mixed> the paper that comes back to the page after pressing Print */
function printed(string $url): array
{
    test()->post("$url/print")->assertRedirect();

    return app(BillPapers::class)->paper((string) session('pos_print')) ?? [];
}

/** @param array<string, mixed> $paper what the printed rows add up to */
function addedUp(array $paper): float
{
    $order = $paper['order'];
    $sum = array_sum(array_map(floatval(...), array_column($paper['dishes'], 'amount'))) + (float) $order['service_charge'];
    foreach (['discount', 'benefit_vat', 'benefit_discount', 'points_discount'] as $less) {
        $sum -= (float) $order[$less];
    }

    return round($sum, 2);
}

/** The output VAT of every posted entry (each test has one sale). */
function outputVat(): float
{
    return round((float) DB::table('fin_journal_lines')->where('account_code', '2200')->sum(DB::raw('credit - debit')), 2);
}

it('prints the bill before payment, and marks the second copy as a reprint', function (): void {
    // The same dish sent earlier and ordered again is one row; a voided dish is not on the paper.
    $this->post("$this->url/send");
    $this->post("$this->url/lines", ['dishes' => [['menu_item_id' => 'dish-1', 'qty' => 1]]]);
    $drink = DB::table('rest_order_lines')->where('menu_item_id', 'drink-1')->value('line_id');
    $this->post("$this->url/lines/$drink/void", ['reason' => 'Spilled', 'manager_username' => 'boss', 'manager_pin' => '246810']);

    $bill = printed($this->url);
    expect($bill)->toMatchArray(['paper' => 'Bill', 'copy' => 1, 'vat' => null, 'payments' => [], 'people' => []])
        ->and($bill['hotel'])->toBe(['name' => 'ATIERA Hotel & Restaurant', 'address' => '123 Sample Avenue', 'tin' => '000-123-456-00000'])
        ->and($bill['dishes'])->toHaveCount(1)->and((int) $bill['dishes'][0]['qty'])->toBe(3)
        ->and($bill['order'])->toMatchArray(['table_name' => 'T1', 'total' => '3300.00'])
        ->and(addedUp($bill))->toBe(3300.0)
        ->and(printed($this->url)['copy'])->toBe(2);
    expect(DB::table('rest_orders')->value('status'))->toBe('Open')->and(DB::table('fin_journal')->count())->toBe(0);
});

it('prints the receipt with the payment, the change and the VAT of the books', function (): void {
    $this->post("$this->url/discount", ['kind' => 'amount', 'value' => 100, 'reason' => 'Late dish']);
    printed($this->url);
    $this->post("$this->url/pay", ['method' => 'Cash', 'tendered' => 3000])->assertSessionHasNoErrors();

    $receipt = printed($this->url);
    $total = (float) DB::table('rest_orders')->value('total');
    // Its first copy, although the bill was printed before.
    expect($receipt)->toMatchArray(['paper' => 'Receipt', 'copy' => 1])
        ->and($receipt['payments'])->toBe([['method' => 'Cash', 'reference' => null, 'amount' => $total, 'received' => 3000.0, 'change' => round(3000 - $total, 2)]])
        ->and(addedUp($receipt))->toBe($total)
        ->and($receipt['vat'])->toBe(outputVat())->toBeGreaterThan(0.0);
});

it('prints the senior discount with the name and a masked ID number', function (): void {
    $this->post("$this->url/senior-pwd", ['sharing' => 4, 'people' => [['kind' => 'Senior citizen', 'full_name' => 'Lola Santos', 'id_no' => 'QC-2020-12345']]])->assertSessionHasNoErrors();
    $this->post("$this->url/pay", ['method' => 'Card', 'reference' => 'APPR-77'])->assertSessionHasNoErrors();

    $receipt = printed($this->url);
    expect($receipt['people'])->toHaveCount(1)
        ->and($receipt['people'][0])->toMatchArray(['kind' => 'Senior citizen', 'full_name' => 'Lola Santos'])
        ->and($receipt['people'][0]['id_no'])->toEndWith('2345')->not->toContain('QC')
        ->and($receipt['payments'][0])->toMatchArray(['method' => 'Card', 'reference' => 'APPR-77', 'change' => 0.0])
        ->and((float) $receipt['order']['benefit_discount'])->toBeGreaterThan(0.0)
        ->and(addedUp($receipt))->toBe((float) DB::table('rest_orders')->value('total'))
        ->and($receipt['vat'])->toBe(outputVat());
});

it('prints the points the guest used', function (): void {
    $member = LoyaltySchema::member(points: 1000);
    DB::table('rest_orders')->update(['member_id' => $member['member_id']]);
    $this->app['env'] = 'local'; // shows the code instead of emailing it
    $code = app(PosService::class)->sendPointsCode((array) app(PosService::class)->order($this->order), 200, 'waiter');
    $this->app['env'] = 'testing';
    $this->post("$this->url/points", ['code' => $code])->assertSessionHasNoErrors();
    $this->post("$this->url/pay", ['method' => 'E-wallet', 'reference' => 'GC-1']);

    $receipt = printed($this->url);
    expect((int) $receipt['order']['points_used'])->toBe(200)
        ->and(addedUp($receipt))->toBe((float) DB::table('rest_orders')->value('total'))
        ->and($receipt['vat'])->toBe(outputVat());
});

it('prints a slip to sign when the bill goes on a room', function (): void {
    DB::table('hotel_guests')->insert(['guest_id' => 'g1', 'first_name' => 'Ana', 'last_name' => 'Reyes']);
    LoyaltySchema::stay('1', 'g1');
    $this->post("$this->url/room", ['reservation_id' => '1'])->assertSessionHasNoErrors();

    $slip = printed($this->url);
    expect($slip)->toMatchArray(['paper' => 'Room slip', 'copy' => 1, 'payments' => []])
        ->and($slip['order'])->toMatchArray(['room_no' => '101', 'guest_name' => 'Ana Reyes'])
        ->and(addedUp($slip))->toBe((float) DB::table('hotel_folio_items')->where('kind', 'Restaurant')->value('amount'))
        ->and($slip['vat'])->toBe(outputVat())->toBeGreaterThan(0.0);
});

it('gives the paper to the page once, and records who printed each copy', function (): void {
    $this->post("$this->url/print");
    $page = '/core2/restaurant/pos?order='.$this->order;
    $this->get($page)->assertInertia(fn (AssertableInertia $page) => $page->where('paper.paper', 'Bill')->where('paper.copy', 1));
    $this->get($page)->assertInertia(fn (AssertableInertia $page) => $page->where('paper', null));

    // A supervisor who does not take orders can open the bill, so they can print it too.
    $this->actingAs(Hr4Schema::user('head', ['pos.supervise' => 'all']))->post("$this->url/print")->assertSessionHasNoErrors();
    expect(DB::table('rest_bill_prints')->orderBy('copy_no')->pluck('printed_by', 'copy_no')->all())->toBe([1 => 'waiter', 2 => 'head'])
        ->and(DB::table('user_audit_logs')->where('action', 'core2.order.print')->count())->toBe(2);
});

it('prints nothing for people without the POS, an empty order or a voided one', function (): void {
    $this->actingAs(Hr4Schema::user('cook', ['kitchen.use' => 'all']))->post("$this->url/print")->assertForbidden();

    $this->actingAs(Hr4Schema::user('waiter2', ['pos.use' => 'all']));
    $this->post('/core2/restaurant/pos/gone/print')->assertSessionHas('danger', 'Order not found.');
    $this->post('/core2/restaurant/pos/open', ['outlet_id' => 'out-1', 'order_type' => 'Take-out']);
    $empty = DB::table('rest_orders')->where('order_type', 'Take-out')->value('order_id');
    $this->post("/core2/restaurant/pos/$empty/print")->assertSessionHas('danger', 'The order has nothing to bill.');
    $this->post("$this->url/void", ['reason' => 'Left', 'manager_username' => 'boss', 'manager_pin' => '246810']);
    $this->post("$this->url/print")->assertSessionHas('danger', 'A voided order cannot be printed.');
    expect(DB::table('rest_bill_prints')->count())->toBe(0);
});
