<?php

/**
 * Proves `php artisan demo:operations --remove` leaves nothing of the seed behind (ported from
 * legacy/tests/database/operations-seed-left.php; runs on the database Laravel's .env points at).
 * The seed lists every row it adds in seed_marks and drops that table on --remove, so keep a copy first:
 *
 *   php tests/ci/operations-seed-left.php --save    copy seed_marks to seed_marks_check
 *   php artisan demo:operations --remove
 *   php tests/ci/operations-seed-left.php           count what is left, drop the copy; exit 1 when anything is
 */

use App\Support\Db;
use Illuminate\Contracts\Console\Kernel;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (in_array('--save', $argv, true)) {
    Db::exec('DROP TABLE IF EXISTS seed_marks_check');
    Db::exec('CREATE TABLE seed_marks_check AS SELECT * FROM seed_marks');
    $saved = (int) Db::val('SELECT COUNT(*) FROM seed_marks_check');
    echo "Saved $saved seeded row IDs.\n";
    exit($saved > 0 ? 0 : 1);
}

$left = [];
foreach (Db::all('SELECT DISTINCT table_name FROM seed_marks_check') as $row) {
    $table = (string) $row['table_name'];
    $key = (string) Db::val("SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = 'PRIMARY' LIMIT 1", [$table]);
    if (! preg_match('/^\w+$/', $table) || ! preg_match('/^\w+$/', $key)) {
        $left[$table] = 'no primary key found';

        continue;
    }
    $count = (int) Db::val("SELECT COUNT(*) FROM `$table` x JOIN seed_marks_check m ON m.table_name = ? AND m.row_id = x.`$key`", [$table]);
    if ($count) {
        $left[$table] = $count;
    }
}
// Rows the seed finds by its own markers instead of seed_marks.
foreach (['rest_orders' => "SELECT COUNT(*) FROM rest_orders WHERE outlet_id = 'ops-outlet'",
    'users (demo.gm)' => "SELECT COUNT(*) FROM users WHERE username = 'demo.gm'",
    'seed_marks' => "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seed_marks'"] as $what => $sql) {
    $count = (int) Db::val($sql);
    if ($count) {
        $left[$what] = $count;
    }
}
Db::exec('DROP TABLE IF EXISTS seed_marks_check');

foreach ($left as $what => $count) {
    echo "left: $what $count\n";
}
echo $left ? "The operations seed left rows behind.\n" : "Nothing of the operations seed is left.\n";
exit($left ? 1 : 0);
