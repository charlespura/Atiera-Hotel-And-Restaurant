<?php

namespace Tests\Database;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * Shared set-up for the HR4 MariaDB parity tests: the Laravel side runs in a transaction that is rolled back, and
 * legacy() runs a script against the legacy services as a demo account inside hr_tx(), also rolled back.
 * The script fills $out; $args holds the values passed in.
 */
trait Hr4Parity
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ATIERA_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Enable ATIERA_MARIADB_TEST for a seeded disposable MariaDB database.');
        }
        config(['database.connections.mysql.database' => 'atiera_db_test']);
        DB::setDefaultConnection('mysql');
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->withoutVite();
    }

    /** @param list<string> $requires legacy files (under legacy/app) loaded before signing in, since some start the session */
    private function legacy(string $username, string $script, array $args = [], array $requires = []): mixed
    {
        $mysql = config('database.connections.mysql');
        $prelude = "require 'tests/support/database-test.php';\n";
        foreach ($requires as $file) {
            $prelude .= "require_once 'app/".$file."';\n";
        }
        $code = $prelude.<<<'PHP'
            $args = json_decode($argv[1], true);
            db_as($args['__user']);
            $out = null;
            try {
                hr_tx(static function () use (&$out, $args) {
            PHP."\n".$script."\n".<<<'PHP'
                    throw new DbTestRollback();
                });
            } catch (DbTestRollback) {
            }
            echo json_encode($out, JSON_THROW_ON_ERROR);
            PHP;
        $process = new Process([PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code, '--', json_encode(['__user' => $username] + $args, JSON_THROW_ON_ERROR)], base_path('legacy'), [
            'APP_ENV' => 'local', 'ATIERA_DB_TEST' => '1', 'LOCAL_DB_HOST' => $mysql['host'],
            'LOCAL_DB_USER' => $mysql['username'], 'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'],
        ]);
        $process->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
