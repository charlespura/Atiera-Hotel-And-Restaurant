<?php

use App\Support\ListPage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// A real table and real columns: CI runs the recorded SQL of these tests on the installed schema too.
beforeEach(function (): void {
    Schema::create('hotel_guests', function (Blueprint $table): void {
        $table->string('guest_id')->primary();
        $table->string('first_name');
        $table->string('notes')->nullable();
        $table->string('nationality');
    });
    foreach (range(1, 7) as $id) {
        DB::table('hotel_guests')->insert(['guest_id' => (string) $id, 'first_name' => "Guest $id", 'notes' => $id === 2 ? '50% off' : null, 'nationality' => $id > 5 ? 'French' : 'Filipino']);
    }
});

/** @return array{rows: array<int, array<string, mixed>>, q: string, page: int, pages: int, total: int} */
function pagedGuests(ListPage $list, string $where = '1 = 1', array $params = []): array
{
    return $list->read('guest_id, first_name', 'hotel_guests', $where, $params, 'guest_id', ['first_name', 'notes']);
}

test('a list comes page by page, and a page past either end becomes the nearest one', function () {
    $second = pagedGuests(new ListPage(page: 2, size: 3));
    expect(array_column($second['rows'], 'guest_id'))->toBe(['4', '5', '6'])
        ->and([$second['page'], $second['pages'], $second['total']])->toBe([2, 3, 7])
        ->and(array_column(pagedGuests(new ListPage(page: 99, size: 3))['rows'], 'guest_id'))->toBe(['7'])
        ->and(pagedGuests(new ListPage(page: -4, size: 3))['page'])->toBe(1);
    expect(pagedGuests(new ListPage, 'guest_id > ?', ['9']))->toBe(['rows' => [], 'q' => '', 'page' => 1, 'pages' => 1, 'total' => 0]);
});

test('a search looks in every column given, takes % as a character and never reaches past the condition', function () {
    expect(array_column(pagedGuests(new ListPage('0% o'))['rows'], 'guest_id'))->toBe(['2'])
        ->and(pagedGuests(new ListPage('%'))['total'])->toBe(1)
        ->and(pagedGuests(new ListPage("' OR 1 = 1 -- "))['total'])->toBe(0);
    // The condition has an OR of its own: The French guests stay out of the answer.
    expect(array_column(pagedGuests(new ListPage('Guest'), 'guest_id = ? OR guest_id = ?', ['1', '3'])['rows'], 'guest_id'))->toBe(['1', '3'])
        ->and(pagedGuests(new ListPage('Guest 7'), 'nationality = ? OR nationality = ?', ['Filipino', 'Korean'])['total'])->toBe(0);
});

test('the address says what to search and which page to open, also for a second list on the page', function () {
    $request = Request::create('/list', 'GET', ['q' => '  '.str_repeat('x', 100), 'page' => '3', 'closed_q' => 'umbrella', 'closed_page' => '2']);
    $list = ListPage::from($request);
    $closed = ListPage::from($request, 'closed_');
    expect([$list->q, $list->page])->toBe([str_repeat('x', 80), 3])
        ->and([$closed->q, $closed->page])->toBe(['umbrella', 2]);

    $odd = ListPage::from(Request::create('/list', 'GET', ['q' => ['a'], 'page' => 'two']));
    expect([$odd->q, $odd->page])->toBe(['', 1]);
});
