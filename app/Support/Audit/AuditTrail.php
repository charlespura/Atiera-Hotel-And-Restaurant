<?php

namespace App\Support\Audit;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/** Writes append-only-compatible audit rows to the database table shared with legacy pages. */
final class AuditTrail
{
    private const SECRET_FIELDS = '~pass(word|wd|code|phrase)?($|_)|password|pwd|secret|token|otp|csrf|nonce|signature|api_?key|private_?key|credential|recaptcha|captcha|verification_code|recovery_code|auth_code|security_code|login_code|quick_code|two_factor|2fa|cvv|card_number|face_(token|image|descriptor)|remember|(^|_)pin($|_)|^code$~i';
    private const MASKED_FIELDS = '~(^|_)(sss|tin|philhealth|pagibig|pag_ibig|hdmf|gsis|umid)(_|$)|bank|account_n(o|umber)|passport~i';
    private const OMIT_DIFF_FIELDS = '~(^|_)(updated_at|created_at|modified_at|last_activity|sync_status)$~';

    /**
     * Record a named event. Additional options: description, module, status, target_user_id,
     * before, after, and actor. Logging failures are reported and never interrupt the caller.
     *
     * @param array<string, mixed> $details
     * @param array<string, mixed> $options
     */
    public function log(string $action, array $details = [], array $options = []): bool
    {
        $request = request();
        // A scheduled job or command has no visit behind it: Laravel still gives it an empty request.
        $command = app()->runningInConsole() && ! app()->runningUnitTests();
        $request->attributes->set('atiera.audit.named', true);

        if (getenv('HR3_AUDIT_DISABLED') === '1') {
            return false;
        }

        try {
            $action = substr((string) preg_replace('/[^A-Za-z0-9_.\-]/', '_', $action), 0, 128);
            $details = $this->clean($details);
            if (isset($options['before']) || isset($options['after'])) {
                $changes = $this->diff((array) ($options['before'] ?? []), (array) ($options['after'] ?? []));
                if ($changes !== []) {
                    $details['changes'] = $changes;
                }
            }

            $actor = is_array($options['actor'] ?? null) ? $options['actor'] : $this->actor();
            $module = (string) ($options['module'] ?? $this->module($action));
            $description = trim((string) ($options['description'] ?? ''));
            if ($description === '') {
                $description = $this->describe($action, $details);
            }
            $requestId = $request->attributes->get('atiera.audit.request_id');
            if (!is_string($requestId)) {
                $requestId = bin2hex(random_bytes(8));
                $request->attributes->set('atiera.audit.request_id', $requestId);
            }
            $details['request_id'] = $requestId;

            $row = [
                'audit_id' => (string) Str::uuid(),
                'actor_user_id' => $actor['user_id'] ?? null,
                'target_user_id' => $options['target_user_id'] ?? null,
                'action' => $action,
                'action_group' => self::group($action),
                'module' => substr($module, 0, 64),
                'description' => mb_substr($description, 0, 255),
                'status' => ($options['status'] ?? 'success') === 'failed' ? 'failed' : 'success',
                'actor_type' => (string) ($actor['type'] ?? 'user'),
                'actor_name' => isset($actor['name']) ? mb_substr((string) $actor['name'], 0, 150) : null,
                'actor_role' => isset($actor['role']) ? mb_substr((string) $actor['role'], 0, 100) : null,
                'method' => $command ? 'CLI' : substr($request->method(), 0, 8),
                'page' => $command ? 'cli/artisan' : substr('/' . ltrim($request->path(), '/'), 0, 255),
                'ip_address' => $request->ip() ? substr((string) $request->ip(), 0, 45) : null,
                'user_agent' => $request->userAgent() ? mb_substr((string) $request->userAgent(), 0, 255) : null,
                'details' => $details,
            ];

            $saved = $this->insert($row);
            if ($saved) {
                $this->pruneOccasionally();
            }

            return $saved;
        } catch (Throwable $exception) {
            Log::error('Audit log failed; request will continue.', ['exception' => $exception]);
            return false;
        }
    }

