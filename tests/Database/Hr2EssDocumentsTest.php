<?php

namespace Tests\Database;

use App\Hr2\Ess\DocumentRequestService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr2EssDocumentsTest extends TestCase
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

    public function test_document_lists_match_legacy_and_request_page_is_protected(): void
    {
        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $mysql = config('database.connections.mysql');
        $legacy = new Process([PHP_BINARY, '-r', <<<'PHP'
            require 'tests/support/database-test.php';
            $me = db_as($argv[1]);
            $documents = new Atiera\Hr2\Ess\DocumentRequestService();
            [$where, $params] = hr_scope_filter('document.manage', 'e');
            echo json_encode([$documents->mine($me['employee_id']), $documents->periods($me['employee_id']), $documents->queue($me['employee_id'], $where, $params)], JSON_THROW_ON_ERROR);
            PHP,
            $employee->username,
        ], base_path('legacy'), [
            'APP_ENV' => 'local', 'ATIERA_DB_TEST' => '1', 'LOCAL_DB_HOST' => $mysql['host'],
            'LOCAL_DB_USER' => $mysql['username'], 'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'],
        ]);
        $legacy->mustRun();
        [$mine, $periods, $queue] = json_decode($legacy->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $service = app(DocumentRequestService::class);
        $this->assertEquals($mine, $service->mine((string) $employee->employee?->employee_id));
        $this->assertEquals($periods, $service->periods((string) $employee->employee?->employee_id));
        [$where, $params] = app(Access::class)->scopeWhere($employee, 'document.manage', 'e');
        $this->assertEquals($queue, $service->queue((string) $employee->employee?->employee_id, $where, $params));
        $this->actingAs($employee)->get('/hr2/ess/documents')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr2/ess/documents')->where('canRequest', true)->where('mine', $mine));
        $outsider = (new User)->forceFill(['user_id' => 'hr2-documents-no-permission', 'username' => 'No document permission', 'is_active' => true]);
        $this->actingAs($outsider)->get('/hr2/ess/documents')->assertForbidden();
    }

    public function test_employee_can_request_and_cancel_their_own_document_request(): void
    {
        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $this->actingAs($employee)->post('/hr2/ess/documents', [
            'action' => 'request', 'doc_type' => 'COE', 'purpose' => 'Bank loan', 'include_salary' => false,
        ])->assertRedirect();
        $request = DB::table('document_requests')->where('employee_id', $employee->employee?->employee_id)->where('doc_type', 'COE')->where('purpose', 'Bank loan')->latest('created_at')->first();
        $this->assertNotNull($request);
        $this->actingAs($employee)->post('/hr2/ess/documents', ['action' => 'cancel', 'request_id' => $request->request_id])
            ->assertRedirect();
        $this->assertSame('Cancelled', DB::table('document_requests')->where('request_id', $request->request_id)->value('status'));
    }
}
