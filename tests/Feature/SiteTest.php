<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class SiteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::create('document_requests', function (Blueprint $t) {
            foreach (['employee_id', 'doc_type', 'status', 'verification_code', 'period_id', 'processed_at'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('payroll_periods', function (Blueprint $t) {
            $t->string('period_id');
            $t->string('name');
        });
        DB::table('employees')->insert(['employee_id' => 'e1', 'first_name' => 'Ana', 'last_name' => 'Cruz']);
        DB::table('document_requests')->insert(['employee_id' => 'e1', 'doc_type' => 'COE', 'status' => 'Ready', 'verification_code' => '3FA91C07BE', 'processed_at' => '2026-12-01 09:00:00']);
    }

    public function test_documents_verify_without_signing_in_and_are_rate_limited(): void
    {
        $this->get('/verify/document.php')->assertOk()->assertSee('Verify a document')->assertDontSee('Valid document');
        $this->get('/verify/document.php?code=3fa91c07be')->assertOk()->assertSee('Valid document.')->assertSee('Certificate of Employment')->assertSee('Ana Cruz')->assertSee('December 1, 2026');
        $this->get('/verify/document.php?code=0000000000')->assertSee('Not found.');
        for ($i = 0; $i < 20; $i++) {
            $this->get('/verify/document.php?code=0000000000');
        }
        $this->get('/verify/document.php?code=3FA91C07BE')->assertSee('Too many checks.');
    }

    public function test_old_site_addresses(): void
    {
        $this->get('/skill-and-technology.php')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('technology')->where('stack.0.title', 'Core Languages'));
        $this->get('/config/heartbeat.php')->assertNoContent();
        $this->actingAs(Hr4Schema::user('u-ana'));
        $this->get('/app-shell.php?page=/hr3/leave/leave.php?tab=mine')->assertRedirect('/hr3/leave/leave.php?tab=mine');
        $this->get('/app-shell.php?page=/AtieraHr3/hr3/leave/leave.php')->assertRedirect('/hr3/leave/leave.php');
        $this->get('/app-shell.php?page=https://evil.test/')->assertRedirect('/hr3/timesheet/dashboard.php');
        $this->get('/app-shell.php?page=/../etc/passwd')->assertRedirect('/hr3/timesheet/dashboard.php');
        $this->post('/app-shell.php')->assertStatus(405);
        $this->get('/fullscreen.php')->assertRedirect('/hr3/timesheet/dashboard.php');
        $this->get('/shared/employee/update-employee.php?id=e1')->assertStatus(308)->assertRedirect('/shared/employee/view-personal-details?id=e1');
    }
}
