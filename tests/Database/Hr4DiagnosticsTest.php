<?php

namespace Tests\Database;

use App\Exceptions\RuleViolation;
use App\Hr4\Diagnostics\Diagnostics;
use App\Hr4\Diagnostics\ReportService;
use App\Hr4\Diagnostics\RequestService;
use App\Models\User;
use App\Support\Access;
use App\Support\ListPage;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Diagnostic scheduling against the seeded database: the legacy services and the Laravel ones file, approve, move,
 * reschedule, confirm and bill requests the same way, and list and report them the same way. Reference numbers are
 * compared without their running number, because AUTO_INCREMENT is not rolled back between the two runs.
 * Uploading the routing slip and the audit events are covered by the feature test only (legacy reads $_FILES,
 * and the legacy harness switches audits off).
 */
final class Hr4DiagnosticsTest extends TestCase
{
    use Hr4Parity;

    private const READ = <<<'SQL'
        SELECT request_id, ref_no, employee_id, department_id, branch_id, schedule_date, patient_name, age, gender, position_title, cost_center,
               mobile, email, package_id, status, latest_note, proposed_date, referral_file IS NOT NULL AS has_referral, referral_sent_to, signatory_name,
               approved_by, approved_at IS NOT NULL AS approved, endorsed_by, endorsed_at IS NOT NULL AS endorsed, soa_ref, soa_date, soa_amount, soa_due_date,
               billed_by, billed_at IS NOT NULL AS billed, created_by
          FROM diag_requests ORDER BY schedule_date, patient_name
        SQL;

    private const EVENTS = 'SELECT r.patient_name, ev.action, ev.note, ev.actor_id FROM diag_request_events ev JOIN diag_requests r ON r.request_id = ev.request_id
                             WHERE ev.created_at >= NOW() - INTERVAL 5 MINUTE ORDER BY r.patient_name, ev.action, ev.note';

    private const TOLD = "SELECT recipient_role, recipient_id, department_id, title, message, needs_action FROM notifications
                           WHERE source_table = 'diag_requests' AND created_at >= NOW() - INTERVAL 5 MINUTE ORDER BY title, recipient_role, recipient_id";

    private array $files = [];

