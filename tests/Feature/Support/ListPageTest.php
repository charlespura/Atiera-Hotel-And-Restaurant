<?php

use App\Support\ListPage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    Schema::create('things', function (Blueprint $table): void {
        $table->integer('id')->primary();
        $table->string('name');
        $table->string('note')->nullable();
        $table->string('owner');
    });
    foreach (range(1, 7) as $id) {
        DB::table('things')->insert(['id' => $id, 'name' => "Thing $id", 'note' => $id === 2 ? '50% off' : null, 'owner' => $id > 5 ? 'ben' : 'ana']);
    }
});

/** @return array{rows: array<int, array<string, mixed>>, q: string, page: int, pages: int, total: int} */
function things(ListPage $list, string $where = '1 = 1', array $params = []): array
{
    return $list->read('id, name', 'things', $where, $params, 'id', ['name', 'note']);
}

test('a list comes page by page, and a page past either end becomes the nearest one', function () {
    $second = things(new ListPage(page: 2, size: 3));
    expect(array_column($second['rows'], 'id'))->toBe([4, 5, 6])
        ->and([$second['page'], $second['pages'], $second['total']])->toBe([2, 3, 7])
        ->and(array_column(things(new ListPage(page: 99, size: 3))['rows'], 'id'))->toBe([7])
        ->and(things(new ListPage(page: -4, size: 3))['page'])->toBe(1);
    expect(things(new ListPage, 'id > ?', [100]))->toBe(['rows' => [], 'q' => '', 'page' => 1, 'pages' => 1, 'total' => 0]);
});

test('a search looks in every column given, takes % as a character and never reaches past the condition', function () {
    expect(array_column(things(new ListPage('0% o'))['rows'], 'id'))->toBe([2])
        ->and(things(new ListPage('%'))['total'])->toBe(1)
        ->and(things(new ListPage("' OR 1 = 1 -- "))['total'])->toBe(0);
    // The condition has an OR of its own: Ben's things stay out of the answer.
    expect(array_column(things(new ListPage('Thing'), 'id = ? OR id = ?', [1, 3])['rows'], 'id'))->toBe([1, 3])
        ->and(things(new ListPage('Thing 7'), 'owner = ? OR owner = ?', ['ana', 'cora'])['total'])->toBe(0);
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
