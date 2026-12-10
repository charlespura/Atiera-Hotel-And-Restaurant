<?php

namespace Tests\Database;

use App\Hr3\Shift\ShiftService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr3ShiftDefinitionsTest extends TestCase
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

    public function test_shift_list_matches_legacy_and_demo_roles_keep_their_access(): void
    {
        $mysql = config('database.connections.mysql');
        $legacy = new Process([PHP_BINARY, '-r', <<<'PHP'
            require 'app/System/hr.php';
            require_once 'app/System/audit.php';
            $service = new Atiera\Hr3\Shift\ShiftService();
            echo json_encode($service->all(), JSON_THROW_ON_ERROR);
            PHP,
        ], base_path('legacy'), [
            'APP_ENV' => 'local', 'LOCAL_DB_HOST' => $mysql['host'].':'.$mysql['port'], 'LOCAL_DB_USER' => $mysql['username'],
            'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'],
        ]);
        $legacy->mustRun();
        $shifts = json_decode($legacy->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertNotEmpty($shifts);
        $this->assertEquals($shifts, app(ShiftService::class)->all());
        $base = '/hr3/shift/add-shift';
        $this->actingAs(User::where('username', 'demo.manager')->firstOrFail())->get($base)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr3/shift/add-shift')->where('canEdit', false)->where('shifts', $shifts));
        $this->post($base, ['action' => 'delete', 'shift_id' => $shifts[0]['shift_id']])->assertForbidden();
        $this->actingAs(User::where('username', 'demo.employee')->firstOrFail())->get($base)->assertForbidden();
        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail())->get($base)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canEdit', true));
    }

    public function test_shift_mutations_write_the_same_rows_as_legacy(): void
    {
        $mysql = config('database.connections.mysql');
        $code = 'TEST-'.bin2hex(random_bytes(5));
        $row = ['shift_code' => $code, 'name' => 'Migration parity shift', 'start_time' => '22:00', 'end_time' => '06:00', 'break_minutes' => 45, 'is_overnight' => 1];
        $legacy = new Process([PHP_BINARY, '-r', <<<'PHP'
            require 'app/System/hr.php';
            require_once 'app/System/audit.php';
            $row = json_decode(getenv('SHIFT_TEST_ROW'), true, flags: JSON_THROW_ON_ERROR);
            $service = new Atiera\Hr3\Shift\ShiftService();
            hr_db()->begin_transaction();
            try {
                $out = [$service->save(null, $row)];
                $shift = hr_one('SELECT * FROM shifts WHERE shift_code = ?', [$row['shift_code']]);
                $normalize = static function ($s) { unset($s['shift_id'], $s['created_at'], $s['updated_at']); return $s; };
                $out[] = $normalize($shift);
                $row['name'] = 'Renamed parity shift';
                $out[] = $service->save($shift, $row);
                $shift = $service->find($shift['shift_id']);
                $out[] = $normalize($shift);
                $out[] = $service->toggleActive($shift);
                $out[] = $normalize($service->find($shift['shift_id']));
                $service->delete($shift);
                $out[] = $service->find($shift['shift_id']);
                echo json_encode($out, JSON_THROW_ON_ERROR);
            } finally { hr_db()->rollback(); }
            PHP,
        ], base_path('legacy'), [
            'APP_ENV' => 'local', 'LOCAL_DB_HOST' => $mysql['host'].':'.$mysql['port'], 'LOCAL_DB_USER' => $mysql['username'],
            'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'],
            'HR3_AUDIT_DISABLED' => '1', 'SHIFT_TEST_ROW' => json_encode($row, JSON_THROW_ON_ERROR),
        ]);
        $legacy->mustRun();
        $service = app(ShiftService::class);
        $normalize = static function (array $shift): array {
            unset($shift['shift_id'], $shift['created_at'], $shift['updated_at']);

            return $shift;
        };
        $out = [$service->save(null, $row)];
        $shift = (array) DB::table('shifts')->where('shift_code', $code)->first();
        $out[] = $normalize($shift);
        $row['name'] = 'Renamed parity shift';
        $out[] = $service->save($shift, $row);
        $shift = $service->find($shift['shift_id']);
        $out[] = $normalize($shift);
        $out[] = $service->toggleActive($shift);
        $out[] = $normalize($service->find($shift['shift_id']));
        $service->delete($shift);
        $out[] = $service->find($shift['shift_id']);
        $this->assertEquals(json_decode($legacy->getOutput(), true, flags: JSON_THROW_ON_ERROR), $out);
    }
}
