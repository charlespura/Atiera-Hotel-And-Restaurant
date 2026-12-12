<?php

namespace App\Http\Controllers\Shared;

use App\Shared\Navigation\ClockInfo;
use App\Shared\Navigation\SearchIndex;
use App\Support\Db;
use App\Support\Exports\ProtectedExport;
use App\Support\Me;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

/**
 * The header's endpoints (legacy public/include/search.php, clock-info.php, update-fullscreen-pref.php and
 * export-table.php). The legacy pages keep their own update-fullscreen-pref.php and export-table.php (they send the
 * legacy form token) until legacy/ is deleted; the Laravel header uses the routes below.
 */
final class HeaderController
{
    public function search(Request $request, SearchIndex $index): JsonResponse
    {
        return response()->json($index->search($request->user(), is_string($q = $request->query('q')) ? $q : ''));
    }

    public function clock(Request $request, ClockInfo $clock): JsonResponse
    {
        return response()->json($clock->for((string) $request->user()->user_id, Me::of($request->user())['employee_id'] ?? null), 200, ['Cache-Control' => 'no-store']);
    }

    public function fullscreen(Request $request): JsonResponse
    {
        $on = (int) $request->input('fullscreen') === 1 ? 1 : 0;
        try {
            Db::exec('UPDATE users SET fullscreen_mode = ? WHERE user_id = ?', [$on, (string) $request->user()->user_id]);

            return response()->json(['success' => true, 'fullscreen' => $on]);
        } catch (Throwable) {
            return response()->json(['error' => 'Failed to update preference'], 500);
        }
    }

    /**
     * PDF / Excel of a table on screen: the browser sends the rows the person sees; protection, watermark, register and
     * audit entry are applied by ProtectedExport. Only pages listed in its reports can be exported this way.
     */
    public function exportTable(Request $request, ProtectedExport $exports): Response
    {
        $raw = $request->input('payload');
        if (! is_string($raw) || strlen($raw) > 8 * 1024 * 1024) {
            return response('This table is too large to export at once. Narrow the filters and try again.', 413);
        }
        $payload = json_decode($raw, true);
        if (! is_array($payload) || ! is_array($payload['columns'] ?? null) || ! is_array($payload['rows'] ?? null)) {
            return response('The export data was not understood. Refresh the page and try again.', 400);
        }
        $page = self::page((string) ($payload['page'] ?? ''));
        $referer = self::page((string) $request->headers->get('referer', ''));
        if ($referer !== '' && $referer !== $page) {
            return response('Export from the page that shows the table.', 400);
        }
        $report = self::reportFor($page);
        if (! $report) {
            return response('This table cannot be exported.', 400);
        }
        [$key, $definition] = $report;
        $columns = array_slice(array_values($payload['columns']), 0, 60);
        $rows = [];
        foreach (array_slice($payload['rows'], 0, 10000) as $row) {
            if (is_array($row)) {
                $rows[] = array_slice(array_values($row), 0, count($columns));
            }
        }
        $filters = [];
        foreach (array_slice((array) ($payload['filters'] ?? []), 0, 12, true) as $name => $value) {
            if (is_scalar($value)) {
                $filters[mb_substr(ProtectedExport::text($name), 0, 40)] = mb_substr(ProtectedExport::text($value), 0, 120);
            }
        }
        $ctx = $exports->begin($key, (string) ($payload['format'] ?? 'pdf'), $definition[0]);
        $exports->table($ctx, ProtectedExport::text($payload['title'] ?? '') ?: $definition[0], $columns, $rows, ['filters' => $filters, 'page' => $page]);
    }

    /** "/core1/hotel/rooms" or a full URL => "core1/hotel/rooms.php", the key the report list uses. */
    public static function page(string $url): string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');

        return $path === '' ? '' : (str_ends_with($path, '.php') ? $path : $path.'.php');
    }

    /** hr_export_report_for_page(): [key, definition] of the report a page's tables belong to, or null. */
    public static function reportFor(string $page): ?array
    {
        foreach (ProtectedExport::REPORTS as $key => $report) {
            if (in_array($page, $report[3], true)) {
                return [$key, $report];
            }
        }

        return null;
    }
}
