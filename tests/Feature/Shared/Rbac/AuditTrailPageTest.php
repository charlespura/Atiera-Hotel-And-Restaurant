<?php

namespace Tests\Feature\Shared\Rbac;

use App\Support\FieldCrypto;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Exports\ExportSchema;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;
use ZipArchive;

final class AuditTrailPageTest extends TestCase
{
    private string $base = '/shared/rbac/audit-trail';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$p) => implode('', array_map(fn ($v) => (string) $v, $p)));
        $this->travelTo('2026-12-12 15:00:00');
    }

    private function upgrade(): void
    {
        Schema::table('user_audit_logs', function (Blueprint $t) {
            foreach (['action_group', 'module', 'description', 'actor_type', 'actor_name', 'actor_role', 'method', 'page', 'ip_address', 'user_agent'] as $c) {
                $t->string($c)->nullable();
            }
            $t->string('status')->default('success');
        });
        $row = fn (string $id, string $at, array $extra) => $extra + ['audit_id' => $id, 'created_at' => $at, 'actor_user_id' => 'u-hr', 'target_user_id' => null,
            'action' => 'leave.request.approve', 'details' => '{}', 'action_group' => 'approve', 'module' => 'leave', 'description' => 'Approved leave',
            'status' => 'success', 'actor_type' => 'user', 'actor_name' => 'Hana HR', 'actor_role' => 'Admin', 'method' => 'POST', 'page' => 'hr3/leave', 'ip_address' => '10.0.0.1', 'user_agent' => 'Safari'];
        DB::table('user_audit_logs')->insert([
            $row('a1', '2026-12-12 09:00:00', ['details' => json_encode(['employee_id' => 'e-cook', 'changes' => ['status' => ['from' => 'Pending', 'to' => 'Approved']], 'request_id' => 'r1'])]),
            $row('a2', '2026-12-11 08:00:00', ['action' => 'auth.login', 'action_group' => 'login', 'module' => 'auth', 'description' => 'Signed in']),
            $row('a3', '2026-12-10 08:00:00', ['action' => 'auth.login', 'action_group' => 'login', 'module' => 'auth', 'status' => 'failed', 'actor_user_id' => null,
                'target_user_id' => 'u-cook', 'actor_name' => null, 'actor_type' => 'guest', 'description' => 'Wrong password']),
            $row('a4', '2026-10-01 08:00:00', ['description' => 'Too old']),
            $row('a5', '2026-12-12 10:00:00', ['module' => 'mystery', 'description' => 'Something odd', 'action_group' => 'other']),
        ]);
    }

    public function test_the_list_filters_counts_and_pages_entries(): void
    {
        $this->upgrade();
        $this->actingAs(Hr4Schema::user('u-hr', ['audit.view' => 'all']));
        Hr4Schema::user('u-cook');
        DB::table('employees')->insert(['employee_id' => 'e-cook', 'user_id' => 'u-cook', 'first_name' => 'Cy', 'last_name' => 'Cook', 'status' => 1]);

        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/rbac/audit-trail')
            ->where('ready', true)->where('filters.from', '2026-11-13')->where('filters.to', '2026-12-12')
            ->where('stats', ['total' => 4, 'logins' => 1, 'decisions' => 1, 'failed' => 1])
            ->has('rows', 4)->where('rows.0.audit_id', 'a5')->where('rows.0.module_label', 'Mystery')->where('rows.0.group_label', 'Other')
            ->where('rows.1.group_label', 'Approve')->where('rows.1.module_label', 'Leave')->where('rows.3.who', 'Unknown')
            ->where('users.u-cook', 'Cy Cook · @u-cook')->where('modules.mystery', 'Mystery')->where('channels.guest', 'Not signed in')->missing('channels.mobile'));

        // The person's own actions plus sign-in attempts on their account; dates swap when reversed.
        $this->get($this->base.'?actor=u-cook&from=2026-12-12&to=2026-12-01')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters.from', '2026-12-01')->where('filters.to', '2026-12-12')->has('rows', 1)->where('rows.0.audit_id', 'a3'));
        $this->get($this->base.'?group=login&status=failed&channel=nope')->assertInertia(fn (AssertableInertia $page) => $page->where('filters.channel', '')->has('rows', 1));
        $this->get($this->base.'?q=Wrong')->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 1));
        $this->get($this->base.'?from=2026-09-01&page=9')->assertInertia(fn (AssertableInertia $page) => $page->where('page', 1)->where('pages', 1)->has('rows', 5));

        $this->get($this->base.'?id=a1')->assertInertia(fn (AssertableInertia $page) => $page->where('entry.audit_id', 'a1')
            ->where('entry.details.changes.status.to', 'Approved')->where('entry.names.employee.e-cook', 'Cy Cook')->where('entry.names.user.u-hr', 'u-hr (@u-hr)'));

        $this->withSession(['step_up_until' => 0])->get($this->base.'?export=csv&q=x')->assertRedirectContains('/shared/user/step-up');

        $this->actingAs(Hr4Schema::user('u-staff'));
        $this->get($this->base)->assertForbidden();
        $this->get('/shared/rbac/audit-trail.php?actor=x')->assertStatus(308)->assertRedirect($this->base.'?actor=x');
    }

    public function test_a_confirmed_export_gives_files_that_open_only_with_their_password(): void
    {
        $this->upgrade();
        $root = ExportSchema::create();
        $this->actingAs(Hr4Schema::user('u-hr', ['audit.view' => 'all']));
        try {
            // PDF: the "Export ready" page shows the password; the downloaded file is encrypted with it.
            $page = $this->withSession(['step_up_until' => time() + 600])->get($this->base.'?export=pdf')->assertOk()->assertSee('Your export is ready');
            $row = DB::table('report_exports')->where('format', 'pdf')->first();
            $this->assertSame('confirm', $row->protection);
            $password = app(FieldCrypto::class)->decrypt($row->password_encrypted);
            $page->assertSee($password);
            $file = $this->get('/include/export-download.php?id='.$row->export_id)->assertOk()->assertDownload($row->file_name)
                ->baseResponse->getFile()->getPathname();
            $pdf = (string) file_get_contents($file);
            $this->assertStringStartsWith('%PDF', $pdf);
            $this->assertStringContainsString('/Encrypt', $pdf);
            if (trim((string) shell_exec('command -v pdftotext 2>/dev/null')) !== '') {
                // Poppler, where installed: no text without the password, the audit rows with it.
                exec('pdftotext '.escapeshellarg($file).' - 2>/dev/null', $locked, $lockedStatus);
                exec('pdftotext -upw '.escapeshellarg($password).' '.escapeshellarg($file).' - 2>/dev/null', $text, $openedStatus);
                $this->assertNotSame(0, $lockedStatus);
                $this->assertSame(0, $openedStatus);
                $this->assertStringContainsString('Approved leave', implode("\n", $text));
            }

            // Excel: a ZIP locked with AES-256 holding the workbook, which opens with that export's password.
            $this->get($this->base.'?export=xlsx')->assertOk()->assertSee('Your export is ready');
            $row = DB::table('report_exports')->where('format', 'xlsx')->first();
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($root.'/'.$row->file_path) === true);
            $this->assertFalse($zip->getFromIndex(0));
            $zip->setPassword(app(FieldCrypto::class)->decrypt($row->password_encrypted));
            $workbook = (string) tempnam(sys_get_temp_dir(), 'xlsx');
            file_put_contents($workbook, (string) $zip->getFromIndex(0));
            $zip->close();
            $sheet = IOFactory::load($workbook)->getActiveSheet();
            unlink($workbook);
            $this->assertSame('Audit trail', $sheet->getCell('A1')->getValue());
            $this->assertContains('Approved leave', array_merge(...$sheet->toArray()));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_without_the_upgrade_the_page_says_so(): void
    {
        $this->actingAs(Hr4Schema::user('u-hr', ['audit.view' => 'all']));
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('ready', false)->where('stats', null));
    }
}
