<?php

namespace Tests\Feature\Hr4\Diagnostics;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class DiagnosticsTest extends TestCase
{
    private string $private;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::diagnostics();
        $this->private = sys_get_temp_dir().'/diag-test-'.bin2hex(random_bytes(4));
        config(['filesystems.disks.private_files.root' => $this->private]);
        DB::table('departments')->insert([['department_id' => 'd1', 'name' => 'Front Office', 'code' => 'HTL-FO'], ['department_id' => 'd2', 'name' => 'Kitchen', 'code' => 'KIT']]);
        DB::table('positions')->insert([['position_id' => 'p1', 'title' => 'Front Desk Agent', 'grade' => 'G2'], ['position_id' => 'p2', 'title' => 'HR Manager', 'grade' => 'G5']]);
        DB::table('diag_branches')->insert([
            ['branch_id' => 'b1', 'code' => 'CF-CUBAO', 'name' => 'CareFirst Cubao', 'region' => 'NCR', 'contact_no' => '02 1111', 'email' => 'cubao@clinic.test', 'address' => 'Cubao', 'is_active' => 1],
            ['branch_id' => 'b2', 'code' => 'CF-BGC', 'name' => 'CareFirst BGC', 'region' => 'NCR', 'contact_no' => '02 2222', 'email' => 'bgc@clinic.test', 'address' => 'BGC', 'is_active' => 1],
            ['branch_id' => 'b3', 'code' => 'MS-ALABANG', 'name' => 'MedSure Alabang', 'region' => 'South', 'contact_no' => '02 3333', 'email' => 'alabang@clinic.test', 'address' => 'Alabang', 'is_active' => 0],
        ]);
        DB::table('diag_packages')->insert([
            ['package_id' => 'pa', 'code' => 'A', 'name' => 'Package A', 'tier' => 'Manager', 'tests' => "CBC\nECG", 'is_active' => 1],
            ['package_id' => 'pc', 'code' => 'C', 'name' => 'Package C', 'tier' => 'Staff', 'tests' => "CBC\nUrinalysis", 'is_active' => 1],
        ]);
        DB::table('erp_settings')->insert([['setting_key' => 'diag_cc_emails', 'value' => 'hr@atiera.test', 'description' => 'HR copies']]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->private);
        parent::tearDown();
    }

    /** An employee with a complete profile (or the given fields blanked). */
    private function employee(string $id, array $grants, array $overrides = []): User
    {
        $user = Hr4Schema::user($id, $grants);
        DB::table('users')->where('user_id', $id)->update(['email' => $id.'@atiera.test']);
        DB::table('employees')->insert($overrides + [
            'employee_id' => 'e-'.$id, 'user_id' => $id, 'department_id' => 'd1', 'first_name' => 'Ana', 'middle_name' => 'Bautista', 'last_name' => 'Cruz',
            'position_id' => 'p1', 'dob' => now()->subYears(30)->toDateString(), 'gender' => 'Female', 'phone' => '0917 555 0192', 'status' => 'Active',
        ]);

        return $user;
    }

    private function submit(array $fields = []): TestResponse
    {
        return $this->post('/hr4/diagnostics/new', $fields + [
            'branch' => 'CareFirst Cubao (CF-CUBAO)', 'schedule_date' => now()->toDateString(), 'mobile' => '0917 555 0192', 'email' => 'Ana@Atiera.test',
        ]);
    }

    public function test_clinic_setup_needs_its_permission_and_saves_branches_packages_and_signatories(): void
    {
        $this->get('/hr4/diagnostics/setup')->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none'))->get('/hr4/diagnostics/setup')->assertForbidden();
        $this->get('/hr4/diagnostics/setup.php?tab=packages')->assertStatus(308)->assertRedirect('/hr4/diagnostics/setup?tab=packages');

        $this->actingAs($this->employee('hr', ['diagnostic.setup' => 'all'], ['position_id' => 'p2', 'first_name' => 'Hana', 'last_name' => 'Reyes']));
        $this->get('/hr4/diagnostics/setup?status=inactive')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr4/diagnostics/setup')->where('tab', 'branches')->where('activeCount', 2)
            ->has('branches', 1)->where('branches.0.code', 'MS-ALABANG')->where('branches.0.is_active', false)->where('regions', ['NCR', 'South']));

        $branch = ['action' => 'save_branch', 'code' => 'cf-ortigas', 'name' => 'CareFirst Ortigas', 'region' => 'NCR', 'contact_no' => '02 4444', 'email' => 'ortigas@clinic.test', 'address' => 'Ortigas', 'is_active' => '1'];
        $this->post('/hr4/diagnostics/setup', $branch)->assertRedirect('/hr4/diagnostics/setup?tab=branches')
            ->assertSessionHas('success', 'Branch CareFirst Ortigas saved. The scheduling form and auto-referral email use it right away.');
        $this->assertDatabaseHas('diag_branches', ['code' => 'CF-ORTIGAS', 'is_active' => 1]);
        // The same code again is refused, and what was typed comes back to the form.
        $this->post('/hr4/diagnostics/setup', ['name' => 'Copy'] + $branch)->assertSessionHas('danger')->assertSessionHas('diag_branch_form.name', 'Copy');
        $this->post('/hr4/diagnostics/setup', ['action' => 'save_branch', 'code' => 'X1'] + array_fill_keys(['name', 'region', 'contact_no', 'email', 'address'], ''))->assertSessionHas('danger');

        $this->post('/hr4/diagnostics/setup', ['action' => 'deactivate', 'branch_id' => 'b2'])->assertSessionHas('success');
        $this->assertDatabaseHas('diag_branches', ['branch_id' => 'b2', 'is_active' => 0]);

        $this->post('/hr4/diagnostics/setup', ['tab' => 'packages', 'action' => 'save_package', 'package_id' => 'pc', 'name' => 'Package C (staff)', 'tests' => "  CBC\r\nFecalysis  "])
            ->assertRedirect('/hr4/diagnostics/setup?tab=packages')->assertSessionHas('success', 'Package saved. New referral slips use it; slips already sent stay as they are.');
        $this->assertDatabaseHas('diag_packages', ['package_id' => 'pc', 'name' => 'Package C (staff)', 'is_active' => 0]);

        $this->post('/hr4/diagnostics/setup', ['tab' => 'signatories', 'action' => 'save_signatories', 'signatory_employee' => 'e-hr', 'cc_emails' => ''])
            ->assertSessionHas('danger', 'Enter at least one HR email to copy on referral emails.');
        $this->post('/hr4/diagnostics/setup', ['tab' => 'signatories', 'action' => 'save_signatories', 'signatory_employee' => 'e-hr', 'cc_emails' => 'hr@atiera.test, benefits@atiera.test',
            'bill_to' => 'Atiera Hotel', 'signature' => UploadedFile::fake()->image('sig.png', 300, 80)])
            ->assertSessionHas('success', 'Signatories and email settings saved.');
        $this->assertDatabaseHas('erp_settings', ['setting_key' => 'diag_signatory_employee', 'value' => 'e-hr']);
        $signature = (string) DB::table('erp_settings')->where('setting_key', 'diag_signatory_signature')->value('value');
        $this->assertFileExists($this->private.'/'.$signature);
        $this->get('/hr4/diagnostics/setup?tab=signatories')->assertInertia(fn (AssertableInertia $page) => $page->where('hasSignature', true)
            ->where('settings.bill_to', 'Atiera Hotel'));
        $this->get('/hr4/diagnostics/file?sig=main')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'diagnostics.settings.update']);
    }

    public function test_employees_file_a_request_from_their_profile_and_only_one_at_a_time(): void
    {
        $this->actingAs($this->employee('ana', ['diagnostic.request' => 'own']));
        $this->get('/hr4/diagnostics/new')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/diagnostics/new')
            ->where('blocked', false)->where('profile.patient_name', 'Cruz, Ana B.')->where('profile.age', 30)->where('profile.cost_center', 'Front Office')
            ->where('form.email', 'ana@atiera.test')->where('package.name', 'Package C')->has('branches', 2)->where('branches.1.label', 'CareFirst Cubao (CF-CUBAO)'));

        $this->submit(['schedule_date' => now()->subDay()->toDateString()])->assertRedirect('/hr4/diagnostics/new')
            ->assertSessionHas('danger', 'Choose a schedule date from today onwards. Past dates cannot be booked.')->assertSessionHas('diag_form.branch', 'CareFirst Cubao (CF-CUBAO)');
        $this->submit(['branch' => 'MedSure Alabang (MS-ALABANG)'])->assertSessionHas('danger', 'Choose a diagnostic center from the list.');
        $this->submit(['mobile' => 'call me'])->assertSessionHas('danger', 'Enter a valid mobile number, e.g. 0917 555 0192.');

        $response = $this->submit(['branch' => 'CF-CUBAO']);
        $request = DB::table('diag_requests')->first();
        $ref = 'DS'.now()->format('ymd').'FO0000001';
        $response->assertRedirect('/hr4/diagnostics/requests?id='.$request->request_id)
            ->assertSessionHas('success', 'Request submitted: '.$ref.'. HR will review it; you will be notified.');
        $this->assertSame([$ref, 'For Approval', 'b1', 'ana@atiera.test', 'Cruz, Ana B.', 30], [$request->ref_no, $request->status, $request->branch_id, $request->email, $request->patient_name, (int) $request->age]);
        $this->assertDatabaseHas('diag_request_events', ['request_id' => $request->request_id, 'action' => 'Submitted', 'actor_id' => 'ana']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'diagnostics.request.submit']);

        // A second request waits until the first is finished.
        $this->get('/hr4/diagnostics/new')->assertInertia(fn (AssertableInertia $page) => $page->where('blocked', true)->where('open.ref_no', $ref));
        $this->submit()->assertSessionHas('danger', 'You already have a check-up request in progress ('.$ref.', For Approval).');

        // Missing profile fields block the form.
        $this->actingAs($this->employee('ben', ['diagnostic.request' => 'own'], ['employee_id' => 'e-ben', 'dob' => null, 'gender' => '']));
        $this->get('/hr4/diagnostics/new')->assertInertia(fn (AssertableInertia $page) => $page->where('blocked', true)->where('profile.missing', ['date of birth', 'gender']));
        // Someone else's request is not shown.
        $this->get('/hr4/diagnostics/requests?id='.$request->request_id)->assertRedirect('/hr4/diagnostics/requests')
            ->assertSessionHas('danger', 'That request was not found, or it is not yours to view.');
    }

    public function test_a_request_goes_from_approval_to_billing(): void
    {
        $ana = $this->employee('ana', ['diagnostic.request' => 'own']);
        $hr = $this->employee('hr', ['diagnostic.request' => 'own', 'diagnostic.approve' => 'all', 'diagnostic.bill' => 'all'], ['first_name' => 'Hana', 'last_name' => 'Reyes', 'position_id' => 'p2']);
        DB::table('erp_settings')->insert(['setting_key' => 'diag_signatory_employee', 'value' => 'e-hr', 'description' => '']);
        $this->actingAs($ana);
        $this->submit();
        $id = (string) DB::table('diag_requests')->value('request_id');
        $url = '/hr4/diagnostics/requests?id='.$id;

        // The employee cannot approve; the approver's step needs diagnostic.approve.
        $this->post('/hr4/diagnostics/requests', ['request_id' => $id, 'action' => 'approve'])->assertForbidden();
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('mine', true)->where('canApprove', false)->where('step', 1)
            ->where('files.referral', null));

        $this->actingAs($hr);
        $this->get('/hr4/diagnostics/requests')->assertInertia(fn (AssertableInertia $page) => $page->where('view', null)->where('counts', ['For Approval' => 1])
            ->has('list.rows', 1));
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('canApprove', true)->where('autoPackage.name', 'Package C')
            ->where('tier', 'Staff')->has('packages', 2));
        $this->post('/hr4/diagnostics/requests', ['request_id' => $id, 'action' => 'return'])->assertSessionHas('danger', 'Add remarks so the employee knows what to fix.');
        // On a local machine nothing is emailed: the page links the slip instead. (CSRF checks are on outside the testing environment.)
        $this->app['env'] = 'local';
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->post('/hr4/diagnostics/requests', ['request_id' => $id, 'action' => 'approve', 'package_id' => 'pa', 'remarks' => ''])->assertRedirect($url)
            ->assertSessionHas('diag_receipt.title', 'Request approved!')->assertSessionHas('diag_receipt.to', ['cubao@clinic.test'])
            ->assertSessionHas('diag_receipt.cc', ['hr@atiera.test', 'ana@atiera.test'])->assertSessionHas('diag_receipt.sent', false)
            ->assertSessionHas('diag_notices', [['text' => 'Email to cubao@clinic.test was not sent (local mode). Open the referral slip instead:',
                'url' => '/hr4/diagnostics/file?id='.$id.'&f=referral']]);
        $this->app['env'] = 'testing';
        $row = DB::table('diag_requests')->where('request_id', $id)->first();
        $this->assertSame(['Approved - Pending Confirmation', 'pa', 'hr', 'cubao@clinic.test', 'Hana Reyes'], [$row->status, $row->package_id, $row->approved_by, $row->referral_sent_to, $row->signatory_name]);
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($this->private.'/'.$row->referral_file));
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('step', 2)->where('receipt.line', 'Referral slip generated automatically (Package A)')
            ->where('files.referral', '/hr4/diagnostics/file?id='.$id.'&f=referral')->has('branches', 1));
        $this->get('/hr4/diagnostics/file?id='.$id.'&f=referral')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'ana', 'title' => 'Check-up request approved']);

        $this->post('/hr4/diagnostics/requests', ['request_id' => $id, 'action' => 'reschedule', 'new_date' => now()->addDays(3)->toDateString(), 'mode' => 'direct', 'reason' => 'Slot full'])
            ->assertSessionHas('success');
        $row = DB::table('diag_requests')->where('request_id', $id)->first();
        $this->assertSame(['Confirmed / Endorsed', now()->addDays(3)->toDateString()], [$row->status, $row->schedule_date]);

        // The employee completes it with the routing slip.
        $this->actingAs($ana);
        $this->post('/hr4/diagnostics/requests', ['request_id' => $id, 'action' => 'complete', 'actual_date' => now()->toDateString()])
            ->assertSessionHas('danger', 'Please choose a file to upload.');
        $this->post('/hr4/diagnostics/requests', ['request_id' => $id, 'action' => 'complete', 'actual_date' => now()->toDateString(),
            'routing_slip' => UploadedFile::fake()->createWithContent('routing.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF")])
            ->assertSessionHas('success', 'Thank you! Your check-up is recorded as completed. HR will handle the clinic\'s billing.');
        $this->assertDatabaseHas('diag_requests', ['request_id' => $id, 'status' => 'Completed', 'routing_slip_name' => 'routing.pdf']);

        $this->actingAs($hr);
        $this->post('/hr4/diagnostics/requests', ['request_id' => $id, 'action' => 'bill', 'soa_ref' => 'SOA-1', 'soa_date' => now()->toDateString(), 'soa_amount' => '0', 'soa_due_date' => now()->toDateString()])
            ->assertSessionHas('danger', 'Fill in the SOA number, SOA date, billing amount and payment due date.');
        $this->post('/hr4/diagnostics/requests', ['request_id' => $id, 'action' => 'bill', 'soa_ref' => 'SOA-1', 'soa_date' => now()->toDateString(), 'soa_amount' => '2500.50', 'soa_due_date' => now()->addMonth()->toDateString()])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('diag_requests', ['request_id' => $id, 'status' => 'Billed / Closed', 'soa_ref' => 'SOA-1', 'billed_by' => 'hr']);
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('step', 5)->where('view.soa_amount', 2500.5)
            // Same-second events keep the legacy order (created_at, then event id), so only the set is checked here.
            ->where('events', fn ($events) => collect($events)->pluck('action')->sort()->values()->all() === ['Approved', 'Billed', 'Check-up completed', 'Rescheduled', 'Submitted']));

        $this->get('/hr4/diagnostics/reports')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/diagnostics/reports')
            ->where('totals', ['total' => 1, 'done' => 1, 'unbilled' => 0, 'billed' => 2500.5])
            ->where('byBranch.0', ['label' => 'CareFirst Cubao', 'requests' => 1, 'done' => 1, 'billed' => 2500.5])->has('ledger', 1));
        $this->get('/hr4/diagnostics/reports?from=2030-01-01&to=2029-01-01')->assertInertia(fn (AssertableInertia $page) => $page->where('dateError', true)
            ->where('filters.to', '')->where('totals.total', 0));
        $this->actingAs($ana)->get('/hr4/diagnostics/reports')->assertForbidden();
    }

    public function test_a_returned_request_is_edited_and_resubmitted_or_cancelled(): void
    {
        $ana = $this->employee('ana', ['diagnostic.request' => 'own']);
        $hr = $this->employee('hr', ['diagnostic.approve' => 'all']);
        $this->actingAs($ana);
        $this->submit();
        $id = (string) DB::table('diag_requests')->value('request_id');

        $this->actingAs($hr)->post('/hr4/diagnostics/requests', ['request_id' => $id, 'action' => 'return', 'remarks' => 'Pick another clinic'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('diag_requests', ['request_id' => $id, 'status' => 'Returned', 'latest_note' => 'Pick another clinic']);

        $this->actingAs($ana);
        $this->get('/hr4/diagnostics/new?id='.$id)->assertInertia(fn (AssertableInertia $page) => $page->where('editing.latest_note', 'Pick another clinic')
            ->where('form.branch', 'CareFirst Cubao (CF-CUBAO)')->where('blocked', false));
        $this->submit(['id' => $id, 'branch' => 'CareFirst BGC (CF-BGC)'])->assertRedirect('/hr4/diagnostics/requests?id='.$id)->assertSessionHas('success');
        $this->assertDatabaseHas('diag_requests', ['request_id' => $id, 'status' => 'For Approval', 'branch_id' => 'b2']);
        $this->assertSame(1, DB::table('diag_requests')->count());
        $this->get('/hr4/diagnostics/new?id='.$id)->assertRedirect('/hr4/diagnostics/requests')->assertSessionHas('warning');
        $this->post('/hr4/diagnostics/requests', ['request_id' => $id, 'action' => 'cancel'])->assertSessionHas('danger', 'Only your own returned request can be cancelled.');

        $this->actingAs($hr)->post('/hr4/diagnostics/requests', ['request_id' => $id, 'action' => 'return', 'remarks' => 'Still not right']);
        $this->actingAs($ana)->post('/hr4/diagnostics/requests', ['request_id' => $id, 'action' => 'cancel'])->assertSessionHas('info');
        $this->assertDatabaseHas('diag_requests', ['request_id' => $id, 'status' => 'Cancelled']);
        $this->get('/hr4/diagnostics/new')->assertInertia(fn (AssertableInertia $page) => $page->where('open', null)->where('blocked', false));
    }

    /** Ana's request, approved by HR while emails wait in the queue. Returns its id. */
    private function approvedRequest(): string
    {
        DB::unprepared((string) file_get_contents(database_path('migrations/20270109_queue_jobs.sql')));
        config(['queue.default' => 'database', 'mail.default' => 'array']);
        $this->actingAs($this->employee('ana', ['diagnostic.request' => 'own']));
        $this->submit();
        $id = (string) DB::table('diag_requests')->value('request_id');
        $this->actingAs($this->employee('hr', ['diagnostic.approve' => 'all'], ['first_name' => 'Hana', 'last_name' => 'Reyes', 'position_id' => 'p2']));
        $this->post('/hr4/diagnostics/requests', ['request_id' => $id, 'action' => 'approve', 'package_id' => 'pa', 'remarks' => ''])
            ->assertSessionHas('diag_receipt.sent', true)->assertSessionHas('diag_receipt.to', ['cubao@clinic.test']);

        return $id;
    }

    private function referralJobs(): int
    {
        return DB::table('jobs')->where('payload', 'like', '%SendReferralEmail%')->count();
    }

    private function work(): void
    {
        $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--memory' => 4096, '--quiet' => true]);
    }

    /** @return list<Email> the referral emails that went out */
    private function referralEmails(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()->map(fn ($sent) => $sent->getOriginalMessage())
            ->filter(fn (Email $email): bool => str_starts_with((string) $email->getSubject(), 'For Package'))->values()->all();
    }

    public function test_the_worker_emails_the_referral_slip_to_the_clinic(): void
    {
        $this->approvedRequest();
        $this->assertSame([1, []], [$this->referralJobs(), $this->referralEmails()]);
        $this->assertStringNotContainsString('clinic.test', (string) DB::table('jobs')->where('payload', 'like', '%SendReferralEmail%')->value('payload'));

        $this->work();
        $this->assertSame(0, $this->referralJobs());
        $emails = $this->referralEmails();
        $this->assertCount(1, $emails);
        $this->assertSame('cubao@clinic.test', $emails[0]->getTo()[0]->getAddress());
        $this->assertSame(['hr@atiera.test', 'ana@atiera.test'], array_map(fn ($address) => $address->getAddress(), $emails[0]->getCc()));
        $this->assertSame('REF-'.DB::table('diag_requests')->value('ref_no').'.pdf', $emails[0]->getAttachments()[0]->getFilename());
        $this->assertStringStartsWith('%PDF', $emails[0]->getAttachments()[0]->getBody());
    }

    public function test_a_slip_that_was_replaced_before_it_was_sent_never_reaches_the_old_clinic(): void
    {
        $id = $this->approvedRequest();
        $this->post('/hr4/diagnostics/requests', ['request_id' => $id, 'action' => 'change_branch', 'branch_id' => 'b2', 'new_date' => '', 'reason' => 'Closer to home'])
            ->assertSessionHas('diag_receipt.sent', true);
        $this->assertSame(2, $this->referralJobs());

        $this->work();
        $this->assertSame(['bgc@clinic.test'], array_map(fn (Email $email) => $email->getTo()[0]->getAddress(), $this->referralEmails()));
    }

    public function test_hr_is_told_when_the_referral_email_could_not_be_sent(): void
    {
        $id = $this->approvedRequest();
        DB::table('jobs')->where('payload', 'not like', '%SendReferralEmail%')->delete();
        Mail::shouldReceive('html')->times(4)->andThrow(new RuntimeException('Mail server is down'));
        auth()->logout(); // the worker has nobody signed in
        $told = fn (): array => DB::table('notifications')->where('title', 'like', 'Referral email not sent%')->get(['recipient_id', 'source_id'])->map(fn ($row): array => (array) $row)->all();
        foreach ([30, 120, 600] as $wait) {
            $this->work();
            $this->assertSame([1, []], [$this->referralJobs(), $told()]);
            $this->travel($wait + 1)->seconds();
        }
        $this->work();
        $this->assertSame([0, [['recipient_id' => 'hr', 'source_id' => $id]]], [$this->referralJobs(), $told()]);
        $this->assertDatabaseHas('diag_requests', ['request_id' => $id, 'status' => 'Approved - Pending Confirmation']);
    }
}
