<?php

namespace App\Hr3\TimeCheck;

use App\Shared\User\PrivacyConsents;
use App\Support\Db;
use App\Support\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * PHP side of the Python face service (legacy app/Hr3/TimeCheck/face-service.php). The service runs on this computer
 * with no cloud service (services.face.url, default http://127.0.0.1:5001) and needs services.face.token
 * (FACE_SERVICE_TOKEN) in the X-Face-Token header. Any URL that is not a loopback address is refused, so staff photos
 * and the token never go to another machine by a mistyped setting. The ON/OFF switch is system_settings
 * face_service_enabled (System Health).
 */
final class FaceService
{
    public function __construct(private Settings $settings, private PrivacyConsents $consents) {}

    public function url(): string
    {
        return rtrim((string) config('services.face.url', 'http://127.0.0.1:5001'), '/');
    }

    public static function urlIsLocal(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts)
            && ($parts['scheme'] ?? '') === 'http'
            && in_array(strtolower((string) ($parts['host'] ?? '')), ['127.0.0.1', 'localhost', '[::1]', '::1'], true)
            && ! isset($parts['user']) && ! isset($parts['pass']);
    }

    /** '' when the service is set up in .env, else what is missing, in plain words. */
    public function setupProblem(): string
    {
        if (strlen((string) config('services.face.token', '')) < 24) {
            return 'FACE_SERVICE_TOKEN is not set in .env (at least 24 characters).';
        }
        if (! self::urlIsLocal($this->url())) {
            return 'FACE_SERVICE_URL must point to this computer (http://127.0.0.1:...).';
        }

        return '';
    }

    /** Is the switch on (System Health)? On when it was never set. */
    public function enabled(): bool
    {
        return (string) $this->settings->get('face_service_enabled', '1') !== '0';
    }

    /** hr3_face_service_set_enabled(): flip the switch (System Health); the helper starts or stops Python to match. */
    public function setEnabled(bool $on, ?string $userId): void
    {
        $this->put('face_service_enabled', $on ? '1' : '0', $userId);
    }

    /** hr3_face_helper_check_in(): the helper (python/face_service/watch.sh via php artisan face:switch) is alive. */
    public function helperCheckIn(): void
    {
        $this->put('face_service_helper_seen', (string) time(), null);
    }

    /** Seconds since the helper last checked in; null when it never has. */
    public function helperSeenAgo(): ?int
    {
        $this->settings->forget('face_service_helper_seen');
        $seen = $this->settings->get('face_service_helper_seen');

        return is_numeric($seen) ? max(0, time() - (int) $seen) : null;
    }

    /**
     * hr3_face_service_state(): running / starting / stopping / off / no_helper / not_set_up, in words, for System Health.
     *
     * @return array<string, mixed>
     */
    public function state(): array
    {
        $this->settings->forget('face_service_enabled');
        $enabled = $this->enabled();
        $seenAgo = $this->helperSeenAgo();
        $helper = $seenAgo !== null && $seenAgo <= 30;
        $problem = $this->setupProblem();
        $up = $problem === '' && $this->call('GET', '/health', null, 3)['ok'];
        [$state, $text] = match (true) {
            $problem !== '' => ['not_set_up', 'Not set up: '.$problem],
            $up && $enabled => ['running', 'Running. Face clock-in works.'],
            $up => ['stopping', $helper ? 'Turning off…' : 'Still running: the helper that turns it off is not installed (see below).'],
            $enabled && $helper => ['starting', 'Starting… The very first start installs packages and downloads models, which can take a few minutes.'],
            $enabled => ['no_helper', 'Not running: the helper that starts it is not installed or not running (see below).'],
            default => ['off', 'Turned off. Staff cannot clock in by face; HR enters the attendance.'],
        };

        return ['state' => $state, 'text' => $text, 'enabled' => $enabled, 'running' => $up, 'helper' => $helper, 'helper_seen_ago' => $seenAgo];
    }

    private function put(string $key, string $value, ?string $userId): void
    {
        if (Db::exec('UPDATE system_settings SET setting_value = ?, updated_by = ? WHERE setting_key = ?', [$value, $userId, $key]) === 0 && ! Db::val('SELECT 1 FROM system_settings WHERE setting_key = ?', [$key])) {
            Db::exec('INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)', [$key, $value, $userId]);
        }
        $this->settings->forget($key);
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array{ok: bool, status: int, data: array<string, mixed>|null, error: string}
     */
    public function call(string $method, string $path, ?array $body = null, int $timeout = 45): array
    {
        if (($problem = $this->setupProblem()) !== '') {
            return ['ok' => false, 'status' => 0, 'data' => null, 'error' => $problem];
        }
        $request = Http::withHeaders(['Accept' => 'application/json', 'X-Face-Token' => (string) config('services.face.token')])
            ->withOptions(['proxy' => '', 'allow_redirects' => false]) // never through a proxy, even if one is set for the machine
            ->connectTimeout(2) // a local service answers at once; "off" must show quickly
            ->timeout($timeout);
        try {
            $response = $body !== null
                ? $request->withBody((string) json_encode($body, JSON_UNESCAPED_SLASHES), 'application/json')->send($method, $this->url().$path)
                : $request->send($method, $this->url().$path);
        } catch (ConnectionException $error) {
            // Only the cURL reason, as before ("Failed to connect to 127.0.0.1 port 5001 ...").
            $reason = trim((string) preg_replace(['~^cURL error \d+:\s*~', '~\s*\(see https?://[^)]*\).*$~s'], '', $error->getMessage()));

            return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'The Python face service is not running ('.$reason.').'];
        }
        $status = $response->status();
        $data = json_decode($response->body(), true);
        if ($status === 401) {
            return ['ok' => false, 'status' => 401, 'data' => null, 'error' => 'The Python face service refused FACE_SERVICE_TOKEN. Restart it after changing .env.'];
        }
        if ($status >= 400 || ! is_array($data)) {
            return ['ok' => false, 'status' => $status, 'data' => is_array($data) ? $data : null, 'error' => 'The Python face service answered with an error (HTTP '.$status.').'];
        }

        return ['ok' => true, 'status' => $status, 'data' => $data, 'error' => ''];
    }

    /**
     * hr3_face_reference_users(): everyone with a reference photo who agreed to face recognition. The Python service
     * forgets the fingerprint of anyone who is not in this list.
     *
     * @return list<array{user_id: string, path: string}>
     */
    public function referenceUsers(): array
    {
        if (! $this->consents->ready()) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'user_id' => (string) $row['user_id'],
            'path' => Hr3Files::abs((string) $row['reference_image'], 'faces') ?? Hr3Files::faceDir().'/missing',
        ], Db::all("SELECT u.user_id, u.reference_image FROM users u WHERE u.reference_image IS NOT NULL AND u.reference_image <> ''
            AND (SELECT c.decision FROM privacy_consents c WHERE c.user_id = u.user_id AND c.notice = ? AND c.version = ? ORDER BY c.consent_id DESC LIMIT 1) = 'given'",
            [PrivacyConsents::FACE, PrivacyConsents::VERSIONS[PrivacyConsents::FACE]]));
    }

    /**
     * hr3_face_service_summary(): short words for the page, from the service's FaceSet status.
     *
     * @param  array<string, mixed>  $faces
     * @param  array<string, string>  $names
     * @return array{enrolled: int, pending: int, running: bool, last_error: string, problems: list<string>}
     */
    public static function summary(array $faces, array $names = []): array
    {
        $problems = [];
        foreach ((array) ($faces['problems'] ?? []) as $problem) {
            $who = $names[$problem['user_id'] ?? ''] ?? ($problem['user_id'] ?? '?');
            $problems[] = $who.': '.($problem['problem'] ?? 'not set up');
        }

        return [
            'enrolled' => (int) ($faces['enrolled'] ?? 0),
            'pending' => (int) ($faces['pending'] ?? 0),
            'running' => ! empty($faces['running']),
            'last_error' => (string) ($faces['last_error'] ?? ''),
            'problems' => array_slice($problems, 0, 10),
        ];
    }
}
