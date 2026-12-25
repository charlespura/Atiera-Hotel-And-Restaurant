<?php

namespace Tests;

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\Schema;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    private const DATABASE = 'atiera_feature';

    private static bool $databaseReady = false;

    /** The connections RefreshDatabase wraps in a transaction. @var list<?string> */
    protected array $connectionsToTransact = [null];

    protected function setUp(): void
    {
        parent::setUp();
        SqlRecorder::start();
    }

    /** Laravel looks for the database before setUpTraits() when tests run in parallel, so make it first. */
    protected function refreshApplication()
    {
        parent::refreshApplication();
        if (! self::$databaseReady && $this->isFeatureTest()) {
            config(['database.connections.no_database' => ['database' => ''] + config('database.connections.mysql')]);
            try {
                DB::connection('no_database')->statement('CREATE DATABASE IF NOT EXISTS '.self::DATABASE.' CHARACTER SET utf8mb4 COLLATE '.config('database.connections.mysql.collation'));
            } catch (QueryException $error) {
                throw new RuntimeException('Start MariaDB (XAMPP) and check DB_HOST, DB_PORT and DB_USERNAME in .env: '.$error->getMessage(), previous: $error);
            }
            DB::purge('no_database');
            self::$databaseReady = true;
        }
    }

    protected function setUpTraits()
    {
        if ($this->isFeatureTest()) {
            $this->emptyDatabase();
        }

        return parent::setUpTraits();
    }

    /** tests/Database reads the installed demo database instead (ATIERA_MARIADB_TEST). */
    private function isFeatureTest(): bool
    {
        return str_contains(static::class, 'Tests\\Feature\\');
    }

    /**
     * Every feature test starts from an empty database of its own process, never the one in .env. No transaction, since
     * CREATE TABLE commits it on MariaDB.
     */
    private function emptyDatabase(): void
    {
        $name = self::DATABASE.'_test_'.(ParallelTesting::token() ?: '1');
        config(['database.default' => 'mysql', 'database.connections.mysql.database' => self::DATABASE, 'database.connections.mysql.url' => null]);
        DB::purge('mysql');
        DB::connection('mysql')->statement("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE ".config('database.connections.mysql.collation'));
        config(['database.connections.mysql.database' => $name, 'database.connections.audit.database' => $name]);
        foreach (['mysql', 'audit'] as $connection) {
            DB::purge($connection);
            $this->followTestClock(DB::connection($connection));
        }
        Schema::connection('mysql')->dropAllTables();
        $this->connectionsToTransact = [];
        RefreshDatabaseState::$migrated = false;
    }

    /** NOW() and CURDATE() follow travelTo(). */
    private function followTestClock(Connection $connection): void
    {
        $set = 'DEFAULT';
        $connection->beforeExecuting(static function (string $sql, array $bindings, Connection $connection) use (&$set): void {
            $clock = Carbon::hasTestNow() ? (string) Carbon::now()->getTimestamp() : 'DEFAULT';
            if ($clock !== $set) {
                $connection->getPdo()->exec('SET SESSION timestamp = '.$clock);
                $set = $clock;
            }
        });
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
