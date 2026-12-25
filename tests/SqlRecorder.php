<?php

namespace Tests;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Event;

/**
 * Notes every SQL statement the app runs during the feature tests, so
 * tests/Database/RecordedSqlTest.php can check each one against the installed schema. The feature tests build small
 * tables of their own, so a column that the real table does not have can pass there. Off unless ATIERA_SQL_LOG names
 * a folder.
 */
final class SqlRecorder
{
    /** @var array<string, true> */
    private static array $seen = [];

    public static function start(): void
    {
        $folder = getenv('ATIERA_SQL_LOG');
        if (! $folder) {
            return;
        }
        // Not DB::listen(): that opens the connection before a tests/Database test has set atiera_db_test.
        Event::listen(static function (QueryExecuted $query) use ($folder): void {
            if (isset(self::$seen[$query->sql])) {
                return;
            }
            $from = self::caller();
            if ($from === null) {
                return; // a test's own table or sample row
            }
            self::$seen[$query->sql] = true;
            $line = json_encode(['sql' => $query->sql, 'bindings' => $query->bindings, 'from' => $from], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            file_put_contents($folder.'/sql-'.getmypid().'.jsonl', $line."\n", FILE_APPEND);
        });
    }

    /** The app/ line that ran the query (App\Support\Db itself skipped), or null when a test ran it. */
    private static function caller(): ?string
    {
        $app = base_path('app').DIRECTORY_SEPARATOR;
        $tests = base_path('tests').DIRECTORY_SEPARATOR;
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $file = $frame['file'] ?? '';
            if (str_starts_with($file, $tests) && $file !== __FILE__) {
                return null;
            }
            if (str_starts_with($file, $app) && $file !== $app.'Support'.DIRECTORY_SEPARATOR.'Db.php') {
                return 'app/'.substr($file, strlen($app)).':'.($frame['line'] ?? 0);
            }
        }

        return null;
    }
}
