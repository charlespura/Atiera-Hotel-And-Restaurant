<?php

namespace Tests\Feature\Shared\User;

use App\Shared\User\PersonalData;
use App\Support\PrivateFile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Exports\ExportSchema;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class ProfileTest extends TestCase
{
    private string $base = '/shared/user/profile';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::shared();
        Schema::table('users', function (Blueprint $t) {
            $t->string('email')->nullable();
            $t->string('reference_image')->nullable();
            $t->boolean('is_verified')->default(false);
            $t->dateTime('created_at')->nullable();
        });
        Schema::create('user_profiles', function (Blueprint $t) {
            $t->string('user_id')->primary();
            foreach (['first_name', 'last_name', 'phone', 'address', 'timezone', 'locale'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::table('employees', function (Blueprint $t) {
            foreach (['preferred_name', 'dob', 'gender', 'personal_email', 'phone', 'contract_type_id', 'salary_currency',
                'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_phone'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('positions', function (Blueprint $t) {
            $t->string('position_id')->primary();
            $t->string('title');
            $t->string('grade')->nullable();
            $t->string('department_id')->nullable();
        });
        Schema::create('contract_types', function (Blueprint $t) {
            $t->string('contract_type_id')->primary();
            $t->string('name');
        });
        Schema::create('employee_statuses', function (Blueprint $t) {
            $t->integer('status_id')->primary();
            $t->string('name');
        });
        Schema::create('ess_change_requests', function (Blueprint $t) {
            $t->string('request_id')->primary();
            $t->string('employee_id');
            $t->string('field_name');
            $t->string('old_value')->nullable();
            $t->string('new_value');
            $t->string('reason')->nullable();
            $t->string('status')->default('Pending');
            $t->dateTime('created_at')->useCurrent();
        });
        DB::table('departments')->insert(['department_id' => 'd1', 'name' => 'Kitchen']);
        DB::table('positions')->insert(['position_id' => 'p1', 'title' => 'Cook', 'department_id' => 'd1']);
        DB::table('employee_statuses')->insert(['status_id' => 1, 'name' => 'Active']);
        $this->travelTo('2026-12-12 10:00:00');
    }

    public function test_an_employee_sees_their_record_and_edits_their_own_details(): void
    {
        $user = Hr4Schema::user('u-ana', ['ess.profile.update' => 'own']);
        DB::table('users')->where('user_id', 'u-ana')->update(['email' => 'ana@example.test', 'is_verified' => 1, 'reference_image' => 'private:faces/'.str_repeat('a', 32).'.jpg', 'created_at' => '2025-01-06 08:00:00']);
        DB::table('roles')->insert(['role_id' => 'r-emp', 'name' => 'Employee']);
        DB::table('user_roles')->insert(['role_id' => 'r-emp', 'user_id' => 'u-ana']);
        DB::table('user_profiles')->insert(['user_id' => 'u-ana', 'address' => 'Old street', 'timezone' => 'Asia/Manila', 'locale' => 'fil_PH']);
        DB::table('employees')->insert(['employee_id' => 'e1', 'user_id' => 'u-ana', 'employee_code' => 'E1', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'preferred_name' => 'Annie',
            'department_id' => 'd1', 'position_id' => 'p1', 'status' => '1', 'salary_amount' => 20000, 'hire_date' => '2024-10-01', 'dob' => '2000-12-13', 'phone' => '09170000000']);
        DB::table('ess_change_requests')->insert(['request_id' => 'q1', 'employee_id' => 'e1', 'field_name' => 'personal_email', 'new_value' => 'ana@home.test']);
        $face = PrivateFile::path('faces/'.str_repeat('a', 32).'.jpg');
        @mkdir(dirname($face), 0775, true);
        file_put_contents($face, 'jpeg');
        $this->beforeApplicationDestroyed(fn () => @unlink($face));
        $this->actingAs($user);

        // The header/profile photo: your own is served, someone else's is a 404 without user.manage.
        $this->get('/include/hr3-file.php?kind=face&id=u-ana')->assertOk();
        $this->get('/include/hr3-file.php?kind=face&id=u-other')->assertNotFound();

        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/user/profile')
            ->where('displayName', 'Annie Cruz')->where('fullName', 'Ana Cruz')->where('initials', 'AC')
            ->where('account.roles', 'Employee, u-ana')->where('account.verified', true)->where('account.address', 'Old street')
            ->where('employee.position', 'Cook')->where('employee.age', 25)->where('employee.tenure', '2 yrs 2 mo')->where('employee.salary', 'PHP 20,000.00')
            ->where('employee.details.phone', '09170000000')->where('pending.personal_email', 'ana@home.test')
            ->where('photoUrl', '/include/hr3-file.php?kind=face&id=u-ana')->where('canRequest', true)->where('canEditEmployee', false)
            ->where('dateProblems', [])->where('locales.en', 'English'));

        $form = ['action' => 'save_mine', 'address' => 'New street', 'timezone' => 'Asia/Manila', 'locale' => 'en', 'phone' => 'ignored'];
        $this->from($this->base)->post($this->base, ['timezone' => 'Mars/Base'] + $form)->assertRedirect($this->base)->assertSessionHasErrors(['mine' => 'Choose a timezone from the list.']);
        $this->post($this->base, ['locale' => 'xx'] + $form)->assertSessionHasErrors(['mine' => 'Choose a language from the list.']);
        $this->post($this->base, ['address' => str_repeat('a', 501)] + $form)->assertSessionHasErrors(['mine' => 'Keep the address under 500 characters.']);
        $this->post($this->base, $form)->assertRedirect($this->base)->assertSessionHas('success', 'Your details were saved.');
        $this->assertDatabaseHas('user_profiles', ['user_id' => 'u-ana', 'address' => 'New street', 'locale' => 'en', 'phone' => null]);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'user.profile.self_update', 'target_user_id' => 'u-ana']);

        $this->post($this->base, ['action' => 'request', 'field_name' => 'phone', 'new_value' => '123', 'reason' => ''])
            ->assertSessionHasErrors(['request' => 'Enter an 11-digit number, such as 09171234567.']);
        $this->post($this->base, ['action' => 'request', 'field_name' => 'personal_email', 'new_value' => 'x@y.test'])
            ->assertSessionHas('warning', 'You already have a pending request for this detail.');
        $this->post($this->base, ['action' => 'request', 'field_name' => 'phone', 'new_value' => '09170000000'])
            ->assertSessionHas('info', 'That is already the value on your record.');
        $this->post($this->base, ['action' => 'request', 'field_name' => 'phone', 'new_value' => '09171112222', 'reason' => 'New SIM'])
            ->assertRedirect($this->base)->assertSessionHas('success', 'Request sent for approval.');
        $this->assertDatabaseHas('ess_change_requests', ['employee_id' => 'e1', 'field_name' => 'phone', 'old_value' => '09170000000', 'new_value' => '09171112222', 'status' => 'Pending']);
        $this->get($this->base.'.php')->assertStatus(308)->assertRedirect($this->base);
    }

    public function test_an_account_without_an_employee_record_edits_its_phone(): void
    {
        $this->actingAs(Hr4Schema::user('u-sys', ['user.manage' => 'all']));
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('employee', null)->where('canRequest', false)->where('canManageAccount', true)->where('account.timezone', 'Asia/Manila')
            ->where('photoUrl', null)->where('pending', []));
        $form = ['action' => 'save_mine', 'address' => '', 'timezone' => 'Asia/Manila', 'locale' => 'fil_PH'];
        $this->post($this->base, $form + ['phone' => '0917'])->assertSessionHasErrors(['mine' => 'Enter an 11-digit phone number, such as 09171234567.']);
        $this->post($this->base, $form + ['phone' => '09179998888'])->assertSessionHas('success');
        $this->assertDatabaseHas('user_profiles', ['user_id' => 'u-sys', 'phone' => '09179998888', 'address' => null, 'timezone' => 'Asia/Manila']);
        $this->post($this->base, ['action' => 'request', 'field_name' => 'phone', 'new_value' => '09171112222'])
            ->assertSessionHasErrors(['request' => 'You do not have permission to request profile changes.']);
    }

    public function test_personal_exports_require_confirmation_and_respect_permissions(): void
    {
        $root = ExportSchema::create();
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($root));
        $this->actingAs(Hr4Schema::user('ana'));
        $url = $this->base.'/download?format=pdf&sections[]=';
        $this->getJson($url.'pay&from=2026-01-01&to=2026-12-01')->assertUnprocessable()->assertJsonValidationErrors('sections.0');
        $this->get($url.'personal')->assertRedirectContains('/shared/user/step-up');
        foreach (['pdf', 'xlsx'] as $format) {
            $this->withSession(['step_up_until' => time() + 600])->get($this->base."/download?format=$format&sections[]=personal&user_id=other")
                ->assertOk()->assertSee('Your export is ready');
            $this->assertDatabaseHas('report_exports', ['exported_by' => 'ana', 'report_key' => 'my_data', 'format' => $format, 'protection' => 'confirm']);
        }
    }

    public function test_history_only_shows_own_events_and_changed_field_names(): void
    {
        $this->actingAs(Hr4Schema::user('ana'));
        foreach (['ana', 'ben'] as $id) {
            DB::table('user_audit_logs')->insert(['audit_id' => $id, 'target_user_id' => $id, 'action' => 'auth.login.failed', 'details' => '{}', 'created_at' => now()]);
            DB::table('user_audit_logs')->insert(['audit_id' => $id.'edit', 'actor_user_id' => $id, 'action' => 'user.profile.self_update',
                'details' => '{"changes":{"address":{"from":"private old address"}}}', 'created_at' => now()]);
        }
        $this->get($this->base)->assertOk()->assertDontSee('private old address')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('history.activity', 1)->where('history.activity.0.1', 'Failed sign-in')
            ->has('history.changes', 1)->where('history.changes.0.1', 'Address'));
    }

    public function test_pay_summaries_filter_by_owner_release_and_date_even_for_all_scope(): void
    {
        $user = Hr4Schema::user('ana', ['payslip.view' => 'all']);
        DB::table('employees')->insert(['employee_id' => 'e1', 'user_id' => 'ana', 'employee_code' => 'E1', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'department_id' => 'd1', 'position_id' => 'p1', 'status' => '1']);
        DB::unprepared("CREATE TABLE payroll_periods (period_id char(36) NULL, name varchar(64) NULL, status enum('Open','Computed','Approved','Released') NULL, pay_date date NULL)");
        DB::unprepared('CREATE TABLE payslips (employee_id char(36) NULL, period_id char(36) NULL, gross_pay decimal(12,2) NULL, total_deductions decimal(12,2) NULL, net_pay decimal(12,2) NULL)');
        DB::statement("INSERT INTO payroll_periods VALUES (1,'December','Released','2026-12-01'), (2,'Draft','Open','2026-12-02'), (3,'November','Released','2026-11-30')");
        DB::statement("INSERT INTO payslips VALUES ('e1',1,100.36,10.12,90.24), ('e2',1,200,10,190), ('e1',2,300,10,290), ('e1',3,400,10,390)");
        $this->actingAs($user)->getJson($this->base.'/download?sections[]=pay&format=pdf&from=2026-12-31&to=2026-12-01')->assertJsonValidationErrors('to');
        $data = app(PersonalData::class);
        $this->assertArrayHasKey('pay', $data->sections($user));
        $this->assertSame([['Payslip', '2026-12-01', 'December', 'Gross 100.36 · Deductions 10.12 · Net 90.24']], $data->rows($user, ['pay'], '2026-12-01', '2026-12-31'));
    }
}
