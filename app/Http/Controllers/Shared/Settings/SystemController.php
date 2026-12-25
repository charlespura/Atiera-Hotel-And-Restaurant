<?php

namespace App\Http\Controllers\Shared\Settings;

use App\Hr3\TimeCheck\FaceService;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\StepUp;
use App\System\Backup\Backup;
use App\System\CronJobs;
use App\System\SystemStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Settings → System status (legacy shared/settings/module-name.php) and Monitoring & Maintenance (legacy
 * shared/settings/system-health.php): company-wide user.manage opens them. Backups (back up now, test the newest copy,
 * download it after a step-up), the scheduled jobs ("Run now" for system.settings.manage) and the face recognition switch
 * (system.settings.manage). Every action is in the audit trail.
 */
final class SystemController
{
    public function __construct(private Access $access, private SystemStatus $status, private AuditTrail $audit) {}

    public function legacy(Request $request, string $page): RedirectResponse
    {
        $to = ['module-name' => '/shared/settings/system-status', 'system-health' => '/shared/settings/system-health'][$page];

        return redirect($to.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    private function allow(Request $request): void
    {
        abort_unless($this->access->scope(User::signedIn($request), 'user.manage') === 'all', 403, 'Only administrators can open this page.');
    }

    public function status(Request $request): Response
    {
        $this->allow($request);
        $email = $this->status->email();
        $discord = $this->status->discord();

        return Inertia::render('shared/settings/system-status', [
            'departments' => array_map(static fn (array $d): array => $d + ['ago' => SystemStatus::ago($d['last_change'])], $this->status->departments()),
            'email' => $email + ['last_ago' => SystemStatus::ago($email['last_attempt']),
                'stuck_for' => $email['oldest_waiting'] === null ? null : str_replace(' ago', '', SystemStatus::ago($email['oldest_waiting']))],
            'discord' => $discord + ['last_ago' => SystemStatus::ago($discord['last_attempt'])],
            'settings' => $this->status->settings(),
            'visits' => array_map(static fn (array $v): array => [$v[0], SystemStatus::ago($v[1])], $this->status->pageVisits()),
            'backups' => $this->backups(),
        ]);
    }

    public function health(Request $request, FaceService $face): Response
    {
        $this->allow($request);
        $disk = @disk_total_space(base_path()) ?: 0;
        $diskPercent = $disk > 0 ? round(100 - ((@disk_free_space(base_path()) ?: 0) / $disk * 100), 2) : 0;
        $limit = $this->bytes((string) ini_get('memory_limit'));
        $memPercent = $limit > 0 ? round(memory_get_usage(true) / $limit * 100, 2) : 0;
        try {
            $this->status->pingDatabase();
            $database = ['ok' => true, 'text' => 'Connection Successful (main DB)'];
        } catch (Throwable $error) {
            $database = ['ok' => false, 'text' => 'Connection Failed (main DB): '.$error->getMessage()];
        }
        $cronStatus = CronJobs::all();
        $jobs = [];
        $alerts = [];
        foreach (CronJobs::JOBS as $key => $job) {
            $entry = $cronStatus[$key] ?? null;
            $health = CronJobs::health($job, $entry);
            if (in_array($health['state'], ['failed', 'late'], true)) {
                $alerts[] = 'Scheduled job "'.$job['label'].'": '.strtolower($health['text']).'.';
            }
            $lastAt = isset($entry['finished_at']) ? (int) strtotime((string) $entry['finished_at']) : (isset($entry['started_at']) ? (int) strtotime((string) $entry['started_at']) : null);
            $jobs[] = ['key' => $key, 'label' => $job['label'], 'when' => $job['when'], 'does' => $job['does'], 'command' => $job['command'], 'run_now' => $job['run_now'],
                'state' => $health['state'], 'text' => $health['text'], 'last' => $lastAt ? date('M j, Y g:i A', $lastAt) : null, 'last_ago' => $lastAt ? SystemStatus::ago(time() - $lastAt) : null,
                'by' => $entry['by'] ?? null, 'seconds' => $entry['seconds'] ?? null, 'message' => $entry['message'] ?? null];
        }
        $faceState = $face->state();
        if (in_array($faceState['state'], ['no_helper', 'not_set_up'], true)) {
            $alerts[] = 'Face recognition: '.$faceState['text'];
        }
        $backups = $this->backups();
        if ($diskPercent > 90) {
            array_unshift($alerts, "Disk usage is high: {$diskPercent}%");
        }
        if ($memPercent > 85) {
            array_unshift($alerts, "PHP memory usage high: {$memPercent}%");
        }

        return Inertia::render('shared/settings/system-health', [
            'disk' => ['percent' => $diskPercent, 'total' => $disk > 0 ? round($disk / 1073741824, 1).' GB' : '—'],
            'memory' => ['percent' => $memPercent, 'limit' => (string) ini_get('memory_limit')],
            'database' => $database + ['name' => Backup::config()['db']],
            'backups' => $backups,
            'alerts' => array_merge($alerts, $backups['messages']),
            'jobs' => $jobs,
            'face' => $faceState,
            'canManage' => $this->access->can(User::signedIn($request), 'system.settings.manage'),
            'departments' => array_map(static fn (array $d): array => $d + ['ago' => SystemStatus::ago($d['last_change'])], $this->status->departments()),
            'checkedAt' => date('l, d M Y | H:i:s'),
            'csrfToken' => csrf_token(),
        ]);
    }

    /** Back up now, test restore, download newest (step-up), run a scheduled job, or flip face recognition. */
    public function act(Request $request, FaceService $face): RedirectResponse|BinaryFileResponse
    {
        $this->allow($request);
        $user = User::signedIn($request);
        $who = $user->displayName();
        $back = '/shared/settings/system-health';
        $action = (string) $request->input('action');
        @set_time_limit(600);

        if ($action === 'download') {
            if (! StepUp::fresh($request)) {
                return StepUp::redirect('download a backup', $back);
            }
            $newest = Backup::all()[0] ?? null;
            if (! $newest) {
                return redirect($back)->with('danger', __('There is no backup to download yet.'));
            }
            $this->audit->log('system.backup.download', ['file' => $newest['folder'].'/'.$newest['name'], 'bytes' => $newest['bytes']],
                ['module' => 'settings', 'description' => 'Downloaded the encrypted backup '.$newest['name']]);

            return response()->download($newest['path'], $newest['name'], ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
        }
        if ($action === 'backup') {
            $entry = Backup::run($who);
            $this->audit->log('system.backup.create', ['file' => $entry['file'], 'error' => $entry['error']], ['module' => 'settings', 'status' => $entry['ok'] ? 'success' : 'failed',
                'description' => $entry['ok'] ? 'Made a database backup' : 'Database backup failed']);

            return redirect($back)->with($entry['ok'] ? 'success' : 'danger', $entry['ok']
                ? 'Backup saved: '.Backup::size($entry['bytes']).', '.$entry['tables'].' tables, '.number_format($entry['rows']).' rows.'
                : 'Backup failed: '.$entry['error']);
        }
        if ($action === 'test') {
            $entry = Backup::restoreTest(null, $who);
            $this->audit->log('system.backup.restore_test', ['file' => $entry['file'], 'error' => $entry['error']], ['module' => 'settings', 'status' => $entry['ok'] ? 'success' : 'failed',
                'description' => $entry['ok'] ? 'Restore test passed' : 'Restore test failed']);

            return redirect($back)->with($entry['ok'] ? 'success' : 'danger', $entry['ok']
                ? 'Restore test passed: '.$entry['tables'].' tables and '.number_format($entry['rows']).' rows came back, then the test database was emptied.'
                : 'Restore test failed: '.($entry['error'] ?: implode(' ', array_slice($entry['problems'], 0, 3))));
        }
        if ($action === 'cron') {
            $key = (string) $request->input('job');
            $job = CronJobs::JOBS[$key] ?? null;
            if (! $this->access->can($user, 'system.settings.manage')) {
                return redirect($back.'#scheduled-jobs')->with('danger', __('Only the Super Admin can run a scheduled job from here.'));
            }
            if (! $job || ! $job['run_now']) {
                return redirect($back.'#scheduled-jobs')->with('danger', __('That job cannot be run from this page.'));
            }
            $result = CronJobs::runNow($key, $who);
            $this->audit->log('system.cron.run', ['job' => $key, 'seconds' => $result['seconds'], 'message' => $result['message']], ['module' => 'settings',
                'status' => $result['ok'] ? 'success' : 'failed', 'description' => 'Ran the scheduled job "'.$job['label'].'" by hand']);

            return redirect($back.'#scheduled-jobs')->with($result['ok'] ? 'success' : 'danger', $job['label'].($result['ok'] ? ' worked: ' : ' failed: ').$result['message']);
        }
        if (in_array($action, ['face_on', 'face_off'], true)) {
            if (! $this->access->can($user, 'system.settings.manage')) {
                return redirect($back.'#face-service')->with('danger', __('Only the Super Admin can turn face recognition on or off.'));
            }
            $on = $action === 'face_on';
            try {
                $face->setEnabled($on, (string) $user->user_id);
                $this->audit->log('system.face_service.'.($on ? 'on' : 'off'), [], ['module' => 'settings', 'description' => 'Turned face recognition '.($on ? 'on' : 'off')]);
            } catch (Throwable $error) {
                return redirect($back.'#face-service')->with('danger', __('Could not save the switch: :value1', ['value1' => $error->getMessage()]));
            }

            return redirect($back.'#face-service')->with('success', ($on ? __('Face recognition turned on. It is ready in a few seconds (the very first start takes a few minutes).') : __('Face recognition turned off. Staff clock-ins go through HR until you turn it on again.')));
        }

        return redirect($back);
    }

    /**
     * Backup summary for both pages.
     *
     * @return array<string, mixed>
     */
    private function backups(): array
    {
        $files = Backup::all();
        $status = Backup::status();
        $health = Backup::health($status, null, $files);
        $test = $status['restore_test'] ?? null;

        return [
            'state' => $health['state'], 'messages' => $health['messages'],
            'newest' => $files ? SystemStatus::ago(time() - $files[0]['time']).' · '.Backup::size($files[0]['bytes']) : null,
            'daily' => count(array_filter($files, static fn (array $f): bool => $f['folder'] === 'daily')),
            'weekly' => count(array_filter($files, static fn (array $f): bool => $f['folder'] === 'weekly')),
            'keepDaily' => Backup::KEEP_DAILY, 'keepWeekly' => Backup::KEEP_WEEKLY,
            'test' => $test ? ($test['ok'] ? 'Passed' : 'Failed').' · '.SystemStatus::ago(time() - (int) strtotime((string) $test['at'])).' · '.$test['tables'].' tables, '.number_format((int) $test['rows']).' rows' : null,
            'database' => Backup::config()['db'],
            'keySource' => Backup::keySource(),
        ];
    }

    private function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return 0;
        }
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1073741824,
            'm' => $number * 1048576,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
