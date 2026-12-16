<?php

use App\Exceptions\RuleViolation;
use App\Http\Middleware\AuditRequest;
use App\Hr1\Recruitment\Careers\ApplicantFiles;
use App\Support\FieldCrypto;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

function careersPortalTables(): void
{
    Schema::create('erp_sequences', function (Blueprint $t): void {
        $t->string('prefix', 8);
        $t->smallInteger('year');
        $t->integer('last_no')->default(0);
        $t->primary(['prefix', 'year']);
    });
    Schema::create('departments', function (Blueprint $t): void {
        $t->string('department_id')->primary();
        $t->string('name');
    });
    Schema::create('contract_types', function (Blueprint $t): void {
        $t->string('contract_type_id')->primary();
        $t->string('name');
    });
    Schema::create('positions', function (Blueprint $t): void {
        $t->string('position_id')->primary();
        $t->string('title');
    });
    Schema::create('job_requisitions', function (Blueprint $t): void {
        $t->string('requisition_id')->primary();
        $t->string('department_id');
        $t->string('position_id');
        $t->string('contract_type_id')->nullable();
        $t->integer('slots')->default(1);
        $t->decimal('salary_min', 12, 2)->nullable();
        $t->decimal('salary_max', 12, 2)->nullable();
        $t->string('status')->default('Approved');
        $t->string('requested_by');
        $t->timestamp('created_at')->nullable();
    });
    Schema::create('job_postings', function (Blueprint $t): void {
        $t->string('posting_id')->primary();
        $t->string('requisition_id');
        $t->string('title');
        $t->text('description');
        $t->text('qualifications');
        $t->text('screening_questions')->nullable();
        $t->string('location')->nullable();
        $t->boolean('show_salary')->default(false);
        $t->date('opens_at');
        $t->date('closes_at')->nullable();
        $t->string('status')->default('Draft');
        $t->string('created_by');
        $t->timestamp('created_at')->nullable();
    });
    Schema::create('applicants', function (Blueprint $t): void {
        $t->string('applicant_id')->primary();
        $t->string('email')->unique();
        $t->string('password_hash');
        $t->dateTime('email_verified_at')->nullable();
        $t->string('verify_token_hash')->nullable();
        $t->dateTime('verify_expires_at')->nullable();
        $t->string('reset_token_hash')->nullable();
        $t->dateTime('reset_expires_at')->nullable();
        $t->string('first_name');
        $t->string('middle_name')->nullable();
        $t->string('last_name');
        $t->string('phone')->nullable();
        $t->date('dob')->nullable();
        $t->string('gender')->nullable();
        $t->text('address')->nullable();
        $t->dateTime('consent_accepted_at');
        $t->dateTime('created_at')->nullable();
        $t->string('resume_path')->nullable();
        $t->string('resume_name')->nullable();
        $t->dateTime('resume_updated_at')->nullable();
        $t->string('cover_letter_path')->nullable();
        $t->string('cover_letter_name')->nullable();
        $t->text('cover_letter_text')->nullable();
        $t->text('saved_answers')->nullable();
    });
    Schema::create('applications', function (Blueprint $t): void {
        $t->string('application_id')->primary();
        $t->string('reference_no')->unique();
        $t->string('posting_id');
        $t->string('applicant_id');
        $t->string('resume_path')->nullable();
        $t->text('cover_letter')->nullable();
        $t->string('cover_letter_path')->nullable();
        $t->text('answers')->nullable();
        $t->string('stage')->default('New');
        $t->timestamp('created_at')->nullable();
        $t->timestamp('updated_at')->nullable();
    });
    Schema::create('application_stage_history', function (Blueprint $t): void {
        $t->string('id')->primary();
        $t->string('application_id');
        $t->string('from_stage')->nullable();
        $t->string('to_stage');
        $t->text('note')->nullable();
        $t->string('changed_by')->nullable();
        $t->timestamp('changed_at')->nullable();
    });
    Schema::create('interviews', function (Blueprint $t): void {
        $t->string('interview_id')->primary();
        $t->string('application_id');
        $t->string('round');
        $t->dateTime('scheduled_at')->nullable();
        $t->string('mode');
        $t->string('location_or_link')->nullable();
        $t->string('status');
        $t->timestamp('created_at')->nullable();
    });
    Schema::create('job_offers', function (Blueprint $t): void {
        $t->string('offer_id')->primary();
        $t->string('application_id');
        $t->string('position_id');
        $t->string('contract_type_id');
        $t->decimal('salary_amount', 12, 2);
        $t->date('start_date');
        $t->date('expires_at');
        $t->text('notes')->nullable();
        $t->string('status');
        $t->string('created_by');
        $t->string('approved_by')->nullable();
        $t->dateTime('approved_at')->nullable();
        $t->dateTime('responded_at')->nullable();
        $t->timestamp('created_at')->nullable();
    });
    Schema::create('applicant_documents', function (Blueprint $t): void {
        $t->string('document_id')->primary();
        $t->string('application_id');
        $t->string('doc_type');
        $t->string('file_path')->nullable();
        $t->string('id_number')->nullable();
        $t->string('status')->default('Pending');
        $t->string('verified_by')->nullable();
        $t->string('remarks')->nullable();
        $t->timestamp('updated_at')->nullable();
    });
}

