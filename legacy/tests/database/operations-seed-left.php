<?php

/**
 * Proves `php database/seeds/20261214_operations_seed.php --remove` leaves nothing of the seed behind.
 * The seed lists every row it adds in seed_marks and drops that table on --remove, so keep a copy first:
 *
 *   HR3_OPERATIONS_DB_TEST=1 php tests/database/operations-seed-left.php --save    copy seed_marks to seed_marks_check
 *   php database/seeds/20261214_operations_seed.php --remove
 *   HR3_OPERATIONS_DB_TEST=1 php tests/database/operations-seed-left.php           count what is left, drop the copy;
 *                                                                          exit 1 when anything is
 */
if (PHP_SAPI !== 'cli' || getenv('HR3_OPERATIONS_DB_TEST') !== '1') {
    fwrite(STDERR, "Set HR3_OPERATIONS_DB_TEST=1 (and point .env or LOCAL_DB_NAME at a test copy of the database).\n");
    exit(1);
}

require_once dirname(__DIR__, 2) . '/app/System/db.php';

if (in_array('--save', $argv, true)) {
    hr_exec('DROP TABLE IF EXISTS seed_marks_check');
    hr_exec('CREATE TABLE seed_marks_check AS SELECT * FROM seed_marks');
    $saved = (int) hr_val('SELECT COUNT(*) FROM seed_marks_check');
    echo "Saved $saved seeded row IDs.\n";
    exit($saved > 0 ? 0 : 1);
}

$left = [];
foreach (hr_all('SELECT DISTINCT table_name FROM seed_marks_check') as $row) {
    $table = (string) $row['table_name'];
    $key = (string) hr_val("SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = 'PRIMARY' LIMIT 1", [$table]);
    if (!preg_match('/^\w+$/', $table) || !preg_match('/^\w+$/', $key)) {
        $left[$table] = 'no primary key found';
        continue;
    }
    $count = (int) hr_val("SELECT COUNT(*) FROM `$table` x JOIN seed_marks_check m ON m.table_name = ? AND m.row_id = x.`$key`", [$table]);
    if ($count) {
        $left[$table] = $count;
    }
}
// Rows the seed finds by its own markers instead of seed_marks.
foreach (['rest_orders' => "SELECT COUNT(*) FROM rest_orders WHERE outlet_id = 'ops-outlet'",
          'users (demo.gm)' => "SELECT COUNT(*) FROM users WHERE username = 'demo.gm'",
          'seed_marks' => "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seed_marks'"] as $what => $sql) {
    $count = (int) hr_val($sql);
    if ($count) {
        $left[$what] = $count;
    }
}
hr_exec('DROP TABLE IF EXISTS seed_marks_check');

foreach ($left as $what => $count) {
    echo "left: $what $count\n";
}
echo $left ? "The operations seed left rows behind.\n" : "Nothing of the operations seed is left.\n";
exit($left ? 1 : 0);