    protected function tearDown(): void
    {
        // Both runs write referral slips; the database rows are rolled back, so the files go too.
        foreach (array_diff($this->slips(), $this->files) as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    /** Referral slips from both runs: the old code writes under its own storage folder, Laravel under storage/private/hr. */
    private function slips(): array
    {
        $year = date('Y');

        $old = OldCode::find();

        return array_merge(
            $old === null ? [] : (glob("$old/storage/private/hr/diagnostics/$year/*.pdf") ?: []),
            glob(config('filesystems.disks.private_files.root')."/diagnostics/$year/*.pdf") ?: [],
        );
    }

    private function mask(mixed $value): mixed
    {
        return json_decode((string) preg_replace('/(DS\d{6}[A-Z]{2,5})\d{7}/', '$1#######', json_encode($value, JSON_THROW_ON_ERROR)), true);
    }

    /**
     * The legacy list came whole: [counts, rows].
     *
     * @param  array{array<array-key, int>, array{rows: array<int, array<string, mixed>>}}  $list
     * @return array{array<array-key, int>, array<int, array<string, mixed>>}
     */
    private function whole(array $list): array
    {
        return [$list[0], $list[1]['rows']];
    }

    private function rows(string $sql): array
    {
        return array_map(static fn ($row) => (array) $row, DB::select($sql));
    }

    public function test_requests_follow_the_same_steps_and_reports_match_legacy(): void
    {
        $this->files = $this->slips();
        $this->app['env'] = 'local';
        $args = ['today' => date('Y-m-d'), 'later' => date('Y-m-d', strtotime('+5 days')), 'ortigas' => DB::table('diag_branches')->where('code', 'CF-ORTIGAS')->value('branch_id')];
        // The demo seed dates diag-3's check-up from the day it was loaded, so the billing and report dates follow it
        // (a fixed SOA date started failing once the check-up moved past it).
        $checkup = (string) DB::table('diag_requests')->where('request_id', 'diag-3')->value('actual_checkup_date');
        $day = static fn (string $shift): string => date('Y-m-d', (int) strtotime("$checkup $shift"));
        $args += ['soaEarly' => $day('-7 days'), 'soaEarlyDue' => $day('+23 days'), 'soa' => $checkup, 'soaDue' => $day('+31 days'), 'from' => $day('-60 days'), 'to' => $day('+30 days')];
        $read = self::READ;
        $script = <<<PHP
            \$s = new Atiera\\Hr4\\Diagnostics\\RequestService(); \$me = hr_me(); \$out = [];
            \$profile = diag_profile(\$me['employee_id']);
            \$out['profile'] = \$profile;
            [\$id, \$ref] = \$s->submit(\$profile, null, null, 'CareFirst Diagnostics - Cubao (CF-CUBAO)', \$args['today'], '0917 555 0192', 'Demo.Employee@Atiera.test', \$me);
            \$out['ref'] = \$ref;
            try { \$s->submit(\$profile, null, \$s->openRequest(\$me['employee_id']), 'CF-CUBAO', \$args['today'], '0917 555 0192', 'x@atiera.test', \$me); } catch (Throwable \$e) { \$out['again'] = \$e->getMessage(); }
            try { \$s->submit(\$profile, null, null, 'Nowhere', \$args['today'], '0917', 'x', \$me); } catch (Throwable \$e) { \$out['bad'] = \$e->getMessage(); }
            \$out['list'] = \$s->list('', '', false);
            \$out['rows'] = hr_all("$read");
            PHP;
        $expected = $this->legacy('demo.employee', $script, $args, ['Hr4/Diagnostics/diagnostics.php']);

        $user = User::where('username', 'demo.employee')->firstOrFail();
        $this->actingAs($user);
        $s = app(RequestService::class);
        $diagnostics = app(Diagnostics::class);
        $profile = $diagnostics->profile(app(Access::class)->for($user)['employee_id']);
        $out = ['profile' => $profile];
        [$id, $out['ref']] = $s->submit($profile, null, null, 'CareFirst Diagnostics - Cubao (CF-CUBAO)', $args['today'], '0917 555 0192', 'Demo.Employee@Atiera.test', $user);
        try {
            $s->submit($profile, null, $s->openRequest($profile['employee_id']), 'CF-CUBAO', $args['today'], '0917 555 0192', 'x@atiera.test', $user);
        } catch (RuleViolation $e) {
            $out['again'] = $e->getMessage();
        }
        try {
            $s->submit($profile, null, null, 'Nowhere', $args['today'], '0917', 'x', $user);
        } catch (RuleViolation $e) {
            $out['bad'] = $e->getMessage();
        }
        $out['list'] = $this->whole($s->list($user, '', new ListPage(size: 1000), false));
        $out['rows'] = $this->rows(self::READ);
        $strip = static function (array $out): array {
            $out['list'][0] = array_map('intval', $out['list'][0]);
            foreach ($out['list'][1] as &$row) {
                unset($row['request_id']);
            }
            foreach ($out['rows'] as &$row) {
                unset($row['request_id']);
            }

            return $out;
        };
        $this->assertSame($this->mask($strip($expected)), $this->mask($strip($out)));
        $this->assertStringStartsWith('DS'.date('ymd').'KIT', $out['ref']);
        DB::rollBack();
        DB::beginTransaction();

        // HR: approve (automatic package), move the clinic, send a new date back, confirm another, bill a completed one.
        $script = <<<PHP
            \$s = new Atiera\\Hr4\\Diagnostics\\RequestService(); \$me = hr_me(); \$out = [];
            \$out['approve'] = \$s->approve(diag_request('diag-6'), '', '', \$me);
            try { \$s->returnToEmployee(diag_request('diag-6'), 'Late'); } catch (Throwable \$e) { \$out['return'] = \$e->getMessage(); }
            \$out['move'] = \$s->changeBranch(diag_request('diag-6'), \$args['ortigas'], diag_request('diag-6')['schedule_date'], 'Renovation');
            \$out['reschedule'] = \$s->reschedule(diag_request('diag-6'), \$args['later'], 'return', 'Slot full', \$me);
            \$out['confirm'] = \$s->confirm(diag_request('diag-5'), '', \$me);
            try { \$s->bill(diag_request('diag-3'), 'SOA-P1', \$args['soaEarly'], 1500, \$args['soaEarlyDue'], \$me); } catch (Throwable \$e) { \$out['early'] = \$e->getMessage(); }
            \$out['bill'] = \$s->bill(diag_request('diag-3'), 'SOA-P1', \$args['soa'], 1500.25, \$args['soaDue'], \$me);
            unset(\$out['approve']['id'], \$out['move']['id']);
            \$out['notices'] = array_map(static fn (\$f) => ['text' => \$f['message'], 'url' => \$f['link']], array_values(array_filter(\$_SESSION['hr_flash'] ?? [], static fn (\$f) => \$f['type'] === 'dev')));
            \$out['list'] = \$s->list('', 'care', true);
            \$out['completed'] = \$s->list('Completed', '', true);
            \$out['report'] = (new Atiera\\Hr4\\Diagnostics\\ReportService())->report(\$args['from'], null, '', '', '');
            \$out['byStatus'] = (new Atiera\\Hr4\\Diagnostics\\ReportService())->report(null, \$args['to'], '', '', 'Billed / Closed');
            \$out['rows'] = hr_all("$read");
            \$out['events'] = hr_all("SELECT r.patient_name, ev.action, ev.note, ev.actor_id FROM diag_request_events ev JOIN diag_requests r ON r.request_id = ev.request_id WHERE ev.created_at >= NOW() - INTERVAL 5 MINUTE ORDER BY r.patient_name, ev.action, ev.note");
            \$out['told'] = hr_all("SELECT recipient_role, recipient_id, department_id, title, message, needs_action FROM notifications WHERE source_table = 'diag_requests' AND created_at >= NOW() - INTERVAL 5 MINUTE ORDER BY title, recipient_role, recipient_id");
            PHP;
        $expected = $this->legacy('demo.admin', $script, $args, ['Hr4/Diagnostics/diagnostics.php']);

        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $this->actingAs($admin);
        app()->forgetInstance(Diagnostics::class);
        app()->forgetInstance(RequestService::class);
        $s = app(RequestService::class);
        $diagnostics = app(Diagnostics::class);
        $out = [];
        $out['approve'] = $s->approve($diagnostics->request('diag-6'), '', '', $admin);
        try {
            $s->returnToEmployee($diagnostics->request('diag-6'), 'Late');
        } catch (RuleViolation $e) {
            $out['return'] = $e->getMessage();
        }
        $out['move'] = $s->changeBranch($diagnostics->request('diag-6'), $args['ortigas'], $diagnostics->request('diag-6')['schedule_date'], 'Renovation');
        $out['reschedule'] = $s->reschedule($diagnostics->request('diag-6'), $args['later'], 'return', 'Slot full', $admin);
        $out['confirm'] = $s->confirm($diagnostics->request('diag-5'), '', $admin);
        try {
            $s->bill($diagnostics->request('diag-3'), 'SOA-P1', $args['soaEarly'], 1500, $args['soaEarlyDue'], $admin);
        } catch (RuleViolation $e) {
            $out['early'] = $e->getMessage();
        }
        $out['bill'] = $s->bill($diagnostics->request('diag-3'), 'SOA-P1', $args['soa'], 1500.25, $args['soaDue'], $admin);
        unset($out['approve']['id'], $out['move']['id']);
        $out['notices'] = $diagnostics->notices();
        $out['list'] = $this->whole($s->list($admin, '', new ListPage('care', size: 1000), true));
        $out['completed'] = $this->whole($s->list($admin, 'Completed', new ListPage(size: 1000), true));
        $reports = app(ReportService::class);
        $out['report'] = $reports->report($admin, $args['from'], null, '', '', '');
        $out['byStatus'] = $reports->report($admin, null, $args['to'], '', '', 'Billed / Closed');
        $out['rows'] = $this->rows(self::READ);
        $out['events'] = $this->rows(self::EVENTS);
        $out['told'] = $this->rows(self::TOLD);

        $normalize = static function (array $out): array {
            foreach (['list', 'completed'] as $key) {
                $out[$key][0] = array_map('intval', $out[$key][0]);
            }
            foreach (['report', 'byStatus'] as $key) {
                $out[$key][0] = array_map('floatval', $out[$key][0]);
                foreach ([1, 2] as $part) {
                    $out[$key][$part] = array_map(static fn ($r) => ['label' => $r['label'], 'requests' => (int) $r['requests'], 'done' => (int) $r['done'], 'billed' => (float) $r['billed']], $out[$key][$part]);
                }
                $out[$key][3] = array_map(static fn ($r) => ['soa_amount' => $r['soa_amount'] !== null ? (float) $r['soa_amount'] : null] + $r, $out[$key][3]);
            }

            return $out;
        };
        // The slip link moved from file.php to the Laravel route.
        $expected['notices'] = array_map(static fn ($n) => ['text' => $n['text'], 'url' => str_replace('/file.php?', '/file?', $n['url'])], $expected['notices']);
        $this->assertSame($normalize($expected), $normalize($out));
        $this->assertSame(['Returned', $args['later'], $args['ortigas']], array_values((array) DB::table('diag_requests')->where('request_id', 'diag-6')->first(['status', 'proposed_date', 'branch_id'])));
    }
}
