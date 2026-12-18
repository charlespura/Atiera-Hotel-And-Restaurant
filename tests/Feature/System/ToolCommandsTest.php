<?php

namespace Tests\Feature\System;

use App\Shared\Chatbot\ChatbotEvaluation;
use App\Shared\Chatbot\ChatbotTelemetry;
use App\Support\FieldCrypto;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The old tools/ scripts as artisan commands (docs/archive/Laravel13.md, Phase 9). */
final class ToolCommandsTest extends TestCase
{
    private string $base;

    private string $publicPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = sys_get_temp_dir().'/atiera-tools-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->base);
        // macOS exposes the temp directory through /var -> /private/var.
        // Use its canonical path so the claim command can still reject symlinked uploads.
        $this->base = realpath($this->base) ?: $this->base;
        $this->publicPath = public_path();
    }

    protected function tearDown(): void
    {
        $this->app->usePublicPath($this->publicPath);
        putenv('GROQ_CHATBOT_STATE_DIR');
        unset($_ENV['GROQ_CHATBOT_STATE_DIR']);
        File::deleteDirectory($this->base);
        parent::tearDown();
    }

    private function users(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->string('user_id')->primary();
            $t->text('two_factor_secret')->nullable();
            $t->string('reference_image')->nullable();
        });
    }

    private function evalCopy(): string
    {
        $dir = $this->base.'/eval';
        File::copyDirectory(ChatbotEvaluation::directory(), $dir);
        File::delete($dir.'/chatbot-eval-reviewed.json');
        config(['atiera.chatbot_eval_path' => $dir]);

        return $dir;
    }

    public function test_the_evaluation_dry_run_checks_the_dataset_and_the_scorer(): void
    {
        $cases = count(ChatbotEvaluation::dataset()['cases']);
        $this->artisan('chatbot:eval', ['--dry-run' => true])
            ->expectsOutput(($cases + 4).' chatbot evaluation dataset and scoring checks passed.')
            ->assertSuccessful();
    }

    public function test_the_evaluation_dry_run_fails_on_a_bad_reviewed_case(): void
    {
        $dir = $this->evalCopy();
        file_put_contents($dir.'/chatbot-eval-reviewed.json', json_encode(['cases' => [
            ['id' => 'review-x', 'category' => 'gossip', 'role' => 'Employee', 'question' => 'Hi?', 'must_include' => [['hello']]],
        ]]));
        $this->artisan('chatbot:eval', ['--dry-run' => true])
            ->expectsOutputToContain('review-x: unknown category')
            ->assertFailed();
    }

    public function test_the_evaluation_needs_a_key_and_valid_options(): void
    {
        config(['services.groq.key' => '']);
        $this->artisan('chatbot:eval')->expectsOutput('GROQ_API_CHATBOT is not set in .env.')->assertFailed();
        $this->artisan('chatbot:eval', ['--delay' => 'soon'])->expectsOutputToContain('Usage: php artisan chatbot:eval')->assertFailed();
    }

    public function test_definitions_follow_the_identity_permissions_without_the_database(): void
    {
        $dataset = ChatbotEvaluation::dataset(false);
        $evaluation = new ChatbotEvaluation;
        $names = fn (string $role) => array_column(array_column($evaluation->definitions($dataset['identities'][$role])[1], 'function'), 'name');

        $this->assertContains('get_leave_balances', $names('Employee'));
        $this->assertNotContains('prepare_leave_approval', $names('Employee'));
        $this->assertContains('prepare_leave_approval', $names('Admin'));
        $this->assertSame('all', $evaluation->definitions($dataset['identities']['Admin'])[0]);
    }

    public function test_the_quality_report_reads_the_telemetry(): void
    {
        putenv('GROQ_CHATBOT_STATE_DIR='.$this->base.'/chatbot');
        $this->assertTrue((new ChatbotTelemetry($this->base.'/chatbot'))->record(['event' => 'response', 'status' => 200, 'provider' => 'groq', 'latency_ms' => 900, 'api_calls' => 1]));

        $this->artisan('chatbot:quality-report', ['--days' => 2])->expectsOutputToContain('"answers": 1')->assertSuccessful();
        $this->artisan('chatbot:quality-report', ['--days' => 31])->expectsOutputToContain('Usage:')->assertFailed();
    }

    public function test_review_cases_lists_then_writes_the_marked_answers(): void
    {
        $dir = $this->evalCopy();
        Schema::create('chatbot_review_items', function (Blueprint $t) {
            $t->string('review_id')->primary();
            $t->string('status');
            $t->text('test_case')->nullable();
            $t->dateTime('created_at');
        });
        $case = ['id' => 'review-leave-1', 'category' => 'data', 'role' => 'Employee', 'question' => 'How many leave days do I have?', 'expect_tools_any' => ['get_leave_balances']];
        DB::table('chatbot_review_items')->insert([
            ['review_id' => 'a', 'status' => 'Test case', 'test_case' => json_encode($case), 'created_at' => '2026-12-10 09:00:00'],
            ['review_id' => 'b', 'status' => 'New', 'test_case' => null, 'created_at' => '2026-12-10 10:00:00'],
        ]);

        $this->artisan('chatbot:review-cases')
            ->expectsOutput('review-leave-1 (data, Employee): How many leave days do I have?')
            ->expectsOutput('1 test case(s) in the database; 1 in total (1 new).')
            ->assertSuccessful();
        $this->assertFileDoesNotExist($dir.'/chatbot-eval-reviewed.json');

        $this->artisan('chatbot:review-cases', ['--write' => true])->assertSuccessful();
        $this->assertSame([$case], json_decode((string) file_get_contents($dir.'/chatbot-eval-reviewed.json'), true)['cases']);
        $this->artisan('chatbot:eval', ['--dry-run' => true])->assertSuccessful();

        $used = ChatbotEvaluation::dataset(false)['cases'][0]['id'];
        DB::table('chatbot_review_items')->where('review_id', 'b')->update(['status' => 'Test case', 'test_case' => json_encode(['id' => $used] + $case)]);
        $this->artisan('chatbot:review-cases')->expectsOutputToContain("$used: the id is already used in chatbot-eval.json")->assertFailed();
    }

    public function test_encrypt_sensitive_data_encrypts_plain_values_once(): void
    {
        config(['atiera.data_key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        $crypto = new FieldCrypto;
        Schema::create('employee_government_ids', function (Blueprint $t) {
            $t->string('employee_id')->primary();
            foreach (['sss_no', 'philhealth_no', 'pagibig_no', 'tin'] as $c) {
                $t->text($c)->nullable();
            }
        });
        Schema::create('employee_bank_accounts', function (Blueprint $t) {
            $t->string('employee_id')->primary();
            $t->text('account_no');
        });
        Schema::create('applicant_documents', function (Blueprint $t) {
            $t->string('document_id')->primary();
            $t->text('id_number')->nullable();
        });
        $this->users();
        $done = $crypto->encrypt('0001');
        DB::table('employee_government_ids')->insert(['employee_id' => 'e1', 'sss_no' => '34-1234567-8', 'philhealth_no' => '', 'pagibig_no' => null, 'tin' => $done]);
        DB::table('employee_bank_accounts')->insert(['employee_id' => 'e1', 'account_no' => '001234567890']);
        DB::table('applicant_documents')->insert(['document_id' => 'd1', 'id_number' => 'P1234567A']);

        $this->artisan('atiera:encrypt-sensitive-data')
            ->expectsOutput(str_pad('employee_government_ids', 26).'1 value(s) encrypted')
            ->expectsOutput('Done: 3 value(s) encrypted.')
            ->assertSuccessful();

        $ids = DB::table('employee_government_ids')->first();
        $this->assertSame('34-1234567-8', $crypto->decrypt($ids->sss_no));
        $this->assertSame('', $ids->philhealth_no);
        $this->assertNull($ids->pagibig_no);
        $this->assertSame($done, $ids->tin);
        $this->assertSame('001234567890', $crypto->decrypt(DB::table('employee_bank_accounts')->value('account_no')));
        $this->artisan('atiera:encrypt-sensitive-data')->expectsOutput('Done: 0 value(s) encrypted.')->assertSuccessful();
    }

    public function test_encrypt_sensitive_data_creates_the_key_only_with_init(): void
    {
        config(['atiera.data_key' => '']);
        $this->app->useEnvironmentPath($this->base);
        file_put_contents($this->base.'/.env', "APP_NAME=Atiera\n");
        foreach (['employee_government_ids' => 'employee_id', 'employee_bank_accounts' => 'employee_id', 'applicant_documents' => 'document_id'] as $table => $key) {
            Schema::create($table, function (Blueprint $t) use ($key) {
                $t->string($key)->primary();
                foreach (['sss_no', 'philhealth_no', 'pagibig_no', 'tin', 'account_no', 'id_number'] as $c) {
                    $t->text($c)->nullable();
                }
            });
        }
        $this->users();

        $this->artisan('atiera:encrypt-sensitive-data')->expectsOutputToContain('Run again with --init')->assertFailed();
        $this->assertStringNotContainsString('HR_DATA_KEY', (string) file_get_contents($this->base.'/.env'));

        $this->artisan('atiera:encrypt-sensitive-data', ['--init' => true])->expectsOutputToContain('Created HR_DATA_KEY in .env')->assertSuccessful();
        $this->assertMatchesRegularExpression('/^HR_DATA_KEY=base64:[A-Za-z0-9+\/]{43}=$/m', (string) file_get_contents($this->base.'/.env'));
    }

    public function test_hr3_private_files_moves_old_public_uploads(): void
    {
        $this->app->usePublicPath($this->base.'/public');
        config(['filesystems.disks.private_files.root' => $this->base.'/private']);
        File::ensureDirectoryExists($this->base.'/public/uploads/leave_attachments');
        File::ensureDirectoryExists($this->base.'/public/uploads/reference_image');
        file_put_contents($this->base.'/public/uploads/leave_attachments/sick note.pdf', '%PDF-1.4 note');
        file_put_contents($this->base.'/public/uploads/reference_image/face.gif', 'GIF89a');
        file_put_contents($this->base.'/public/uploads/leave_attachments/stray.pdf', 'stray');
        Schema::create('leave_requests', function (Blueprint $t) {
            $t->string('leave_request_id')->primary();
            $t->string('attachment')->nullable();
        });
        Schema::create('claim_attachments', function (Blueprint $t) {
            $t->string('attachment_id')->primary();
            $t->string('file_path')->nullable();
        });
        Schema::create('attendance', function (Blueprint $t) {
            $t->string('attendance_id')->primary();
            $t->string('clock_in_image')->nullable();
            $t->string('clock_out_image')->nullable();
        });
        $this->users();
        DB::table('leave_requests')->insert([
            ['leave_request_id' => 'l1', 'attachment' => 'uploads/leave_attachments/sick note.pdf'],
            ['leave_request_id' => 'l2', 'attachment' => 'uploads/leave_attachments/gone.pdf'],
            ['leave_request_id' => 'l3', 'attachment' => 'private:leave/2026/'.str_repeat('a', 32).'.pdf'],
        ]);
        DB::table('claim_attachments')->insert(['attachment_id' => 'c1', 'file_path' => '']);
        DB::table('users')->insert(['user_id' => 'u1', 'reference_image' => 'uploads/reference_image/face.gif']);

        $this->artisan('hr3:private-files')
            ->expectsOutput(sprintf('%-18s %-16s %s %d, missing file %d, skipped %d', 'leave_requests', 'attachment', 'would move', 1, 1, 0))
            ->expectsOutputToContain('Dry run (add --apply to move): 1 file(s), 1 row(s) whose file is missing, 1 skipped. 3 file(s)')
            ->assertSuccessful();
        $this->assertSame('uploads/leave_attachments/sick note.pdf', DB::table('leave_requests')->where('leave_request_id', 'l1')->value('attachment'));

        $this->artisan('hr3:private-files', ['--apply' => true])
            ->expectsOutputToContain('Done: 1 file(s), 1 row(s) whose file is missing, 1 skipped. 2 file(s)')
            ->assertSuccessful();
        $stored = (string) DB::table('leave_requests')->where('leave_request_id', 'l1')->value('attachment');
        $this->assertMatchesRegularExpression('~^private:leave/\d{4}/[a-f0-9]{32}\.pdf$~', $stored);
        $this->assertSame('%PDF-1.4 note', file_get_contents($this->base.'/private/'.substr($stored, 8)));
        $this->assertFileDoesNotExist($this->base.'/public/uploads/leave_attachments/sick note.pdf');
        $this->assertFileExists($this->base.'/public/uploads/leave_attachments/stray.pdf');
        $this->assertSame('uploads/reference_image/face.gif', DB::table('users')->value('reference_image'));
        $this->assertSame('uploads/leave_attachments/gone.pdf', DB::table('leave_requests')->where('leave_request_id', 'l2')->value('attachment'));
    }

    public function test_claims_only_moves_shared_receipts_and_archives_unreferenced_files(): void
    {
        $this->app->usePublicPath($this->base.'/public');
        config(['filesystems.disks.private_files.root' => $this->base.'/private']);
        $public = $this->base.'/public/hr3/claims/uploads';
        File::ensureDirectoryExists($public);
        file_put_contents($public.'/receipt.pdf', '%PDF-1.4 receipt');
        file_put_contents($public.'/orphan.pdf', '%PDF-1.4 orphan');
        Schema::create('claim_attachments', function (Blueprint $table) {
            $table->string('attachment_id')->primary();
            $table->string('file_path')->nullable();
        });
        DB::table('claim_attachments')->insert([
            ['attachment_id' => 'one', 'file_path' => 'claims/uploads/receipt.pdf'],
            ['attachment_id' => 'two', 'file_path' => 'hr3/claims/uploads/receipt.pdf'],
        ]);

        $this->artisan('hr3:private-files', ['--claims-only' => true])->assertSuccessful();
        $this->assertFileExists($public.'/receipt.pdf');
        $this->assertFileExists($public.'/orphan.pdf');

        $this->artisan('hr3:private-files', ['--claims-only' => true, '--apply' => true])->assertSuccessful();
        foreach (DB::table('claim_attachments')->pluck('file_path') as $stored) {
            $this->assertMatchesRegularExpression('~^private:claims/\d{4}/[a-f0-9]{32}\.pdf$~', $stored);
            $this->assertSame('%PDF-1.4 receipt', file_get_contents($this->base.'/private/'.substr($stored, 8)));
        }
        $this->assertSame('%PDF-1.4 orphan', file_get_contents($this->base.'/private/archived-claims/'.hash('sha256', '%PDF-1.4 orphan')));
        $this->assertFileDoesNotExist($public.'/receipt.pdf');
        $this->assertFileDoesNotExist($public.'/orphan.pdf');
        $this->artisan('hr3:private-files', ['--claims-only' => true, '--apply' => true])->assertSuccessful();
    }
}