    /** Remove credentials, mask personal numbers, and bound data size before persistence. */
    public function clean(mixed $value, string $key = '', int $depth = 0): mixed
    {
        if ($key !== '' && preg_match(self::SECRET_FIELDS, $key)) {
            return ($value === null || $value === '') ? $value : '[hidden]';
        }
        if (is_array($value)) {
            if ($depth >= 4) {
                return '[nested data]';
            }
            $clean = [];
            foreach (array_slice($value, 0, 60, true) as $childKey => $child) {
                $clean[$childKey] = $this->clean($child, is_string($childKey) ? $childKey : $key, $depth + 1);
            }
            if (count($value) > 60) {
                $clean['…'] = (count($value) - 60) . ' more';
            }

            return $clean;
        }
        if (is_object($value)) {
            return $this->clean((array) $value, $key, $depth);
        }
        if (is_string($value)) {
            if (preg_match('~^data:[a-z]+/[a-z0-9.+-]+;base64,~i', $value)
                || (strlen($value) > 2000 && preg_match('~^[A-Za-z0-9+/=\s]+$~', $value))) {
                return '[file data, ' . number_format(strlen($value)) . ' characters]';
            }
            if ($key !== '' && preg_match(self::MASKED_FIELDS, $key) && $value !== '') {
                $plain = preg_replace('/[^A-Za-z0-9]/', '', $value);
                return strlen($plain) <= 4 ? '••••' : '••••' . substr($plain, -4);
            }
            if (!mb_check_encoding($value, 'UTF-8')) {
                return '[binary data]';
            }

            return mb_strlen($value) > 500 ? mb_substr($value, 0, 500) . '…' : $value;
        }

        return is_scalar($value) || $value === null ? $value : '[unsupported data]';
    }

    /**
     * @param array<string, mixed> $before @param array<string, mixed> $after @return array<string, array{from: mixed, to: mixed}>
     * @param array<mixed> $after
     * @return array<array-key, array<string, mixed>>
     */
    private function diff(array $before, array $after): array
    {
        $changes = [];
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $field) {
            $old = $before[$field] ?? null;
            $new = $after[$field] ?? null;
            if ((is_scalar($old) && is_scalar($new) ? (string) $old === (string) $new : $old == $new)
                || preg_match(self::OMIT_DIFF_FIELDS, (string) $field)) {
                continue;
            }
            $changes[$field] = [
                'from' => $this->clean($old, (string) $field),
                'to' => $this->clean($new, (string) $field),
            ];
        }

