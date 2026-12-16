<?php

namespace Tests\Database;

use App\Hr1\Recruitment\Careers\ApplicationNumbers;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Two applicants submitting at the same moment: the second one waits for the first one's counter lock instead of
 * picking the same reference number. Needs MariaDB, because SQLite runs one writer at a time anyway.
 */
final class Hr1CareersApplicationNumbersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('ATIERA_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Enable ATIERA_MARIADB_TEST for a seeded disposable MariaDB database.');
        }

        config(['database.connections.mysql.database' => 'atiera_db_test']);
        config(['database.connections.mysql_second' => config('database.connections.mysql')]);
        DB::setDefaultConnection('mysql');
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(function (): void {
            DB::connection('mysql_second')->rollBack();
            DB::purge('mysql_second');
            DB::rollBack();
        });
    }

    public function test_a_second_submission_waits_for_the_first_one_instead_of_taking_the_same_number(): void
    {
        $prefix = 'APP-'.date('Y').'-';
        $first = app(ApplicationNumbers::class)->next();
        expect($first)->toStartWith($prefix);

        // A second applicant's request runs on its own database connection, as it would on the server.
        $second = DB::connection('mysql_second');
        $second->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $second->beginTransaction();
        $waited = false;
        try {
            $second->table('erp_sequences')->where('prefix', 'APP')->where('year', (int) date('Y'))->lockForUpdate()->value('last_no');
        } catch (QueryException $e) {
            $waited = str_contains($e->getMessage(), 'Lock wait timeout');
        }

        expect($waited)->toBeTrue()
            ->and(app(ApplicationNumbers::class)->next())->toBe(sprintf('%s%05d', $prefix, (int) substr($first, strlen($prefix)) + 1));
    }
}
