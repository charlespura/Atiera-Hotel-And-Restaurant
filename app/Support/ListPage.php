<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * One page of a long list: what is searched for and which page is open, read from the address (?q=…&page=2). The
 * React side is resources/js/lib/paged.ts.
 *
 * @phpstan-type Listed array{rows: array<int, array<string, mixed>>, q: string, page: int, pages: int, total: int}
 */
final readonly class ListPage
{
    public function __construct(public string $q = '', public int $page = 1, public int $size = 50) {}

    /** $prefix keeps two lists on one page apart: 'closed_' reads closed_q and closed_page. */
    public static function from(Request $request, string $prefix = ''): self
    {
        $q = $request->query($prefix.'q');

        return new self(is_string($q) ? mb_substr(trim($q), 0, 80) : '', $request->integer($prefix.'page') ?: 1);
    }

    /**
     * The rows of this page. The SQL parts come from the calling service, never from the person; only the search text
     * and $params are values. $order must end in something unique, or a row can show on two pages.
     *
     * @param  array<int, mixed>  $params  the values for $where
     * @param  non-empty-list<string>  $searched  columns the search text may be part of
     * @return Listed
     */
    public function read(string $columns, string $from, string $where, array $params, string $order, array $searched): array
    {
        if ($this->q !== '') {
            $where = "($where) AND (".implode(' LIKE ? OR ', $searched).' LIKE ?)';
            $params = [...array_values($params), ...array_fill(0, count($searched), '%'.addcslashes($this->q, '%_\\').'%')];
        }
        $at = $this->at((int) Db::val("SELECT COUNT(*) FROM $from WHERE $where", $params));

        return ['rows' => Db::all("SELECT $columns FROM $from WHERE $where ORDER BY $order LIMIT ".$this->size.' OFFSET '.(($at['page'] - 1) * $this->size), $params)] + $at;
    }

    /**
     * Where this page is in a list of $total rows. A page past the end becomes the last one.
     *
     * @return array{q: string, page: int, pages: int, total: int}
     */
    public function at(int $total): array
    {
        $pages = max(1, (int) ceil($total / $this->size));

        return ['q' => $this->q, 'page' => max(1, min($pages, $this->page)), 'pages' => $pages, 'total' => $total];
    }
}