        return $changes;
    }

    /** @param array<string, mixed> $row */
    private function insert(array $row): bool
    {
        $details = $row['details'];
        $extended = $row;
        unset($extended['details']);
        $extended['details'] = $this->encode($details);

        try {
            $this->connection()->table('user_audit_logs')->insert($extended);
            return true;
        } catch (QueryException $exception) {
            if (!$this->unknownExtendedColumn($exception)) {
                if ($this->foreignKeyFailure($exception)) {
                    $details['actor_user_id'] = $row['actor_user_id'];
                    $details['target_user_id'] = $row['target_user_id'];
                    $extended['actor_user_id'] = null;
                    $extended['target_user_id'] = null;
                    $extended['details'] = $this->encode($details);
                    try {
                        $this->connection()->table('user_audit_logs')->insert($extended);
                        return true;
                    } catch (Throwable $retryError) {
                        Log::warning('Audit insert failed after removing stale account references.', ['exception' => $retryError]);
                        return false;
                    }
                }

                Log::warning('Extended audit insert failed.', ['exception' => $exception]);
                return false;
            }

            $details['_audit'] = array_intersect_key($row, array_flip([
                'action_group', 'module', 'description', 'status', 'actor_type', 'actor_name', 'actor_role',
                'method', 'page', 'ip_address', 'user_agent',
            ]));
            return $this->insertLegacy($row, $details, $row['actor_user_id'], $row['target_user_id']);
        }
    }

    /**
     * @param array<string, mixed> $row @param array<string, mixed> $details
     * @param array<mixed> $details
     */
    private function insertLegacy(array $row, array $details, ?string $actorId, ?string $targetId): bool
    {
        try {
            $this->connection()->table('user_audit_logs')->insert([
                'audit_id' => $row['audit_id'],
                'actor_user_id' => $actorId,
                'target_user_id' => $targetId,
                'action' => $row['action'],
                'details' => $this->encode($details),
                'created_at' => now(),
            ]);

            return true;
        } catch (Throwable $exception) {
            Log::warning('Legacy audit insert failed.', ['exception' => $exception]);
            return false;
        }
    }

    /** @param array<string, mixed> $details */
    private function encode(array $details): string
    {
        return (string) json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function unknownExtendedColumn(QueryException $exception): bool
    {
        return (int) ($exception->errorInfo[1] ?? 0) === 1054
            || preg_match('/unknown column|no such column|has no column named/i', $exception->getMessage()) === 1;
    }

    private function foreignKeyFailure(QueryException $exception): bool
    {
        return (int) ($exception->errorInfo[1] ?? 0) === 1452;
    }

    private function pruneOccasionally(): void
    {
        $days = (int) config('atiera.audit_retention_days', 365);
        if ($days <= 0 || random_int(1, 500) !== 1) {
            return;
        }

        try {
            $this->connection()->delete('DELETE FROM user_audit_logs WHERE created_at < (NOW() - INTERVAL ' . max(30, $days) . ' DAY) LIMIT 1000');
        } catch (Throwable $exception) {
            Log::notice('Audit retention cleanup skipped.', ['exception' => $exception]);
        }
    }

    /** Audit writes use a second connection so surrounding business rollbacks do not erase them. */
    private function connection(): \Illuminate\Database\Connection
    {
        return config('database.default') === 'mysql'
            ? DB::connection('audit')
            : DB::connection();
    }

    /** @return array{user_id: ?string, type: string, name: ?string, role: ?string} */
    private function actor(): array
    {
        $request = request();
        $user = Auth::user();
        if ($user instanceof User) {
            return [
                'user_id' => (string) $user->user_id,
                'type' => $request->is('mobileAppApi/*') ? 'mobile' : 'user',
                'name' => $user->displayName(),
                'role' => implode(', ', app(\App\Support\Access::class)->for($user)['roles']) ?: null,
            ];
        }

        return [
            'user_id' => null,
            'type' => PHP_SAPI === 'cli' ? 'system' : 'guest',
            'name' => PHP_SAPI === 'cli' ? 'System' : 'Not signed in',
            'role' => null,
        ];
    }

    private function module(string $action): string
    {
        $prefix = strstr($action, '.', true);
        if ($prefix !== false && $prefix !== '') {
            return $prefix;
        }

        $path = trim((string) request()->path(), '/');
        if ($path === '') {
            return PHP_SAPI === 'cli' ? 'system' : 'auth';
        }

        return explode('/', $path)[0];
    }

    /** @param array<string, mixed> $details */
    private function describe(string $action, array $details): string
    {
        $parts = explode('.', $action);
        if (count($parts) > 1) {
            array_shift($parts);
        }
        $text = Str::headline(implode(' ', $parts));
        $facts = [];
        foreach (['name', 'title', 'employee', 'employee_name', 'status', 'from', 'to', 'type', 'amount', 'date', 'reference'] as $key) {
            if (isset($details[$key]) && is_scalar($details[$key]) && (string) $details[$key] !== '') {
                $facts[] = str_replace('_', ' ', $key) . ' ' . $details[$key];
            }
            if (count($facts) >= 3) {
                break;
            }
        }

        return $text . ($facts === [] ? '' : ': ' . implode(', ', $facts));
    }

    /** app_audit_group(): the kind of action (login, logout, reject, approve, delete, create, update or other). */
    public static function group(string $action): string
    {
        $parts = explode('.', $action);
        $last = (string) end($parts);
        $groups = [
            'login' => '(^|[._])(login|signin|sign_in|qr_login|quick_login|quick_signin)',
            'logout' => '(^|[._])(logout|signout|sign_out|session_timeout)',
            'reject' => '(^|[._])(reject|decline|deny|disapprove|cancel|return)',
            'approve' => '(^|[._])(approve|accept|release|confirm|endorse|regularize|hire)',
            'delete' => '(^|[._])(delete|remove|archive|dispose|revoke|unassign|deactivate|terminate|clear)',
            'create' => '(^|[._])(create|add|insert|new|store|upload|enroll|register|post|assign|generate|file|apply|request|import|book|reserve|clock|time_?in|time_?out|check_?in|check_?out|invite|schedule)',
            'update' => '(^|[._])(update|edit|save|change|set|toggle|mark|reset|sync|move|adjust|rate|review|sign|complete|activate|enable|disable|lock|unlock|verify|acknowledge|transfer|promote|close|open|restore|attach|score|grade|compute|run|process|send|submit)',
        ];

        foreach ([$last, $action] as $subject) {
            foreach ($groups as $group => $pattern) {
                if (preg_match('~' . $pattern . '~i', $subject)) {
                    return $group;
                }
            }
        }

        return 'other';
    }
}
