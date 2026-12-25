<?php

namespace Tests\Database;

use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use Tests\TestCase;

/**
 * Checks the SQL that the feature tests ran (Tests\SqlRecorder) against the installed schema: MariaDB must
 * accept every statement, and every SELECT must also run. The feature tests make their own small tables, so this is
 * what catches a column or table that only exists there. Record first (docs/setup.md, "Tests").
 */
final class RecordedSqlTest extends TestCase
{
    public function test_mariadb_accepts_every_statement_the_feature_tests_ran(): void
    {
        $folder = (string) getenv('ATIERA_SQL_LOG');
        if (getenv('ATIERA_MARIADB_TEST') !== '1' || $folder === '') {
            $this->markTestSkipped('Record the feature tests with ATIERA_SQL_LOG first, then enable ATIERA_MARIADB_TEST.');
        }
        $statements = $this->statements($folder);
        $this->assertGreaterThan(1000, count($statements), 'The feature tests recorded too little SQL; was ATIERA_SQL_LOG set for that run?');

        config(['database.connections.mysql.database' => 'atiera_db_test']);
        $pdo = DB::connection('mysql')->getPdo();
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $problems = [];
        foreach ($statements as $sql => ['bindings' => $bindings, 'from' => $from]) {
            try {
                $statement = $pdo->prepare($sql);
                if (preg_match('/^\s*(SELECT|WITH)\b/i', $sql) && ! preg_match('/\bFOR UPDATE\s*$/i', $sql)) {
                    $statement->execute(array_map(static fn (mixed $value): mixed => is_bool($value) ? (int) $value : $value, $bindings));
                    $statement->fetchAll();
                }
            } catch (PDOException $error) {
                $problems[] = $from."\n    ".$error->getMessage()."\n    ".mb_strimwidth((string) preg_replace('/\s+/', ' ', $sql), 0, 400, '…');
            }
        }

        $this->assertSame([], $problems, count($problems).' of '.count($statements)." statements fail on MariaDB:\n\n".implode("\n\n", $problems));
    }

    /** @return array<string, array{bindings: list<mixed>, from: string}> by SQL text, each once */
    private function statements(string $folder): array
    {
        $found = [];
        foreach (glob($folder.'/sql-*.jsonl') ?: [] as $file) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $row = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                $found[$row['sql']] ??= ['bindings' => array_values($row['bindings']), 'from' => $row['from']];
            }
        }
        ksort($found);

        return $found;
    }
}
