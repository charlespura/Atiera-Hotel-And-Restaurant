<?php

namespace Tests\Feature\Hr3\TimeCheck;

use App\Hr3\TimeCheck\FaceAttendance;
use App\Hr3\TimeCheck\KioskGuard;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class KioskTest extends TestCase
{
    private string $base = '/hr3/time-check';

    private string $private;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->private = sys_get_temp_dir().'/kiosk-test-'.bin2hex(random_bytes(4));
        config(['filesystems.disks.private_files.root' => $this->private, 'services.face.token' => str_repeat('t', 32), 'services.face.url' => 'http://127.0.0.1:5001']);
        Schema::create('users', function (Blueprint $table) {
            $table->string('user_id')->primary();
            $table->string('username');
            $table->string('reference_image')->nullable();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('employees', function (Blueprint $table) {
            $table->string('employee_id')->primary();
            $table->string('user_id')->nullable();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('preferred_name')->nullable();
        });
        Schema::create('office_locations', function (Blueprint $table) {
            $table->increments('id');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->integer('allowed_radius');
        });
        Schema::create('kiosk_devices', function (Blueprint $table) {
            $table->string('device_id')->primary();
            $table->string('name');
            $table->string('token_hash', 64);
            $table->unsignedInteger('office_location_id')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_ip')->nullable();
            $table->timestamp('revoked_at')->nullable();
        });
        foreach (['erp_settings' => 'value', 'payroll_settings' => 'value', 'system_settings' => 'setting_value'] as $name => $column) {
            Schema::create($name, function (Blueprint $table) use ($column) {
                $table->string('setting_key')->primary();
                $table->string($column)->nullable();
            });
        }
        Schema::create('shifts', function (Blueprint $table) {
            $table->string('shift_id')->primary();
            $table->string('name');
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_overnight')->default(false);
        });
        Schema::create('employee_schedules', function (Blueprint $table) {
            $table->string('schedule_id')->primary();
            $table->string('employee_id');
            $table->string('shift_id');
            $table->date('work_date');
            $table->string('status')->default('scheduled');
        });
        Schema::create('attendance', function (Blueprint $table) {
            $table->string('attendance_id')->primary();
            $table->string('schedule_id');
            $table->string('user_id');
            $table->string('employee_id')->nullable();
            $table->dateTime('clock_in')->nullable();
            $table->dateTime('clock_out')->nullable();
            $table->string('clock_in_image')->nullable();
            $table->string('clock_out_image')->nullable();
            $table->decimal('clock_in_match', 5, 2)->nullable();
            $table->decimal('clock_out_match', 5, 2)->nullable();
            $table->decimal('hours_worked', 8, 2)->nullable();
        });
        Schema::create('rate_limits', function (Blueprint $table) {
            $table->id();
            $table->string('bucket');
            $table->string('ip_address');
            $table->timestamp('hit_at')->useCurrent();
        });
        Schema::create('user_audit_logs', function (Blueprint $table) {
            $table->string('audit_id')->primary();
            $table->string('actor_user_id')->nullable();
            $table->string('target_user_id')->nullable();
            $table->string('action');
            $table->text('details');
            $table->timestamp('created_at')->nullable();
        });
        DB::table('office_locations')->insert(['id' => 1, 'latitude' => 14.5995, 'longitude' => 120.9842, 'allowed_radius' => 100]);
        DB::table('users')->insert(['user_id' => 'u-ana', 'username' => 'ana', 'reference_image' => 'private:faces/'.str_repeat('a', 32).'.jpg']);
        DB::table('employees')->insert(['employee_id' => 'e-ana', 'user_id' => 'u-ana', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'preferred_name' => 'Annie']);
        DB::table('shifts')->insert(['shift_id' => 'day', 'name' => 'Day', 'start_time' => '08:00:00', 'end_time' => '17:00:00']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->private);
        parent::tearDown();
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(64, 64);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 120, 40));
        ob_start();
        imagejpeg($image, null, 95);
        imagedestroy($image);

        return (string) ob_get_clean();
    }

    private function frames(): array
    {
        $data = 'data:image/jpeg;base64,'.base64_encode($this->jpeg().str_repeat("\0", 1200));

        return ['frames' => ['main' => $data, 'blink' => $data, 'move' => $data]];
    }

    private function locate(): void
    {
        $this->post($this->base.'/geo-location.php', ['lat' => 14.5996, 'lng' => 120.9843, 'accuracy' => 20])->assertOk()->assertExactJson(['status' => 'allowed']);
    }

    public function test_the_page_keeps_its_address_and_needs_no_sign_in(): void
    {
        $this->withoutVite();
        $page = $this->get($this->base.'/clockin-python.php')->assertOk()->assertSee('name="csrf-token"', false)->viewData('page');
        $this->assertSame('hr3/time-check/clockin-python', $page['component']);
        $this->assertArrayHasKey('model', $page['props']['vision']);
        $this->assertArrayHasKey('bundle', $page['props']['vision']);
        $this->getJson($this->base.'/verify-python.php')->assertStatus(405)->assertHeader('Allow', 'POST')->assertExactJson(['ok' => false, 'message' => 'Use POST.']);
        $this->getJson($this->base.'/geo-location.php')->assertStatus(400)->assertExactJson(['error' => 'Missing coordinates']);
    }

    public function test_location_check_radius_accuracy_and_tries(): void
    {
        $url = $this->base.'/geo-location.php';
        $this->post($url, ['lat' => 'x', 'lng' => 1])->assertStatus(400);
        $this->post($url, ['lat' => 14.62, 'lng' => 121.0, 'accuracy' => 10])->assertForbidden()
            ->assertExactJson(['status' => 'denied', 'message' => 'You are not in the office location']);
        $this->post($url, ['lat' => 14.5996, 'lng' => 120.9843, 'accuracy' => 500])->assertForbidden()
            ->assertJsonPath('message', 'The location is not precise enough. Turn on precise location (GPS or Wi-Fi) and try again.');
        $this->locate();
        foreach (range(1, 7) as $ignored) {
            $this->post($url, ['lat' => 14.5996, 'lng' => 120.9843, 'accuracy' => 20]);
        }
        $this->post($url, ['lat' => 14.5996, 'lng' => 120.9843, 'accuracy' => 20])->assertStatus(429)
            ->assertJsonPath('message', 'Too many location checks. Please wait a few minutes.');
    }

    public function test_status_reports_the_service_and_the_place_rules(): void
    {
        $url = $this->base.'/verify-python.php?action=status';
        config(['services.face.token' => 'short']);
        $this->postJson($url)->assertExactJson(['ok' => true, 'service' => 'not_set_up', 'message' => 'FACE_SERVICE_TOKEN is not set in .env (at least 24 characters).']);
        config(['services.face.token' => str_repeat('t', 32), 'services.face.url' => 'http://10.0.0.5:5001']);
        $this->postJson($url)->assertJsonPath('service', 'not_set_up');
        config(['services.face.url' => 'http://127.0.0.1:5001']);
        DB::table('system_settings')->insert(['setting_key' => 'face_service_enabled', 'setting_value' => '0']);
        $this->postJson($url)->assertExactJson(['ok' => true, 'service' => 'disabled']);
        DB::table('system_settings')->delete();

        Http::fake([
            '127.0.0.1:5001/health' => Http::response(['faces' => ['enrolled' => 3, 'problems' => [['user_id' => 'u-ana', 'problem' => 'no face']]]]),
            '127.0.0.1:5001/faces/sync' => Http::response(['faces' => ['enrolled' => 3, 'pending' => 1, 'problems' => [['user_id' => 'u-ana', 'problem' => 'no face']]]]),
        ]);
        // Before the place check: only /health, and no usernames.
        $this->postJson($url)->assertJsonPath('service', 'on')->assertJsonPath('faces.problems.0', 'u-ana: no face');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/health') && $request->header('X-Face-Token')[0] === str_repeat('t', 32));
        $this->locate();
        $this->postJson($url)->assertJsonPath('faces.problems.0', 'ana: no face')->assertJsonPath('faces.pending', 1);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/faces/sync') && $request['users'][0]['user_id'] === 'u-ana');

        // A registered kiosk is required once one exists; then the office network when it is set.
        DB::table('kiosk_devices')->insert(['device_id' => 'k1', 'name' => 'Lobby', 'token_hash' => hash('sha256', str_repeat('b', 64))]);
        $this->postJson($this->base.'/verify-python.php?action=verify', $this->frames())->assertForbidden()
            ->assertJsonPath('code', 'place')->assertJsonPath('message', 'This device is not a registered ATIERA kiosk. Clock in at the kiosk, or ask HR to register this device.');
        $this->withCredentials()->withUnencryptedCookie(KioskGuard::COOKIE, str_repeat('b', 64));
        DB::table('erp_settings')->insert(['setting_key' => 'attendance_office_ips', 'value' => '10.1.0.0/16']);
        $this->postJson($this->base.'/verify-python.php?action=verify', $this->frames())->assertForbidden()
            ->assertJsonPath('message', 'Clock-in works only on the office network.');
        $this->assertTrue(KioskGuard::ipIn('10.1.4.7', '10.1.0.0/16, 192.168.1.5'));
        $this->assertFalse(KioskGuard::ipIn('10.2.0.1', '10.1.0.0/16'));
        $this->assertTrue(KioskGuard::ipIn('192.168.1.5', '10.1.0.0/16 192.168.1.5'));
    }

    public function test_verify_clocks_in_then_out_and_audits(): void
    {
        $this->travelTo(new DateTimeImmutable('2026-12-12 08:03:00', new DateTimeZone('Asia/Manila')));
        DB::table('employee_schedules')->insert(['schedule_id' => 's1', 'employee_id' => 'e-ana', 'shift_id' => 'day', 'work_date' => '2026-12-12']);
        $match = ['ok' => true, 'user_id' => 'u-ana', 'confidence' => 87.5, 'ms' => 900];
        Http::fakeSequence('127.0.0.1:5001/verify')->push($match)->push($match)->push($match)
            ->push(['ok' => false, 'code' => 'spoof', 'message' => 'Live check failed.']);
        $url = $this->base.'/verify-python.php?action=verify';

        $this->postJson($url, $this->frames())->assertForbidden()->assertJsonPath('code', 'location');
        $this->locate();
        $this->postJson($url, ['frames' => ['main' => 'x']])->assertStatus(400)->assertJsonPath('code', 'bad_frame');
        $this->postJson($url, $this->frames())->assertOk()
            ->assertJsonPath('ok', true)->assertJsonPath('code', 'clock_in')->assertJsonPath('name', 'Annie Cruz')
            ->assertJsonPath('message', 'Annie Cruz Clocked In! Shift: Day (08:00:00-17:00:00)')->assertJsonPath('shift', 'Day 08:00–17:00');
        $row = (array) DB::table('attendance')->first();
        $this->assertSame(['s1', 'u-ana', 'e-ana', '2026-12-12 08:03:00'], [$row['schedule_id'], $row['user_id'], $row['employee_id'], $row['clock_in']]);
        $this->assertEquals(87.5, $row['clock_in_match']);
        $this->assertMatchesRegularExpression('~^private:attendance/2026/[a-f0-9]{32}\.jpg$~', $row['clock_in_image']);
        $this->assertFileExists($this->private.'/'.substr($row['clock_in_image'], 8));
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'timeCheck.face_python.clock_in', 'target_user_id' => 'u-ana']);

        $this->postJson($url, $this->frames())->assertJsonPath('ok', false)->assertJsonPath('message', 'Annie Cruz already clocked in at 08:03.');
        $this->travelTo(new DateTimeImmutable('2026-12-12 17:05:00', new DateTimeZone('Asia/Manila')));
        $this->postJson($url, $this->frames())->assertJsonPath('code', 'clock_out')->assertJsonPath('hours', '9h 02m')
            ->assertJsonPath('message', 'Annie Cruz Clocked Out! Hours worked: 9h 02m');
        $this->assertSame('2026-12-12 17:05:00', DB::table('attendance')->value('clock_out'));

        $this->travelTo(new DateTimeImmutable('2026-12-12 17:10:00', new DateTimeZone('Asia/Manila')));
        $this->postJson($url, $this->frames())->assertExactJson(['ok' => false, 'type' => 'error', 'code' => 'spoof', 'message' => 'Live check failed.']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'timeCheck.face_python.reject']);
        $this->travelBack();
    }

    public function test_the_clock_in_rule(): void
    {
        $tz = new DateTimeZone('Asia/Manila');
        $at = static fn (string $time) => new DateTimeImmutable("2026-12-12 $time", $tz);
        $shift = ['schedule_id' => 's1', 'work_date' => '2026-12-12', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'is_overnight' => 0, 'shift_name' => 'Day'];

        $this->assertSame('⏳ Too early to clock in. Clock-in opens at 07:30 (your shift starts at 08:00).', FaceAttendance::decide(null, $shift, null, $at('07:20:00'), 'Ana')['message']);
        $this->assertSame(['clock_in', 0], [FaceAttendance::decide(null, $shift, null, $at('08:05:00'), 'Ana')['action'], FaceAttendance::decide(null, $shift, null, $at('08:05:00'), 'Ana')['late_minutes']]);
        $this->assertSame(6, FaceAttendance::decide(null, $shift, null, $at('08:05:01'), 'Ana')['late_minutes']);
        $this->assertSame("Ana's shift ended at 17:00. Ask your manager or HR to enter the attendance, or file an attendance correction.", FaceAttendance::decide(null, $shift, null, $at('17:00:00'), 'Ana')['message']);
        $this->assertSame('⚠️ Ana has no schedule or shift assigned for today.', FaceAttendance::decide(null, null, null, $at('09:00:00'), 'Ana')['message']);
        $this->assertSame('Ana already clocked out for this shift.', FaceAttendance::decide(null, $shift, ['clock_out' => '2026-12-12 17:00:00'], $at('09:00:00'), 'Ana')['message']);
        $open = $shift + ['attendance_id' => 'a1', 'clock_in' => '2026-12-12 08:00:00'];
        $this->assertSame('clock_out', FaceAttendance::decide($open, $shift, ['clock_out' => null], $at('22:59:00'), 'Ana')['action']);
        // Six hours after the end the open clock-in is left for HR, and the finished shift refuses a new clock-in.
        $this->assertStringContainsString('without a clock-out', FaceAttendance::decide($open, $shift, ['clock_out' => null], $at('23:01:00'), 'Ana')['message']);
        $night = ['work_date' => '2026-12-11', 'start_time' => '22:00:00', 'end_time' => '06:00:00', 'is_overnight' => 1];
        [$start, $end] = FaceAttendance::window($night['work_date'], $night['start_time'], $night['end_time'], true, $tz);
        $this->assertSame(['2026-12-11 22:00', '2026-12-12 06:00'], [$start->format('Y-m-d H:i'), $end->format('Y-m-d H:i')]);
        $this->assertSame(['8h 05m', '9h 00m'], [FaceAttendance::hoursText(8.0833), FaceAttendance::hoursText(8.9999)]);
    }
}
