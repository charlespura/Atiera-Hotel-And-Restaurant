<?php

/**
 * Server side for jQuery DataTables (public/assets/js/datatables.js).
 *
 * A big list puts data-dt-server="<?= hr_e(hr_self($query + ['dt' => 1])) ?>" on its table. DataTables then asks
 * that URL for one page at a time (start, length, search[value], order[0][column], order[0][dir]) and the page
 * answers with hr_dt_send() before it prints any HTML. The page keeps its own filters and permission checks.
 *
 * $columns lists the table's columns in order, each with the SQL it sorts by ('order') and whether the search box
 * looks in it ('search' => SQL expression). Only these expressions ever reach the SQL: the request names a column
 * by its number, never by text.
 */

/** Rows one request may ask for. table-export.js asks for 10,001 to tell "too many rows" apart. */
const HR_DT_MAX_LENGTH = 10001;

/**
 * Paging, search and order from the request.
 * @param array<int, array{order?: ?string, search?: ?string}> $columns
 * @return array{draw: int, start: int, length: int, search: string, order: string}
 */
function hr_dt_request(array $columns, string $defaultOrder, ?array $query = null): array
{
    $query ??= $_GET;
    $length = (int) ($query['length'] ?? 10);
    if ($length <= 0 || $length > HR_DT_MAX_LENGTH) {
        $length = HR_DT_MAX_LENGTH; // "All" (-1) or more than a request may ask for
    }
    $search = $query['search']['value'] ?? '';
    $orders = [];
    foreach (array_slice(is_array($query['order'] ?? null) ? $query['order'] : [], 0, count($columns)) as $order) {
        $index = filter_var($order['column'] ?? null, FILTER_VALIDATE_INT);
        $sql = $index !== false ? ($columns[$index]['order'] ?? null) : null;
        if ($sql) {
            $orders[] = $sql . (strtolower((string) ($order['dir'] ?? '')) === 'desc' ? ' DESC' : ' ASC');
        }
    }
    return [
        'draw' => max(0, (int) ($query['draw'] ?? 0)),
        'start' => max(0, (int) ($query['start'] ?? 0)),
        'length' => $length,
        'search' => is_string($search) ? mb_substr(trim($search), 0, 100) : '',
        'order' => $orders ? implode(', ', $orders) : $defaultOrder,
    ];
}

/**
 * "(a LIKE ? OR b LIKE ?) AND (…)" for the search box: every word must appear in one of the searchable columns.
 * Returns '' when nothing is searched; adds the values to $params.
 */
function hr_dt_search_sql(array $columns, string $search, array &$params): string
{
    $fields = array_values(array_filter(array_column($columns, 'search')));
    $words = array_slice(preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6);
    if (!$fields || !$words) {
        return '';
    }
    $clauses = [];
    foreach ($words as $word) {
        $like = '%' . addcslashes($word, '%_\\') . '%';
        $clauses[] = '(' . implode(' OR ', array_map(static fn ($field) => "$field LIKE ?", $fields)) . ')';
        array_push($params, ...array_fill(0, count($fields), $like));
    }
    return implode(' AND ', $clauses);
}

/**
 * Runs the list: $from is "table alias JOIN …" and $where the page's own filters (already with $params).
 * $render turns one row into the table's cells (HTML strings, one per column).
 * $countFrom: a cheaper FROM for the unsearched total, when the joins in $from only add display columns
 * (a search may look in joined columns, so the searched count always uses $from).
 * $prepare: called once with the page's rows before $render, for lookups done once per page instead of once per row.
 */
function hr_dt_query(string $select, string $from, string $where, array $params, array $columns, string $defaultOrder, callable $render, ?string $countFrom = null, ?callable $prepare = null): array
{
    $request = hr_dt_request($columns, $defaultOrder);
    $where = $where !== '' ? $where : '1 = 1';
    $total = (int) (hr_one('SELECT COUNT(*) AS n FROM ' . ($countFrom ?? $from) . " WHERE $where", $params)['n'] ?? 0);
    $filteredParams = $params;
    $search = hr_dt_search_sql($columns, $request['search'], $filteredParams);
    $filteredWhere = $search !== '' ? "($where) AND $search" : $where;
    $filtered = $search !== '' ? (int) (hr_one("SELECT COUNT(*) AS n FROM $from WHERE $filteredWhere", $filteredParams)['n'] ?? 0) : $total;
    $rows = hr_all("SELECT $select FROM $from WHERE $filteredWhere ORDER BY {$request['order']} LIMIT {$request['length']} OFFSET {$request['start']}", $filteredParams);
    if ($prepare) {
        $prepare($rows);
    }
    return [
        'draw' => $request['draw'],
        'recordsTotal' => $total,
        'recordsFiltered' => $filtered,
        'data' => array_map(static fn (array $row) => array_values(array_map('strval', $render($row))), $rows),
    ];
}

/** Sends the JSON answer and stops the page. */
function hr_dt_send(array $result): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** True when DataTables is asking this page for rows (?dt=1). */
function hr_dt_requested(): bool
{
    return ($_GET['dt'] ?? '') === '1';
}