function careersPortalApplicant(bool $verified = true, ?string $id = null, ?string $email = null): array
{
    $id ??= (string) Str::uuid();
    $token = bin2hex(random_bytes(32));
    DB::table('applicants')->insert([
        'applicant_id' => $id, 'email' => $email ?? $id.'@example.test', 'password_hash' => Hash::make('Password123!'),
        'email_verified_at' => $verified ? now() : null, 'first_name' => 'Casey', 'last_name' => 'Applicant', 'consent_accepted_at' => now(), 'created_at' => now(),
    ]);
    Cache::put('applicant-session:'.hash('sha256', $token), $id, 900);

    return [$id, $token];
}

function careersPortalPosting(string $status = 'Published', ?string $id = null): string
{
    $department = 'dept-careers';
    $contract = 'contract-careers';
    $req = (string) Str::uuid();
    $id ??= (string) Str::uuid();
    DB::table('departments')->updateOrInsert(['department_id' => $department], ['name' => 'Guest Services']);
    DB::table('contract_types')->updateOrInsert(['contract_type_id' => $contract], ['name' => 'Full time']);
    DB::table('job_requisitions')->insert(['requisition_id' => $req, 'department_id' => $department, 'position_id' => 'position-careers', 'contract_type_id' => $contract, 'requested_by' => 'manager', 'created_at' => now()]);
    DB::table('job_postings')->insert(['posting_id' => $id, 'requisition_id' => $req, 'title' => 'Front Desk Associate', 'description' => 'Welcome hotel guests.', 'qualifications' => 'Customer service experience.', 'screening_questions' => '[]', 'location' => 'Manila', 'opens_at' => now()->subDay()->toDateString(), 'closes_at' => now()->addDay()->toDateString(), 'status' => $status, 'created_by' => 'recruiter', 'created_at' => now()]);

    return $id;
}

beforeEach(function (): void {
    careersPortalTables();
    config(['filesystems.disks.private_files.root' => storage_path('framework/testing/careers-'.Str::uuid())]);
});

afterEach(function (): void {
    File::deleteDirectory(config('filesystems.disks.private_files.root'));
});

it('shows only published open careers listings through current and legacy URLs', function (): void {
    careersPortalPosting('Published', 'open-job');
    careersPortalPosting('Draft', 'draft-job');

    $this->get('/careers')->assertOk()->assertInertia(fn ($page) => $page->component('careers/index')
        ->where('jobs.0.posting_id', 'open-job')->has('jobs', 1));
    $this->get('/careers/index.php')->assertOk()->assertInertia(fn ($page) => $page->component('careers/index')->has('jobs', 1));
});

