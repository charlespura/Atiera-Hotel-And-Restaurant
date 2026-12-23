<?php

use App\Core2\Restaurant\PosService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core1\Hotel\LoyaltySchema;
use Tests\Feature\Hr4\Hr4Schema;

/** Taking an order at the POS: dishes tapped one after another, changed before they are sent, and what each page visit brings back. */
beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    LoyaltySchema::hotelAndRestaurant();
    DB::table('rest_menu_items')->insert([['menu_item_id' => 'dish-2', 'name' => 'Halo-halo', 'category' => 'Desserts', 'kind' => 'Food', 'price' => 150, 'is_available' => 1],
        ['menu_item_id' => 'dish-3', 'name' => 'Lechon', 'category' => 'Mains', 'kind' => 'Food', 'price' => 900, 'is_available' => 0]]);
    DB::table('rest_tables')->insert(['table_id' => 't1', 'outlet_id' => 'out-1', 'name' => 'T1']);
    $this->actingAs(Hr4Schema::user('waiter', ['pos.use' => 'all']));
    $this->post('/core2/restaurant/pos/open', ['outlet_id' => 'out-1', 'order_type' => 'Dine-in', 'table_id' => 't1', 'covers' => 3]);
    $this->order = (string) DB::table('rest_orders')->value('order_id');
    $this->url = '/core2/restaurant/pos/'.$this->order;
});

/** @return array<string, int> dish => quantity of the lines on the order */
function dishesOn(string $order): array
{
    return array_column(array_map(fn (array $line): array => [$line['name'].($line['notes'] ? ' ('.$line['notes'].')' : '').($line['sent_at'] ? ' sent' : ''), (int) $line['qty']], app(PosService::class)->lines($order)), 1, 0);
}

it('adds several dishes at once, and taps on the same dish to one line', function (): void {
    $this->post("$this->url/lines", ['dishes' => [['menu_item_id' => 'dish-1', 'qty' => 2], ['menu_item_id' => 'dish-2', 'qty' => 1]]])->assertRedirect('/core2/restaurant/pos?outlet=out-1&order='.$this->order);
    $this->post("$this->url/lines", ['dishes' => [['menu_item_id' => 'dish-1', 'qty' => 1], ['menu_item_id' => 'dish-1', 'qty' => 1, 'notes' => 'no peanuts']]]);
    expect(dishesOn($this->order))->toEqualCanonicalizing(['Kare-kare' => 3, 'Halo-halo' => 1, 'Kare-kare (no peanuts)' => 1]);

    // What went to the kitchen stays as it is: more of the same becomes a new line.
    $this->post("$this->url/send")->assertSessionHas('success', '3 dish(es) sent to the kitchen.');
    $this->post("$this->url/lines", ['dishes' => [['menu_item_id' => 'dish-1', 'qty' => 1]]]);
    expect(dishesOn($this->order))->toHaveKey('Kare-kare sent', 3)->toHaveKey('Kare-kare', 1)
        ->and((float) app(PosService::class)->order($this->order)['subtotal'])->toBe(5150.0);
});

it('adds nothing when one of the dishes is sold out', function (): void {
    $this->post("$this->url/lines", ['dishes' => [['menu_item_id' => 'dish-1', 'qty' => 1], ['menu_item_id' => 'dish-3', 'qty' => 1]]])->assertSessionHas('danger', 'That dish is not available.');
    $this->post("$this->url/lines", ['dishes' => []])->assertSessionHasErrors('dishes');
    $this->post("$this->url/lines", ['dishes' => [['menu_item_id' => 'dish-1', 'qty' => 51]]])->assertSessionHasErrors('dishes.0.qty');
    expect(dishesOn($this->order))->toBe([]);
});

it('changes the quantity and the note until the dish is sent', function (): void {
    $this->post("$this->url/lines", ['dishes' => [['menu_item_id' => 'dish-1', 'qty' => 1], ['menu_item_id' => 'dish-2', 'qty' => 1]]]);
    $line = fn (string $dish): string => (string) DB::table('rest_order_lines')->where('menu_item_id', $dish)->value('line_id');
    $this->post("$this->url/lines/".$line('dish-1'), ['qty' => 4, 'notes' => 'extra bagoong']);
    $this->post("$this->url/lines/".$line('dish-2'), ['qty' => 0]);
    expect(dishesOn($this->order))->toBe(['Kare-kare (extra bagoong)' => 4])->and((float) app(PosService::class)->order($this->order)['subtotal'])->toBe(4000.0);

    $this->post("$this->url/send");
    $this->post("$this->url/lines/".$line('dish-1'), ['qty' => 1])->assertSessionHas('danger', 'This dish was already sent to the kitchen. Add a new one, or void it.');
    expect(dishesOn($this->order))->toBe(['Kare-kare (extra bagoong) sent' => 4]);
});

it('shows on the floor what waits for the waiter', function (): void {
    $this->post("$this->url/lines", ['dishes' => [['menu_item_id' => 'dish-1', 'qty' => 1], ['menu_item_id' => 'dish-2', 'qty' => 1]]]);
    DB::table('rest_order_lines')->where('menu_item_id', 'dish-1')->update(['kitchen_status' => 'Ready', 'sent_at' => now()]);
    $this->get('/core2/restaurant/pos')->assertInertia(fn (AssertableInertia $page) => $page->where('bill', null)->has('menu', 0)
        ->where('data.openOrders.0.ready', 1)->where('data.openOrders.0.unsent', 1)->has('data.tables', 1));
});

it('opens with the outlet used last, or the first one with tables', function (): void {
    DB::table('rest_outlets')->insert(['outlet_id' => 'out-0', 'name' => 'A bar without tables', 'is_active' => 1]);
    $opens = fn (string $url, string $outlet) => $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('outletId', $outlet));
    $opens('/core2/restaurant/pos', 'out-1');
    $opens('/core2/restaurant/pos?outlet=out-0', 'out-0');
    $opens('/core2/restaurant/pos', 'out-0');
    $opens('/core2/restaurant/pos?outlet=gone', 'out-0');
});

it('sends the menu once, and only the bill after each tap', function (): void {
    $page = '/core2/restaurant/pos?order='.$this->order;
    $first = $this->get($page)->assertInertia(fn (AssertableInertia $page) => $page->has('menu', 2)->where('bill.order.covers', 3)->has('bill.lines', 0));
    $version = $first->viewData('page')['version'] ?? '';
    $props = $this->get($page, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version, 'X-Inertia-Partial-Component' => 'core2/restaurant/pos', 'X-Inertia-Partial-Data' => 'bill,flash,errors'])->json('props');
    expect($props)->toHaveKey('bill')->not->toHaveKey('menu')->not->toHaveKey('till')->not->toHaveKey('data');
});
