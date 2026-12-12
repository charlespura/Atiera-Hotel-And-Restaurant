<?php

namespace Tests\Feature\Hr1\Applicants;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class ApplicantFileTest extends TestCase
{
    private string $base = '/hr1/applicants/file';

    private string $private;

    private string $resume = 'resumes/2026/0123456789abcdef0123456789abcdef.pdf';

    private string $cover = 'coverletters/2026/fedcba9876543210fedcba9876543210.docx';

    private string $requirement = 'requirements/2026/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.png';

    private string $employeeDoc = 'documents/2026/bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.pdf';

    protected function setUp(): void
    {
        parent::setUp();
        Hr4Schema::access();
        Hr4Schema::shared();
        $this->private = sys_get_temp_dir().'/hr1-file-test-'.bin2hex(random_bytes(4));
        config(['filesystems.disks.legacy_private.root' => $this->private]);
        foreach ([$this->resume, $this->cover, $this->requirement, $this->employeeDoc] as $file) {
            File::ensureDirectoryExists(dirname($this->private.'/'.$file));
            File::put($this->private.'/'.$file, 'content of '.$file);
        }
        Schema::create('applicants', function (Blueprint $table): void {
            $table->string('applicant_id')->primary();
            foreach (['first_name', 'middle_name', 'last_name', 'email', 'phone', 'dob', 'gender', 'address'] as $column) {
                $table->string($column)->nullable();
            }
        });
        Schema::create('job_requisitions', function (Blueprint $table): void {
            $table->string('requisition_id')->primary();
            foreach (['department_id', 'position_id', 'contract_type_id', 'salary_min', 'salary_max', 'slots'] as $column) {
                $table->string($column)->nullable();
            }
        });
        Schema::create('job_postings', function (Blueprint $table): void {
            $table->string('posting_id')->primary();
            $table->string('requisition_id');
            $table->string('title')->nullable();
            $table->string('status')->nullable();
        });
        Schema::create('applications', function (Blueprint $table): void {
            $table->string('application_id')->primary();
            $table->string('applicant_id');
            $table->string('posting_id');
            $table->string('reference_no');
            $table->string('resume_path')->nullable();
            $table->string('cover_letter_path')->nullable();
        });
        Schema::create('interviews', function (Blueprint $table): void {
            $table->string('interview_id')->primary();
            $table->string('application_id');
        });
        Schema::create('interview_panel', function (Blueprint $table): void {
            $table->string('interview_id');
            $table->string('employee_id');
        });
        Schema::create('applicant_documents', function (Blueprint $table): void {
            $table->string('document_id')->primary();
            $table->string('application_id');
            $table->string('doc_type');
            $table->string('file_path')->nullable();
        });
        Schema::create('employee_documents', function (Blueprint $table): void {
            $table->string('doc_id')->primary();
            $table->string('employee_id');
            $table->string('doc_type');
            $table->string('file_reference')->nullable();
        });
        DB::table('departments')->insert([['department_id' => 'd1', 'name' => 'Kitchen'], ['department_id' => 'd2', 'name' => 'Hotel']]);
        DB::table('applicants')->insert(['applicant_id' => 'ap1', 'first_name' => 'Lia']);
        DB::table('job_requisitions')->insert(['requisition_id' => 'r1', 'department_id' => 'd1']);
        DB::table('job_postings')->insert(['posting_id' => 'jp1', 'requisition_id' => 'r1', 'title' => 'Cook']);
        DB::table('applications')->insert([
            ['application_id' => 'a1', 'applicant_id' => 'ap1', 'posting_id' => 'jp1', 'reference_no' => 'APP-1', 'resume_path' => $this->resume, 'cover_letter_path' => $this->cover],
            ['application_id' => 'a2', 'applicant_id' => 'ap1', 'posting_id' => 'jp1', 'reference_no' => 'APP-2', 'resume_path' => '../../.env', 'cover_letter_path' => null],
        ]);
        DB::table('applicant_documents')->insert(['document_id' => 'doc1', 'application_id' => 'a1', 'doc_type' => 'NBI', 'file_path' => $this->requirement]);
        DB::table('employees')->insert(['employee_id' => 'e1', 'department_id' => 'd2', 'first_name' => 'Ed']);
        DB::table('employee_documents')->insert([
            ['doc_id' => 'ed1', 'employee_id' => 'e1', 'doc_type' => 'Birth certificate', 'file_reference' => 'private:'.$this->employeeDoc],
            ['doc_id' => 'ed2', 'employee_id' => 'e1', 'doc_type' => 'Link', 'file_reference' => 'https://example.test/doc.pdf'],
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->private);
        parent::tearDown();
    }

    public function test_resume_and_cover_letter_follow_the_application_scope(): void
    {
        $this->get($this->base.'?application=a1')->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('other-dept', ['recruitment.application.view' => 'department']));
        DB::table('employees')->insert(['employee_id' => 'e-other', 'user_id' => 'other-dept', 'department_id' => 'd2']);
        $this->get($this->base.'?application=a1')->assertForbidden();

        $this->actingAs(Hr4Schema::user('hr', ['recruitment.application.view' => 'all']));
        $this->get($this->base.'?application=a1')->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="Resume-APP-1.pdf"')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($this->base.'?application=a1&file=cover')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=Cover-letter-APP-1.docx');
        $this->get($this->base.'?application=a2&file=cover')->assertNotFound();
        $this->get($this->base.'?application=a2')->assertNotFound();          // a path outside the upload pattern
        $this->get($this->base.'?application=missing')->assertNotFound();
    }

    public function test_interview_panel_members_may_open_the_resume(): void
    {
        DB::table('interviews')->insert(['interview_id' => 'i1', 'application_id' => 'a1']);
        DB::table('interview_panel')->insert(['interview_id' => 'i1', 'employee_id' => 'e-panel']);
        DB::table('employees')->insert(['employee_id' => 'e-panel', 'user_id' => 'panel', 'department_id' => 'd2']);
        $this->actingAs(Hr4Schema::user('panel', ['recruitment.application.view' => 'own']))
            ->get($this->base.'?application=a1')->assertOk();
    }

    public function test_requirements_201_documents_and_old_links(): void
    {
        $this->actingAs(Hr4Schema::user('none'));
        $this->get($this->base.'?document=doc1')->assertForbidden();
        $this->get($this->base.'?employee_doc=ed1')->assertForbidden();
        $this->get($this->base)->assertStatus(400);

        $this->actingAs(Hr4Schema::user('hr', ['onboarding.document.verify' => 'all', 'employee.sensitive.view' => 'all']));
        $this->get($this->base.'?document=doc1')->assertOk()->assertHeader('Content-Disposition', 'inline; filename="NBI-APP-1.png"');
        $this->get($this->base.'?document=missing')->assertNotFound();
        $this->get($this->base.'?employee_doc=ed1')->assertOk()->assertHeader('Content-Disposition', 'inline; filename="Birth-certificate.pdf"');
        $this->get($this->base.'?employee_doc=ed2')->assertNotFound();

        $this->get('/hr1/applicants/file.php?document=doc1')->assertStatus(308)->assertRedirect($this->base.'?document=doc1');
    }
}
