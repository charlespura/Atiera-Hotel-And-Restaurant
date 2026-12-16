<?php

namespace Tests\Feature\Hr3\Claims;

use Illuminate\Support\Str;
use App\Hr3\Claims\ClaimWorkflow;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class ClaimsFilingTest extends TestCase
{
    private string $base = '/hr3/claims/claims';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DB::connection()->getPdo()->sqliteCreateFunction('CURDATE', fn () => now()->toDateString());
        Schema::create('users', function (Blueprint $table) {
            $table->string('user_id')->primary();
            $table->string('username');
            $table->boolean('is_active')->default(true);
            $table->string('password_hash')->nullable();
            $table->dateTime('stepup_locked_until')->nullable();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->string('role_id')->primary();
            $table->string('name');
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->string('permission_id')->primary();
            $table->string('name');
        });
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->string('role_id');
            $table->string('permission_id');
            $table->string('scope');
        });
        Schema::create('user_roles', function (Blueprint $table) {
            $table->string('role_id');
            $table->string('user_id');
        });
        Schema::create('employees', function (Blueprint $table) {
            $table->string('employee_id')->primary();
            $table->string('user_id')->nullable();
            $table->string('department_id')->nullable();
            $table->string('position_id')->nullable();
            $table->string('first_name')->default('Test');
            $table->string('last_name')->default('Employee');
            $table->integer('status')->default(1);
        });
        Schema::create('user_audit_logs', function (Blueprint $table) {
            $table->string('audit_id')->primary();
            $table->string('actor_user_id')->nullable();
            $table->string('target_user_id')->nullable();
            $table->string('action');
            $table->text('details');
            $table->timestamp('created_at')->nullable();
        });
        $this->claimsSchema();
        DB::table('permissions')->insert([['permission_id' => 'view', 'name' => 'claims.view'], ['permission_id' => 'approve', 'name' => 'claims.approve']]);
    }

    private function user(string $scope): User
    {
        DB::table('users')->insert(['user_id' => $scope, 'username' => $scope, 'password_hash' => password_hash('test-password', PASSWORD_BCRYPT)]);
        DB::table('roles')->insert(['role_id' => $scope, 'name' => $scope]);
        DB::table('user_roles')->insert(['role_id' => $scope, 'user_id' => $scope]);
        if ($scope !== 'none') {
            DB::table('role_permissions')->insert(['role_id' => $scope, 'permission_id' => 'view', 'scope' => $scope]);
            DB::table('role_permissions')->insert(['role_id' => $scope, 'permission_id' => 'approve', 'scope' => $scope]);
        }
        DB::table('employees')->insert(['employee_id' => 'employee-'.$scope, 'user_id' => $scope, 'department_id' => 'dept']);

        return User::findOrFail($scope);
    }

    private function claimsSchema(): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('NOW', fn () => now()->format('Y-m-d H:i:s'));
        $pdo->sqliteCreateFunction('UUID', fn () => (string) Str::uuid());
        $pdo->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        $pdo->sqliteCreateFunction('FIELD', fn ($value, ...$fields) => (int) array_search($value, $fields) + 1);
        Schema::create('departments', function (Blueprint $t) {
            $t->string('department_id');
            $t->string('name');
        });
        Schema::create('positions', function (Blueprint $t) {
            $t->string('position_id');
            $t->string('title');
        });
        Schema::create('security_stepup_attempts', function (Blueprint $t) {
            $t->string('user_id');
            $t->dateTime('attempted_at');
        });
        Schema::create('claim_event_types', function (Blueprint $t) {
            $t->string('event_type_id')->primary();
            $t->string('event_name');
            $t->integer('is_active')->default(1);
        });
        Schema::create('currencies', function (Blueprint $t) {
            $t->string('currency_code');
            $t->string('currency_name');
            $t->integer('is_active')->default(1);
        });
        Schema::create('claim_expense_types', function (Blueprint $t) {
            $t->string('expense_type_id')->primary();
            $t->string('expense_name');
            $t->string('description')->default('');
            $t->integer('is_active')->default(1);
            $t->decimal('max_amount')->nullable();
            $t->integer('receipt_required')->default(0);
            $t->dateTime('created_at')->nullable();
        });
        Schema::create('claims', function (Blueprint $t) {
            $t->string('claim_id')->primary();
            $t->string('employee_id');
            $t->string('reference_id')->unique();
            $t->string('event_type_id')->nullable();
            $t->string('status')->default('Initiated');
            $t->string('currency_code')->default('PHP');
            $t->text('remarks')->nullable();
            $t->decimal('total_amount')->default(0);
            foreach (['created_at','updated_at','submitted_at','endorsed_at','approved_at','cancelled_at','paid_at'] as $field) {
                $t->dateTime($field)->nullable();
            }
            foreach (['endorsed_by','approved_by','cancelled_by','paid_by','cancelled_reason','return_note'] as $field) {
                $t->text($field)->nullable();
            }
        });
        Schema::create('claim_expenses', function (Blueprint $t) {
            $t->string('expense_id')->primary();
            $t->string('claim_id');
            $t->string('expense_type_id');
            $t->date('expense_date');
            $t->text('note')->nullable();
            $t->decimal('amount');
            $t->dateTime('created_at')->nullable();
        });
        // The existing MariaDB schema maintains the claim total with this trigger.
        DB::statement('CREATE TRIGGER claim_total AFTER INSERT ON claim_expenses BEGIN UPDATE claims SET total_amount = (SELECT SUM(amount) FROM claim_expenses WHERE claim_id = NEW.claim_id) WHERE claim_id = NEW.claim_id; END');
        Schema::create('claim_attachments', function (Blueprint $t) {
            $t->string('attachment_id')->primary();
            $t->string('claim_id');
            $t->string('file_name');
            $t->string('file_type');
            $t->integer('file_size');
            $t->string('file_path');
            $t->string('description')->default('');
            $t->dateTime('date_added')->nullable();
            $t->string('added_by')->nullable();
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->increments('id');
            foreach (['recipient_role','recipient_id','department_id','source_table','source_id','title','message'] as $field) {
                $t->text($field)->nullable();
            } $t->boolean('is_enabled');
            $t->boolean('needs_action');
        });
        DB::table('claim_event_types')->insert(['event_type_id' => 'event', 'event_name' => 'Travel']);
        DB::table('currencies')->insert(['currency_code' => 'PHP', 'currency_name' => 'Philippine Peso']);
        DB::table('claim_expense_types')->insert(['expense_type_id' => 'expense', 'expense_name' => 'Travel', 'max_amount' => 1000]);
    }

    private function unlock(): static
    {
        return $this->withSession(['step_up_until' => time() + 300]);
    }

    private function draft(): string
    {
        $this->post($this->base, ['action' => 'create', 'event_type_id' => 'event', 'currency_code' => 'PHP', 'remarks' => 'Travel reimbursement'])->assertSessionHas('success');
        return session('claims.created_claim_id');
    }

    public function test_filing_authentication_permissions_and_legacy_redirects(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs($this->user('none'))->get($this->base)->assertForbidden();
        $this->actingAs($this->user('own'))->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/claims/claims')->where('locked', true)->missing('claim')->missing('expenses'));
        $this->get($this->base.'.php?claim_id=test')->assertStatus(308)->assertRedirect($this->base.'?claim_id=test');
        $this->head($this->base.'.php?reset=1')->assertStatus(308)->assertRedirect($this->base.'?reset=1');
    }

    public function test_locked_claims_cannot_mutate_and_amounts_require_a_second_password(): void
    {
        $this->actingAs($this->user('own'));
        $this->post($this->base, ['action' => 'create'])->assertSessionHas('danger');
        $this->assertDatabaseCount('claims', 0);
        $this->post($this->base, ['verify_password' => '1', 'user_password' => 'test-password'])->assertSessionHas('success');
        $id = $this->draft();
        $this->post($this->base, ['action' => 'add_expense', 'claim_id' => $id, 'expense_type_id' => 'expense', 'expense_date' => date('Y-m-d'), 'amount' => 123.45])->assertSessionHas('success');
        $this->get($this->base.'?claim_id='.$id)->assertInertia(fn (AssertableInertia $p) => $p->where('claim.total_amount', null)->where('expenses.0.amount', null));
        $this->post($this->base, ['amounts' => 'reveal', 'money_password' => 'wrong'])->assertSessionHasErrors('money_password');
        $this->post($this->base, ['amounts' => 'reveal', 'money_password' => 'test-password'])->assertSessionHas('success');
        $this->get($this->base.'?claim_id='.$id)->assertInertia(fn (AssertableInertia $p) => $p->where('claim.total_amount', 123.45));
        $this->post($this->base, ['amounts' => 'hide'])->assertSessionHas('info');
        $this->get($this->base.'?claim_id='.$id)->assertInertia(fn (AssertableInertia $p) => $p->where('claim.total_amount', null));
        $this->withSession(['step_up_until' => time() - 1])->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->where('locked', true)->missing('claim'));
    }

    public function test_wrong_password_limit_is_stored_in_the_database_and_shared_with_step_up(): void
    {
        $this->actingAs($this->user('own'));
        for ($i = 0; $i < 5; $i++) {
            $this->post($this->base, ['verify_password' => '1', 'user_password' => 'wrong']);
        }
        $this->assertNotNull(DB::table('users')->where('user_id', 'own')->value('stepup_locked_until'));
        $this->post($this->base, ['verify_password' => '1', 'user_password' => 'test-password'])->assertSessionHasErrors('user_password');
        $this->assertDatabaseCount('security_stepup_attempts', 5);
    }

    public function test_full_claim_workflow_preserves_self_and_second_approver_rules(): void
    {
        $owner = $this->user('own');
        $manager = $this->user('department');
        $finance = $this->user('all');
        $this->actingAs($owner)->unlock();
        $id = $this->draft();
        $this->post($this->base, ['action' => 'submit', 'claim_id' => $id])->assertSessionHas('danger', 'Add at least one expense before submitting.');
        $this->post($this->base, ['action' => 'add_expense', 'claim_id' => $id, 'expense_type_id' => 'expense', 'expense_date' => date('Y-m-d'), 'amount' => 100])->assertSessionHas('success');
        $this->post($this->base, ['action' => 'submit', 'claim_id' => $id])->assertSessionHas('success');
        $this->assertDatabaseHas('claims', ['claim_id' => $id, 'status' => 'Submitted']);
        $this->post($this->base, ['action' => 'endorse', 'claim_id' => $id])->assertSessionHas('danger', 'You cannot decide your own claim.');
        $this->post($this->base, ['action' => 'add_expense', 'claim_id' => $id, 'expense_type_id' => 'expense', 'expense_date' => date('Y-m-d'), 'amount' => 90])->assertSessionHas('danger');
        $this->actingAs($manager)->post($this->base, ['action' => 'approve', 'claim_id' => $id])->assertSessionHas('danger', 'The department manager endorses it first.');
        $this->post($this->base, ['action' => 'return', 'claim_id' => $id])->assertSessionHasErrors('note');
        $this->post($this->base, ['action' => 'return', 'claim_id' => $id, 'note' => 'Add detail'])->assertSessionHas('success');
        $this->actingAs($owner)->post($this->base, ['action' => 'submit', 'claim_id' => $id]);
        $this->actingAs($manager)->post($this->base, ['action' => 'endorse', 'claim_id' => $id])->assertSessionHas('success');
        $this->post($this->base, ['action' => 'approve', 'claim_id' => $id])->assertSessionHas('danger', 'Final approval is for Finance or Admin.');
        $this->actingAs($finance)->post($this->base, ['action' => 'approve', 'claim_id' => $id])->assertSessionHas('success');
        $this->assertDatabaseHas('claims', ['claim_id' => $id, 'status' => 'Approved', 'endorsed_by' => 'employee-department', 'approved_by' => 'employee-all']);
        $this->post($this->base, ['action' => 'cancel', 'claim_id' => $id, 'note' => 'No'])->assertSessionHas('danger');
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'own', 'title' => 'Claim approved']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'claims.claim.approve']);
    }

    public function test_receipts_expense_validation_and_scope_do_not_allow_cross_employee_changes(): void
    {
        $owner = $this->user('own');
        $other = $this->user('department');
        DB::table('employees')->where('user_id', 'department')->update(['department_id' => 'other']);
        $this->actingAs($owner)->unlock();
        $id = $this->draft();
        $this->actingAs($other)->get($this->base.'?claim_id='.$id)->assertForbidden();
        $this->post($this->base, ['action' => 'cancel', 'claim_id' => $id, 'note' => 'No'])->assertSessionHas('danger');
        $this->actingAs($owner);
        foreach ([['amount' => 0], ['amount' => 1001], ['expense_date' => date('Y-m-d', strtotime('+1 day'))], ['expense_date' => date('Y-m-d', strtotime('-61 days'))], ['expense_type_id' => 'missing']] as $bad) {
            $this->post($this->base, array_merge(['action' => 'add_expense', 'claim_id' => $id, 'expense_type_id' => 'expense', 'expense_date' => date('Y-m-d'), 'amount' => 20], $bad))->assertSessionHasErrors(array_keys($bad));
        }
        DB::table('claim_expense_types')->where('expense_type_id', 'expense')->update(['receipt_required' => 1]);
        $line = ['action' => 'add_expense', 'claim_id' => $id, 'expense_type_id' => 'expense', 'expense_date' => date('Y-m-d'), 'amount' => 20];
        $this->post($this->base, $line)->assertSessionHas('success');
        $this->post($this->base, $line)->assertSessionHasErrors('amount');
        $this->post($this->base, ['action' => 'submit', 'claim_id' => $id])->assertSessionHas('danger', 'Attach the receipt(s) before submitting.');
        $this->post($this->base, ['action' => 'create', 'employee_id' => 'employee-department'])->assertSessionHas('danger', 'You can create claims only for yourself.');
    }

    public function test_private_receipts_upload_download_and_old_links_keep_their_access_checks(): void
    {
        $directory = sys_get_temp_dir().'/atiera-claim-test-'.bin2hex(random_bytes(6));
        config(['filesystems.disks.private_files.root' => $directory]);
        $owner = $this->user('own');
        $manager = $this->user('department');
        DB::table('employees')->where('user_id', 'department')->update(['department_id' => 'other']);
        $this->actingAs($owner)->unlock();
        $id = $this->draft();
        $pdf = \Illuminate\Http\UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
        $this->post($this->base, ['action' => 'add_attachment', 'claim_id' => $id, 'file' => $pdf, 'description' => 'Travel receipt'])->assertSessionHas('success', 'Receipt uploaded.');
        $file = DB::table('claim_attachments')->first();
        try {
            $this->assertStringStartsWith('private:claims/', $file->file_path);
            $this->get('/hr3/claims/attachments/'.$file->attachment_id)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->get('/include/hr3-file.php?kind=claim&id='.$file->attachment_id)->assertStatus(308)->assertRedirect('/hr3/claims/attachments/'.$file->attachment_id);
            $this->actingAs($manager)->get('/hr3/claims/attachments/'.$file->attachment_id)->assertNotFound();
            $this->actingAs($owner)->withSession(['step_up_until' => time() - 1])->get('/hr3/claims/attachments/'.$file->attachment_id)->assertNotFound();
        } finally {
            $stored = $directory.'/'.substr($file->file_path, 8);
            if (is_file($stored)) {
                unlink($stored);
            }
            if (is_dir(dirname($stored))) {
                rmdir(dirname($stored));
            }
            if (is_dir($directory.'/claims')) {
                rmdir($directory.'/claims');
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    public function test_direct_submission_second_approver_rejection_and_cancellation_states(): void
    {
        $owner = $this->user('own');
        $finance = $this->user('all');
        $this->actingAs($owner)->unlock();
        $id = $this->draft();
        $this->post($this->base, ['action' => 'add_expense', 'claim_id' => $id, 'expense_type_id' => 'expense', 'expense_date' => date('Y-m-d'), 'amount' => 50]);
        $this->post($this->base, ['action' => 'submit', 'claim_id' => $id])->assertSessionHas('success');
        $this->assertDatabaseHas('claims', ['claim_id' => $id, 'status' => 'Endorsed']);
        $this->post($this->base, ['action' => 'cancel', 'claim_id' => $id, 'note' => 'Cancel'])->assertSessionHas('danger');
        DB::table('claims')->where('claim_id', $id)->update(['endorsed_by' => 'employee-all']);
        $this->actingAs($finance)->post($this->base, ['action' => 'approve', 'claim_id' => $id])->assertSessionHas('danger', 'You endorsed this claim: another approver gives the final approval.');
        $this->post($this->base, ['action' => 'reject', 'claim_id' => $id, 'note' => 'Not eligible'])->assertSessionHas('success', 'Claim rejected.');
        $this->assertDatabaseHas('claims', ['claim_id' => $id, 'status' => 'Rejected', 'cancelled_reason' => 'Not eligible']);
        $this->post($this->base, ['action' => 'approve', 'claim_id' => $id])->assertSessionHas('danger');
        $this->actingAs($owner);
        $this->withSession(['claims.created_claim_id' => null]);
        $id = $this->draft();
        $this->post($this->base, ['action' => 'cancel', 'claim_id' => $id, 'note' => ''])->assertSessionHasErrors('note');
        $this->post($this->base, ['action' => 'cancel', 'claim_id' => $id, 'note' => 'No longer needed'])->assertSessionHas('success', 'Claim cancelled.');
        $this->assertDatabaseHas('claims', ['claim_id' => $id, 'status' => 'Cancelled']);
    }

    public function test_cancelling_a_submitted_claim_tells_the_department_approver(): void
    {
        $owner = $this->user('own');
        $this->user('department');
        $this->actingAs($owner)->unlock();
        $id = $this->draft();
        $this->post($this->base, ['action' => 'add_expense', 'claim_id' => $id, 'expense_type_id' => 'expense', 'expense_date' => date('Y-m-d'), 'amount' => 100]);
        $this->post($this->base, ['action' => 'submit', 'claim_id' => $id])->assertSessionHas('success');
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'department', 'source_id' => $id, 'needs_action' => 1]);

        $this->post($this->base, ['action' => 'cancel', 'claim_id' => $id, 'note' => 'Booked by mistake'])->assertSessionHas('success', 'Claim cancelled.');

        $cancelled = DB::table('notifications')->where('recipient_id', 'department')->where('title', 'Claim cancelled')->first();
        $this->assertNotNull($cancelled);
        $this->assertStringContainsString('cancelled their claim', $cancelled->message);
        $this->assertStringContainsString('Reason: Booked by mistake.', $cancelled->message);
        $this->assertSame(0, (int) $cancelled->needs_action);
        $this->assertDatabaseMissing('notifications', ['recipient_id' => 'own', 'title' => 'Claim cancelled']);
    }

    public function test_a_new_claim_reference_skips_one_already_taken(): void
    {
        DB::table('claims')->insert(['claim_id' => 'taken', 'employee_id' => 'e1', 'reference_id' => 'CL20261213101500123']);
        $draws = ['CL20261213101500123', 'CL20261213101500123', 'CL20261213101500456'];

        $this->assertSame('CL20261213101500456', ClaimWorkflow::newReference(function () use (&$draws) {
            return array_shift($draws);
        }));
        $this->assertMatchesRegularExpression('/^CL\d{17}$/', ClaimWorkflow::newReference());
    }

    public function test_claim_lock_uses_the_session_verification_and_visibility(): void
    {
        $request = \Illuminate\Http\Request::create('/hr3/claims/claims');
        $store = new \Illuminate\Session\Store('claim-test', new \Illuminate\Session\ArraySessionHandler(120));
        $request->setLaravelSession($store);
        $lock = new \App\Hr3\Claims\ClaimsLock;
        $this->assertFalse($lock->open($request));
        $store->put('step_up_until', time() + 300);
        $lock->showAmounts($request, true);
        $this->assertTrue($lock->open($request));
        $this->assertTrue($lock->revealed($request));
        $lock->showAmounts($request, false);
        $this->assertFalse($lock->revealed($request));
        $store->put('claims.created_claim_id', 'draft');
        $lock->resetDraft($request);
        $this->assertFalse($store->has('claims.created_claim_id'));
    }
}
