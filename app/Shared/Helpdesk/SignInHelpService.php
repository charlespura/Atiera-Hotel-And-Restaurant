<?php

namespace App\Shared\Helpdesk;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Str;

/**
 * Help requests from the sign-in page. The sender is not signed in, so nothing they type is matched to an account
 * while they wait (the reply would tell a stranger which accounts exist). The list helpdesk admins open shows the
 * match (SignInIdentityCheck), and they check who it is before changing anything.
 */
final class SignInHelpService
{
    /** Stored key => what the sender and IT read. */
    public const ISSUES = [
        'password' => 'I cannot sign in with my password',
        'code' => 'I cannot get or use a verification code',
        'locked' => 'My account is locked or turned off',
        'other' => 'Something else',
    ];

    public function __construct(
        private Access $access,
        private Notifier $notifier,
        private AuditTrail $audit,
        private SignInIdentityCheck $identity,
    ) {}

    /**
     * Saves a request and tells the helpdesk admins.
     *
     * @param  array<string, mixed>  $input
     * @return string the reference number to give the sender
     */
    public function submit(array $input, ?string $ip): string
    {
        $in = static fn (string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        [$name, $contact, $issue, $message] = [$in('name'), $in('contact'), $in('issue'), $in('message')];
        if ($name === '' || mb_strlen($name) > 120) {
            throw new RuleViolation(__('Enter your name (up to 120 characters).'));
        }
        if ($contact === '' || mb_strlen($contact) > 190) {
            throw new RuleViolation(__('Enter a work email or phone number where IT can reach you.'));
        }
        if (! isset(self::ISSUES[$issue])) {
            throw new RuleViolation(__('Choose what the problem is.'));
        }
        if (mb_strlen($message) > 1000) {
            throw new RuleViolation(__('Keep the details to 1,000 characters or fewer.'));
        }

        $id = (string) Str::uuid();
        $number = self::number();
        Db::exec('INSERT INTO sign_in_help_requests (request_id, request_no, name, contact, issue, message, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $number, $name, $contact, $issue, $message ?: null, $ip, now()->format('Y-m-d H:i:s')]);
        $this->audit->log('helpdesk.sign_in_help.create', ['request_no' => $number, 'issue' => $issue]);
        // Notifications also go out by email and Discord, so they carry nothing the sender typed.
        $this->notifier->permission('helpdesk.admin', null, 'sign_in_help', $id, 'Sign-in help request: '.$number, self::ISSUES[$issue]);

        return $number;
    }

    public static function number(): string
    {
        return 'SH-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
    }

    /** @return list<array<string, mixed>> open requests first, oldest waiting at the top, with the identity checks */
    public function all(User $user): array
    {
        $this->assertAdmin($user);

        return $this->identity->annotate(Db::all("SELECT r.request_id, r.request_no, r.name, r.contact, r.issue, r.message, r.ip_address, r.status, r.resolution_note, r.created_at, r.resolved_at,
                               u.username AS resolved_by_name
                          FROM sign_in_help_requests r LEFT JOIN users u ON u.user_id = r.resolved_by
                         ORDER BY CASE r.status WHEN 'Open' THEN 0 ELSE 1 END, CASE WHEN r.status = 'Open' THEN r.created_at END, r.resolved_at DESC
                         LIMIT 300"));
    }

    public function resolve(User $user, string $id, string $note): void
    {
        $this->assertAdmin($user);
        $note = trim($note);
        if ($note === '' || mb_strlen($note) > 500) {
            throw new RuleViolation(__('Say what was done, in up to 500 characters.'));
        }
        if (! Db::exec("UPDATE sign_in_help_requests SET status = 'Resolved', resolution_note = ?, resolved_by = ?, resolved_at = ? WHERE request_id = ? AND status = 'Open'",
            [$note, (string) $user->user_id, now()->format('Y-m-d H:i:s'), $id])) {
            throw new RuleViolation(__('This request is already resolved or no longer exists.'));
        }
        $this->audit->log('helpdesk.sign_in_help.resolve', ['request_id' => $id]);
    }

    private function assertAdmin(User $user): void
    {
        abort_unless($this->access->can($user, 'helpdesk.admin'), 403);
    }
}
