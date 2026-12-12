<?php

namespace Tests\Feature\Exports;

use App\Models\User;
use App\Support\Exports\ProtectedExport;
use App\Support\FieldCrypto;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;
use ZipArchive;

final class ProtectedExportTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        $this->root = ExportSchema::create();
        $this->travelTo('2026-12-12 10:00:00');
        // A small page that exports two rows, like the report pages do.
        Route::middleware(['web', 'auth'])->get('/_test/export/{key}/{format}', function (string $key, string $format, ProtectedExport $exports) {
            $ctx = $exports->begin($key, $format, 'Test report');
            $exports->table($ctx, 'Test report', ['Name', 'Amount', 'Note'], [['Ana', '1,250.50', '=SUM(A1)'], ['Ben', '7', "two\nlines"]], ['filters' => ['Month' => 'December', 'Empty' => '']]);
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_an_unprotected_csv_downloads_at_once_and_is_registered(): void
    {
        $this->actingAs(Hr4Schema::user('u-ana'));
        DB::table('report_export_settings')->insert(['report_key' => 'rooms', 'protection' => 'none']);
        $response = $this->get('/_test/export/rooms/csv')->assertOk();
        $this->assertStringContainsString('attachment; filename=Test_report_2026-12-12_EXP-261212-', (string) $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=SUM(A1)", $csv); // a formula is never run by the spreadsheet app
        $this->assertStringContainsString('Filters: Month: December', $csv);
        $this->assertStringContainsString('Exported by u-ana', $csv);
        $row = DB::table('report_exports')->first();
        $this->assertSame('none', $row->protection);
        $this->assertNull($row->password_encrypted);
        $this->assertNull($row->file_path);
        $this->assertSame(2, (int) $row->row_count);
        $this->assertSame('{"Month":"December"}', $row->filters);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'export.rooms.csv']);
    }

    public function test_a_password_export_shows_the_password_once_and_only_its_creator_downloads_it(): void
    {
        $this->actingAs(Hr4Schema::user('u-ana'));
        $page = $this->get('/_test/export/guests/xlsx')->assertOk()->assertSee('Your export is ready')->assertHeader('X-Frame-Options', 'DENY');
        $row = DB::table('report_exports')->first();
        $password = app(FieldCrypto::class)->decrypt($row->password_encrypted);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/', $password);
        $page->assertSee($password)->assertSee('/include/export-download.php?id='.$row->export_id, false);
        $this->assertStringEndsWith('.zip', $row->file_name);
        $this->assertSame('2026-12-13 10:00:00', $row->expires_at);
        $zipPath = $this->root.'/'.$row->file_path;
        $this->assertFileExists($zipPath);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);
        $this->assertFalse($zip->getFromIndex(0)); // locked without the password
        $zip->setPassword($password);
        $this->assertStringStartsWith('PK', (string) $zip->getFromIndex(0)); // the xlsx inside opens with it
        $zip->close();

        $this->get('/include/export-download.php?id='.$row->export_id)->assertOk()->assertDownload($row->file_name);
        $this->assertSame(1, (int) DB::table('report_exports')->value('download_count'));
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'export.guests.download']);

        $this->actingAs(Hr4Schema::user('u-ben'));
        $this->get('/include/export-download.php?id='.$row->export_id)->assertNotFound();
        $this->actingAs(User::findOrFail('u-ana'));
        $this->travel(25)->hours();
        $this->get('/include/export-download.php?id='.$row->export_id)->assertNotFound();
    }

    public function test_a_locked_pdf_is_kept_and_confirm_reports_ask_for_the_step_up(): void
    {
        $this->actingAs(Hr4Schema::user('u-ana'));
        $this->get('/_test/export/payslips/pdf')->assertOk()->assertSee('Any PDF reader asks for this password');
        $row = DB::table('report_exports')->first();
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($this->root.'/'.$row->file_path));

        $this->withSession(['step_up_until' => 0])->get('/_test/export/payroll/csv')->assertRedirectContains('/shared/user/step-up');
        $this->assertSame(1, DB::table('report_exports')->count());
        $this->withSession(['step_up_until' => time() + 600])->get('/_test/export/payroll/csv')->assertOk()->assertSee('Your export is ready');
        $this->get('/_test/export/payroll/doc')->assertStatus(400);
    }

    public function test_cleanup_removes_expired_files_but_keeps_the_register(): void
    {
        $this->actingAs(Hr4Schema::user('u-ana'));
        $this->get('/_test/export/guests/pdf')->assertOk();
        $row = DB::table('report_exports')->first();
        $this->travel(2)->days();
        app(ProtectedExport::class)->cleanup();
        $this->assertFileDoesNotExist($this->root.'/'.$row->file_path);
        $this->assertNull(DB::table('report_exports')->value('file_path'));
    }

    public function test_the_finishing_steps_end_the_request(): void
    {
        $this->actingAs(Hr4Schema::user('u-ana'));
        $exports = app(ProtectedExport::class);
        $this->expectException(HttpResponseException::class);
        $exports->table($exports->begin('rooms', 'csv'), 'X', ['A'], []);
    }
}