it('keeps applicant sessions separate from staff sessions and scopes application records', function (): void {
    careersPortalPosting('Published', 'owned-job');
    [$first,$token] = careersPortalApplicant(true, 'applicant-one');
    careersPortalApplicant(true, 'applicant-two');
    DB::table('applications')->insert([
        'application_id' => 'private-app', 'reference_no' => 'APP-2026-00001', 'posting_id' => 'owned-job', 'applicant_id' => 'applicant-two',
        'stage' => 'New', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->get('/careers/profile')->assertRedirect('/careers/account?next=%2Fcareers%2Fprofile');
    $response = $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->get('/careers/my-applications?id=private-app');
    $response->assertOk()->assertInertia(fn ($page) => $page->component('careers/my-applications')
        ->where('selected', null)->has('applications', 0));
});

it('submits a quick application with an applicant-owned private resume copy and stage history', function (): void {
    careersPortalPosting('Published', 'quick-job');
    [$applicantId,$token] = careersPortalApplicant(true, 'quick-applicant');
    $relative = 'applicantprofile/'.now()->format('Y').'/'.str_repeat('a', 32).'.pdf';
    $absolute = config('filesystems.disks.private_files.root').'/'.$relative;
    File::ensureDirectoryExists(dirname($absolute));
    File::put($absolute, "%PDF-1.4\n%%EOF");
    DB::table('applicants')->where('applicant_id', $applicantId)->update(['resume_path' => $relative, 'resume_name' => 'Resume.pdf']);

    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->post('/careers/apply', [
        'posting_id' => 'quick-job', 'quick' => '1', 'remember' => '0', 'answers' => [],
    ])->assertRedirectContains('/careers/my-applications?id=');

    $application = DB::table('applications')->where('applicant_id', $applicantId)->first();
    expect($application)->not->toBeNull()
        ->and($application->stage)->toBe('New')
        ->and($application->resume_path)->not->toBe($relative)
        ->and(DB::table('application_stage_history')->where('application_id', $application->application_id)->count())->toBe(1)
        ->and(DB::table('application_stage_history')->where('application_id', $application->application_id)->value('to_stage'))->toBe('New');
});
it('records privacy consent and hashes applicant passwords at registration', function (): void {
    Mail::fake();
    $response = $this->post('/careers/account', [
        'action' => 'register', 'first_name' => 'New', 'last_name' => 'Applicant', 'email' => 'new.applicant@example.test',
        'password' => 'Password123!', 'password_confirm' => 'Password123!', 'consent' => '1',
    ])->assertRedirect('/careers/account?action=verify-pending')->assertCookie('ATIERA_CAREERS');

    $row = DB::table('applicants')->where('email', 'new.applicant@example.test')->first();
    expect($row)->not->toBeNull()
        ->and(Hash::check('Password123!', $row->password_hash))->toBeTrue()
        ->and($row->consent_accepted_at)->not->toBeNull()
        ->and($row->verify_token_hash)->toMatch('/^[a-f0-9]{64}$/');
});

function careersPortalApplication(string $applicantId, string $stage = 'Offer'): string
{
    $posting = careersPortalPosting();
    $id = (string) Str::uuid();
    DB::table('applications')->insert([
        'application_id' => $id, 'reference_no' => 'APP-'.Str::random(12),
        'posting_id' => $posting, 'applicant_id' => $applicantId, 'stage' => $stage,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return $id;
}

function careersPortalOffer(string $application, string $status = 'Sent', bool $expired = false): string
{
    $id = (string) Str::uuid();
    DB::table('job_offers')->insert([
        'offer_id' => $id, 'application_id' => $application, 'position_id' => 'position-careers',
        'contract_type_id' => 'contract-careers', 'salary_amount' => 20000,
        'start_date' => now()->addWeek()->toDateString(),
        'expires_at' => ($expired ? now()->subDay() : now()->addDay())->toDateString(),
        'status' => $status, 'created_by' => 'recruiter', 'created_at' => now(),
    ]);

    return $id;
}

it('requires verified email before submitting or editing an applicant profile', function (): void {
    [, $token] = careersPortalApplicant(false);
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->post('/careers/profile', [
        'action' => 'details', 'phone' => '09123456789',
    ])->assertRedirect('/careers/account?action=verify-pending');
});

it('rotates applicant sessions on login and invalidates them on logout', function (): void {
    [$id, $oldToken] = careersPortalApplicant();
    $email = DB::table('applicants')->where('applicant_id', $id)->value('email');
    $this->withUnencryptedCookie('ATIERA_CAREERS', $oldToken)->post('/careers/account', [
        'action' => 'login', 'email' => $email, 'password' => 'Password123!', 'next' => '//outside.test',
    ])->assertRedirect('/careers')->assertCookie('ATIERA_CAREERS');
    expect(Cache::has('applicant-session:'.hash('sha256', $oldToken)))->toBeFalse();

    [, $token] = careersPortalApplicant();
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->get('/careers/account?action=keepalive')->assertJson(['signedIn' => true]);
    $this->post('/careers/account', ['action' => 'logout'])->assertRedirect('/careers');
    $this->get('/careers/account?action=keepalive')->assertJson(['signedIn' => false]);
});

it('expires an idle applicant session after fifteen minutes', function (): void {
    [, $token] = careersPortalApplicant();
    $this->travel(16)->minutes();
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->get('/careers/profile')->assertRedirectContains('/careers/account');
    $this->travelBack();
});

it('consumes verification and password reset tokens only once', function (): void {
    [$id] = careersPortalApplicant(false);
    $verification = str_repeat('b', 64);
    DB::table('applicants')->where('applicant_id', $id)->update([
        'verify_token_hash' => hash('sha256', $verification), 'verify_expires_at' => now()->addHour(),
    ]);
    $this->get('/careers/account?action=verify&token='.$verification)->assertRedirect('/careers');
    $this->get('/careers/account?action=verify&token='.$verification)->assertSessionHas('danger');
    $reset = str_repeat('c', 64);
    DB::table('applicants')->where('applicant_id', $id)->update([
        'reset_token_hash' => hash('sha256', $reset), 'reset_expires_at' => now()->addHour(),
    ]);
    $payload = ['action' => 'reset', 'token' => $reset, 'password' => 'ChangedPassword123!', 'password_confirm' => 'ChangedPassword123!'];
    $this->post('/careers/account', $payload)->assertRedirect('/careers/my-applications');
    expect(Hash::check('ChangedPassword123!', DB::table('applicants')->where('applicant_id', $id)->value('password_hash')))->toBeTrue();
    $this->post('/careers/account', $payload)->assertSessionHas('danger');
});

it('accepts a sent offer and creates the eight pre-employment requirements once', function (): void {
    [$id, $token] = careersPortalApplicant();
    $application = careersPortalApplication($id);
    $offer = careersPortalOffer($application);
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->post('/careers/my-applications', [
        'action' => 'accept_offer', 'application_id' => $application,
    ])->assertSessionHas('success');
    expect(DB::table('job_offers')->where('offer_id', $offer)->value('status'))->toBe('Accepted')
        ->and(DB::table('applicant_documents')->where('application_id', $application)->count())->toBe(8);
    $this->post('/careers/my-applications', ['action' => 'accept_offer', 'application_id' => $application])->assertSessionHas('warning');
    $this->get('/careers/my-applications?id='.$application)->assertOk()->assertInertia(fn ($page) => $page
        ->where('detail.offer.status', 'Accepted')->has('detail.documents', 8));
});

it('refuses expired offers and offers owned by another applicant', function (): void {
    [$id, $token] = careersPortalApplicant();
    [$other] = careersPortalApplicant();
    $application = careersPortalApplication($id);
    $offer = careersPortalOffer($application, expired: true);
    $private = careersPortalApplication($other);
    $privateOffer = careersPortalOffer($private);
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->post('/careers/my-applications', [
        'action' => 'accept_offer', 'application_id' => $application,
    ])->assertSessionHas('warning');
    $this->post('/careers/my-applications', ['action' => 'accept_offer', 'application_id' => $private])->assertSessionHas('danger');
    expect(DB::table('job_offers')->where('offer_id', $offer)->value('status'))->toBe('Expired')
        ->and(DB::table('job_offers')->where('offer_id', $privateOffer)->value('status'))->toBe('Sent')
        ->and(DB::table('applicant_documents')->count())->toBe(0);
    $this->get('/careers/file?application='.$private)->assertNotFound();
});

it('withdraws active applications and cancels pending offers', function (): void {
    [$id, $token] = careersPortalApplicant();
    $application = careersPortalApplication($id);
    $offer = careersPortalOffer($application);
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->post('/careers/my-applications', [
        'action' => 'withdraw', 'application_id' => $application,
    ])->assertSessionHas('info');
    expect(DB::table('applications')->where('application_id', $application)->value('stage'))->toBe('Withdrawn')
        ->and(DB::table('job_offers')->where('offer_id', $offer)->value('status'))->toBe('Withdrawn')
        ->and(DB::table('application_stage_history')->where('application_id', $application)->value('to_stage'))->toBe('Withdrawn');
});

it('counts uncommitted file copies toward the applicant storage limit', function (): void {
    [$id, $token] = careersPortalApplicant();
    $relative = 'applicantprofile/'.now()->format('Y').'/'.str_repeat('d', 32).'.pdf';
    $absolute = config('filesystems.disks.private_files.root').'/'.$relative;
    File::ensureDirectoryExists(dirname($absolute));
    File::put($absolute, '%PDF-1.4');
    DB::table('applicants')->where('applicant_id', $id)->update(['resume_path' => $relative]);
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->get('/careers/profile')->assertOk();
    $files = app(ApplicantFiles::class);
    for ($i = 0; $i < 19; $i++) {
        $files->copy($relative, 'resumes');
    }
    expect(fn () => $files->copy($relative, 'resumes'))->toThrow(RuleViolation::class, 'up to 20 files');
});

it('encrypts requirement numbers and refuses changes to verified documents', function (): void {
    config(['atiera.data_key' => base64_encode(str_repeat('k', 32))]);
    [$id, $token] = careersPortalApplicant();
    $application = careersPortalApplication($id);
    DB::table('applicant_documents')->insert([
        'document_id' => 'sss-requirement', 'application_id' => $application, 'doc_type' => 'SSS', 'status' => 'Pending',
    ]);
    $pdf = fn () => UploadedFile::fake()->createWithContent('sss.pdf', "%PDF-1.4\n%%EOF");
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->post('/careers/my-applications', [
        'action' => 'upload_doc', 'application_id' => $application, 'doc_type' => 'SSS', 'id_number' => '12 345-6789', 'file' => $pdf(),
    ])->assertSessionHas('success');
    $document = DB::table('applicant_documents')->where('document_id', 'sss-requirement')->first();
    expect($document->status)->toBe('Submitted')
        ->and($document->id_number)->toStartWith('enc:v1:')
        ->and(app(FieldCrypto::class)->decrypt($document->id_number))->toBe('12345-6789');
    $this->get('/careers/file?document=sss-requirement')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    DB::table('applicant_documents')->where('document_id', 'sss-requirement')->update(['status' => 'Verified']);
    $this->post('/careers/my-applications', [
        'action' => 'upload_doc', 'application_id' => $application, 'doc_type' => 'SSS', 'file' => $pdf(),
    ])->assertSessionHas('warning');
    expect(DB::table('applicant_documents')->where('document_id', 'sss-requirement')->value('file_path'))->toBe($document->file_path);
});

it('requires every screening answer and preserves knockout flags without rejecting the application', function (): void {
    $posting = careersPortalPosting();
    DB::table('job_postings')->where('posting_id', $posting)->update([
        'screening_questions' => json_encode([['q' => 'Can you work weekends?', 'type' => 'yesno', 'knockout' => 'Yes']]),
    ]);
    [$id, $token] = careersPortalApplicant();
    $payload = ['posting_id' => $posting, 'resume_source' => 'new', 'remember' => '0'];
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->post('/careers/apply', $payload)->assertSessionHas('danger', 'Please answer every screening question.');
    $payload['answers'] = ['Can you work weekends?' => 'No'];
    $payload['resume'] = UploadedFile::fake()->createWithContent('resume.pdf', "%PDF-1.4\n%%EOF");
    $this->post('/careers/apply', $payload)->assertSessionHas('success');
    $application = DB::table('applications')->where('applicant_id', $id)->first();
    expect($application->stage)->toBe('New')
        ->and(json_decode($application->answers, true)['knockout_flags'])->toBe(['Can you work weekends?']);
    $this->post('/careers/apply', ['posting_id' => $posting])->assertSessionHas('info', 'You already applied for this job.');
    expect(DB::table('applications')->where('applicant_id', $id)->count())->toBe(1);
});

it('declines an offer by withdrawing the application and recording history', function (): void {
    [$id, $token] = careersPortalApplicant();
    $application = careersPortalApplication($id);
    $offer = careersPortalOffer($application);
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->post('/careers/my-applications', [
        'action' => 'decline_offer', 'application_id' => $application,
    ])->assertSessionHas('success');
    expect(DB::table('job_offers')->where('offer_id', $offer)->value('status'))->toBe('Declined')
        ->and(DB::table('applications')->where('application_id', $application)->value('stage'))->toBe('Withdrawn')
        ->and(DB::table('application_stage_history')->where('application_id', $application)->value('note'))->toBe('Offer declined by applicant');
});

it('shows working verification and reset links in local development', function (): void {
    $this->withoutMiddleware([PreventRequestForgery::class, AuditRequest::class]);
    app()->instance('env', 'local');
    $registered = $this->post('/careers/account', [
        'action' => 'register', 'first_name' => 'Local', 'last_name' => 'Applicant', 'email' => 'local@example.test',
        'password' => 'Password123!', 'password_confirm' => 'Password123!', 'consent' => '1',
    ])->assertRedirect('/careers/account?action=verify-pending')->assertSessionHas('careers.dev_mail_link');
    $link = session('careers.dev_mail_link.url');
    $this->withUnencryptedCookie('ATIERA_CAREERS', $registered->getCookie('ATIERA_CAREERS', false)->getValue())
        ->get('/careers/account?action=verify-pending')->assertInertia(fn ($page) => $page->where('devMailLink.url', $link));
    $this->get($link)->assertRedirect('/careers');
    expect(DB::table('applicants')->where('email', 'local@example.test')->value('email_verified_at'))->not->toBeNull();
    $this->post('/careers/account', ['action' => 'forgot', 'email' => 'local@example.test'])->assertSessionHas('careers.dev_mail_link');
    $reset = session('careers.dev_mail_link.url');
    $this->get($reset)->assertInertia(fn ($page) => $page->where('action', 'reset')->where('resetToken', fn ($token) => is_string($token) && strlen($token) === 64));
});

it('never exposes development email links outside local mode', function (): void {
    $this->withoutMiddleware([PreventRequestForgery::class, AuditRequest::class]);
    app()->instance('env', 'production');
    Mail::fake();
    $this->post('/careers/account', [
        'action' => 'register', 'first_name' => 'Production', 'last_name' => 'Applicant', 'email' => 'production@example.test',
        'password' => 'Password123!', 'password_confirm' => 'Password123!', 'consent' => '1',
    ])->assertRedirect('/careers/account?action=verify-pending')->assertSessionMissing('careers.dev_mail_link');
    $this->withSession(['careers.dev_mail_link' => ['url' => '/secret', 'subject' => 'Hidden']])
        ->get('/careers/account')->assertInertia(fn ($page) => $page->where('devMailLink', null));
});

function careersPortalSavedResume(string $applicantId): string
{
    $relative = 'applicantprofile/'.now()->format('Y').'/'.bin2hex(random_bytes(16)).'.pdf';
    $absolute = config('filesystems.disks.private_files.root').'/'.$relative;
    File::ensureDirectoryExists(dirname($absolute));
    File::put($absolute, "%PDF-1.4\n%%EOF");
    DB::table('applicants')->where('applicant_id', $applicantId)->update(['resume_path' => $relative, 'resume_name' => 'Saved resume.pdf']);

    return $relative;
}

it('quick applies with saved answers and leaves the saved profile untouched', function (): void {
    $posting = careersPortalPosting();
    DB::table('job_postings')->where('posting_id', $posting)->update([
        'screening_questions' => json_encode([['q' => 'Can you work weekends?', 'type' => 'yesno', 'knockout' => 'Yes']]),
    ]);
    [$id, $token] = careersPortalApplicant();
    $resume = careersPortalSavedResume($id);
    $saved = json_encode(['Can you work weekends?' => 'No']);
    DB::table('applicants')->where('applicant_id', $id)->update(['saved_answers' => $saved, 'cover_letter_text' => 'Saved letter']);
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->post('/careers/apply', [
        'posting_id' => $posting, 'quick' => '1', 'remember' => '1',
        'answers' => ['Can you work weekends?' => 'Yes'], 'cover_letter' => 'Replacement letter',
    ])->assertSessionHas('success');
    $application = DB::table('applications')->where('applicant_id', $id)->first();
    expect(json_decode($application->answers, true))->toBe([
        'answers' => ['Can you work weekends?' => 'No'], 'knockout_flags' => ['Can you work weekends?'],
    ])->and($application->cover_letter)->toBe('Saved letter');
    $this->assertDatabaseHas('applicants', ['applicant_id' => $id, 'resume_path' => $resume, 'saved_answers' => $saved, 'cover_letter_text' => 'Saved letter']);
    expect(File::exists(config('filesystems.disks.private_files.root').'/'.$resume))->toBeTrue();
});

it('does not enable quick apply using answers or a resume supplied only in the request', function (): void {
    $posting = careersPortalPosting();
    DB::table('job_postings')->where('posting_id', $posting)->update([
        'screening_questions' => json_encode([['q' => 'Experience?', 'type' => 'text']]),
    ]);
    [$id, $token] = careersPortalApplicant();
    careersPortalSavedResume($id);
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->post('/careers/apply', [
        'posting_id' => $posting, 'quick' => '1', 'answers' => ['Experience?' => 'Five years'],
    ])->assertSessionHas('danger', 'Please answer every screening question.');
    DB::table('applicants')->where('applicant_id', $id)->update(['saved_answers' => json_encode(['Experience?' => '0']), 'resume_path' => null]);
    $this->post('/careers/apply', [
        'posting_id' => $posting, 'quick' => '1',
        'resume' => UploadedFile::fake()->createWithContent('resume.pdf', "%PDF-1.4\n%%EOF"),
    ])->assertSessionHas('danger', 'Upload a resume or choose your saved resume.');
    expect(DB::table('applications')->where('applicant_id', $id)->count())->toBe(0);
});

it('recognizes zero as a saved screening answer and keeps saved files when remembering a full application', function (): void {
    $posting = careersPortalPosting();
    DB::table('job_postings')->where('posting_id', $posting)->update([
        'screening_questions' => json_encode([['q' => 'Years of experience?', 'type' => 'text']]),
    ]);
    [$id, $token] = careersPortalApplicant();
    $resume = careersPortalSavedResume($id);
    DB::table('applicants')->where('applicant_id', $id)->update([
        'saved_answers' => json_encode(['Years of experience?' => '0']), 'cover_letter_text' => 'Keep this saved letter',
    ]);
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->get('/careers')->assertInertia(fn ($page) => $page->where('quickApplyPostingIds', [$posting]));
    $this->post('/careers/apply', [
        'posting_id' => $posting, 'resume_source' => 'saved', 'cover_source' => 'none', 'remember' => '1',
        'answers' => ['Years of experience?' => '1'], 'cover_letter' => '',
    ])->assertSessionHas('success');
    $this->assertDatabaseHas('applicants', ['applicant_id' => $id, 'resume_path' => $resume, 'cover_letter_text' => 'Keep this saved letter']);
    expect(json_decode(DB::table('applicants')->where('applicant_id', $id)->value('saved_answers'), true))->toBe(['Years of experience?' => '1'])
        ->and(File::exists(config('filesystems.disks.private_files.root').'/'.$resume))->toBeTrue();
});

it('allocates application references in the legacy yearly sequence and skips occupied numbers', function (): void {
    [$id, $token] = careersPortalApplicant();
    careersPortalSavedResume($id);
    $first = careersPortalPosting();
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->post('/careers/apply', ['posting_id' => $first, 'quick' => '1'])->assertSessionHas('success');
    $prefix = 'APP-'.now()->format('Y').'-';
    $this->assertDatabaseHas('applications', ['posting_id' => $first, 'reference_no' => $prefix.'00001']);
    DB::table('applications')->where('posting_id', $first)->update(['reference_no' => $prefix.'00002']);
    $second = careersPortalPosting();
    $this->post('/careers/apply', ['posting_id' => $second, 'quick' => '1'])->assertSessionHas('success');
    $this->assertDatabaseHas('applications', ['posting_id' => $second, 'reference_no' => $prefix.'00003']);
});

it('takes application references from the shared counter so a removed number is never handed out again', function (): void {
    [$id, $token] = careersPortalApplicant();
    careersPortalSavedResume($id);
    $prefix = 'APP-'.now()->format('Y').'-';
    $first = careersPortalPosting();
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->post('/careers/apply', ['posting_id' => $first, 'quick' => '1'])->assertSessionHas('success');
    $this->assertDatabaseHas('applications', ['posting_id' => $first, 'reference_no' => $prefix.'00001']);
    $this->assertDatabaseHas('erp_sequences', ['prefix' => 'APP', 'year' => (int) now()->format('Y'), 'last_no' => 1]);

    // Counting rows would hand out 00001 again here.
    DB::table('application_stage_history')->delete();
    DB::table('applications')->delete();
    $second = careersPortalPosting();
    $this->post('/careers/apply', ['posting_id' => $second, 'quick' => '1'])->assertSessionHas('success');
    $this->assertDatabaseHas('applications', ['posting_id' => $second, 'reference_no' => $prefix.'00002']);
});

it('starts the counter after the highest application reference already in use', function (): void {
    careersPortalPosting('Published', 'older-job');
    careersPortalApplicant(true, 'older-applicant');
    $prefix = 'APP-'.now()->format('Y').'-';
    DB::table('applications')->insert(['application_id' => 'older-app', 'reference_no' => $prefix.'00041', 'posting_id' => 'older-job', 'applicant_id' => 'older-applicant',
        'stage' => 'New', 'created_at' => now(), 'updated_at' => now()]);
    [$id, $token] = careersPortalApplicant();
    careersPortalSavedResume($id);
    $posting = careersPortalPosting();

    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->post('/careers/apply', ['posting_id' => $posting, 'quick' => '1'])
        ->assertSessionHas('success', 'Application sent. Your reference number is '.$prefix.'00042.');
});

it('remembers a fresh upload in a separate profile copy and preserves the submitted file after profile removal', function (): void {
    [$id, $token] = careersPortalApplicant();
    $oldResume = careersPortalSavedResume($id);
    $posting = careersPortalPosting();
    $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->post('/careers/apply', [
        'posting_id' => $posting, 'resume_source' => 'new', 'remember' => '1',
        'resume' => UploadedFile::fake()->createWithContent('New resume.pdf', "%PDF-1.4\n%%EOF"),
        'cover_letter' => 'New typed letter',
    ])->assertSessionHas('success');
    $profile = DB::table('applicants')->where('applicant_id', $id)->first();
    $application = DB::table('applications')->where('posting_id', $posting)->first();
    $root = config('filesystems.disks.private_files.root').'/';
    expect($profile->resume_path)->not->toBe($application->resume_path)
        ->and($profile->resume_path)->not->toBe($oldResume)
        ->and($profile->resume_name)->toBe('New resume.pdf')
        ->and($profile->cover_letter_text)->toBe('New typed letter')
        ->and(File::exists($root.$oldResume))->toBeFalse()
        ->and(File::exists($root.$profile->resume_path))->toBeTrue();
    $this->post('/careers/profile', ['action' => 'resume_remove'])->assertSessionHas('info');
    expect(File::exists($root.$profile->resume_path))->toBeFalse()
        ->and(File::exists($root.$application->resume_path))->toBeTrue();
    $this->get('/careers/file?application='.$application->application_id.'&file=resume')->assertOk();
});
