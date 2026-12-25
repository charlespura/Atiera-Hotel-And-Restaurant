<?php

namespace App\Hr2\Ess;

use App\Exceptions\RuleViolation;
use App\Support\Db;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

final class ProfileRequestService
{
    public const FIELDS = [
        'phone' => ['Mobile number', 'tel'],
        'personal_email' => ['Personal email', 'email'],
        'preferred_name' => ['Preferred name', 'text'],
        'emergency_contact_name' => ['Emergency contact name', 'text'],
        'emergency_contact_relation' => ['Emergency contact relationship', 'text'],
        'emergency_contact_phone' => ['Emergency contact number', 'tel'],
    ];

    public function __construct(private Notifier $notifier) {}

    public static function label(string $field): string
    {
        return self::FIELDS[$field][0] ?? ucfirst(str_replace('_', ' ', $field));
    }

    public static function error(string $field, string $value): ?string
    {
        if (! isset(self::FIELDS[$field])) {
            return 'Choose what to change.';
        }
        if ($value === '') {
            return 'Enter the new value.';
        }
        if ($field === 'personal_email' && ! filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return 'Enter a valid email address.';
        }
        if (self::FIELDS[$field][1] === 'tel' && ! preg_match('/^\d{11}$/', $value)) {
            return 'Enter an 11-digit number, such as 09171234567.';
        }
        if (mb_strlen($value) > ($field === 'emergency_contact_relation' ? 32 : 128) && $field !== 'personal_email') {
            return 'That value is too long.';
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    public function pending(string $id): ?array
    {
        $request = Db::one('SELECT r.*, e.department_id, e.user_id FROM ess_change_requests r
            JOIN employees e ON e.employee_id = r.employee_id WHERE r.request_id = ?', [$id]);

        return $request && $request['status'] === 'Pending' ? $request : null;
    }

    /** @return list<array<string, mixed>> */
    public function mine(string $employeeId): array
    {
        return Db::all('SELECT * FROM ess_change_requests WHERE employee_id = ? ORDER BY created_at DESC', [$employeeId]);
    }

    /**
     * @param array<int, string> $params
     * @return list<array<string, mixed>>
     */
    public function queue(string $employeeId, string $where, array $params): array
    {
        return Db::all("SELECT r.*, CONCAT(e.first_name, ' ', e.last_name) AS name FROM ess_change_requests r
            JOIN employees e ON e.employee_id = r.employee_id
            WHERE r.status = 'Pending' AND r.employee_id <> ? AND $where ORDER BY r.created_at", [$employeeId, ...$params]);
    }

    /**
     * @param array<string, string|null> $me
     * @return array{0: string, 1: string}
     */
    public function submit(array $me, string $field, string $value, string $reason): array
    {
        if (empty($me['employee_id'])) {
            return ['danger', 'Your account is not linked to an employee record. Ask HR to link it.'];
        }
        $value = trim($value);
        if ($error = self::error($field, $value)) {
            return ['danger', $error];
        }
        if (Db::val("SELECT 1 FROM ess_change_requests WHERE employee_id = ? AND field_name = ? AND status = 'Pending'", [$me['employee_id'], $field])) {
            return ['warning', 'You already have a pending request for this detail.'];
        }
        $old = Db::val('SELECT '.$field.' FROM employees WHERE employee_id = ?', [$me['employee_id']]);
        if ((string) $old === $value) {
            return ['info', 'That is already the value on your record.'];
        }

        $id = (string) Str::uuid();
        Db::exec('INSERT INTO ess_change_requests (request_id, employee_id, field_name, old_value, new_value, reason) VALUES (?, ?, ?, ?, ?, ?)',
            [$id, $me['employee_id'], $field, $old, mb_substr($value, 0, 254), trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : null]);
        $this->notifier->permission('ess.request.approve', $me['department_id'] ?? null, 'ess_change_requests', $id,
            'Profile change request', $me['name'].' wants to update their '.strtolower(self::label($field)).'.');

        return ['success', 'Request sent for approval.'];
    }

    /**
     * @param array<string, string|null> $me
     * @param array<string, mixed> $request
     */
    public function decide(array $request, bool $approve, array $me): void
    {
        if ($request['employee_id'] === $me['employee_id']) {
            throw new RuleViolation(__('You cannot approve your own request.'));
        }
        if (! isset(self::FIELDS[$request['field_name']])) {
            throw new RuleViolation(__('This profile detail can no longer be changed.'));
        }
        LaravelDB::transaction(function () use ($request, $approve, $me): void {
            if ($approve) {
                Db::exec('UPDATE employees SET '.$request['field_name'].' = ? WHERE employee_id = ?', [$request['new_value'], $request['employee_id']]);
                if ($request['field_name'] === 'phone') {
                    Db::exec("UPDATE user_profiles p JOIN employees e ON e.user_id = p.user_id
                        SET p.phone = e.phone WHERE e.employee_id = ? AND e.phone IS NOT NULL AND e.phone <> ''", [$request['employee_id']]);
                }
            }
            Db::exec('UPDATE ess_change_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE request_id = ?',
                [$approve ? 'Approved' : 'Rejected', $me['user_id'], $request['request_id']]);
        });
        if ($request['user_id']) {
            $this->notifier->user('employee', $request['user_id'], null, 'ess_change_requests', $request['request_id'],
                'Profile change '.($approve ? 'approved' : 'rejected'),
                self::label($request['field_name']).' change was '.($approve ? 'approved' : 'rejected').'.');
        }
    }
}
