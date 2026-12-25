<?php

namespace App\Shared\Helpdesk;

use App\Support\Db;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * What IT sees beside each sign-in help request: whose records the name and contact match, the state of that
 * account, and reasons to be careful. It runs only when a helpdesk admin opens the list, never when the form is
 * sent, so the sender's reply and its timing never depend on what they typed.
 */
final class SignInIdentityCheck
{
    /** Requests from one IP within a day (either side) that mark it as suspicious. */
    public const SAME_IP = 3;

    /** Days (either side) in which one email or phone sent from two IPs is marked as suspicious. */
    public const SAME_CONTACT_DAYS = 7;

    /**
     * Adds identity (match badge), account (state badges) and flags (reasons to be careful) to each request.
     *
     * @param  list<array<string, mixed>>  $requests  rows with name, contact, ip_address and created_at
     * @return list<array<string, mixed>>
     */
    public function annotate(array $requests, ?CarbonImmutable $now = null): array
    {
        if ($requests === []) {
            return [];
        }
        $now ??= CarbonImmutable::now();
        $people = $this->people();
        $locks = $this->locks($now);
        $nearby = $this->nearby($requests);

        foreach ($requests as &$request) {
            $contact = self::contactKey((string) $request['contact']);
            [$identity, $person, $nameDiffers] = $this->match($people, (string) $request['name'], $contact);
            $request['identity'] = $identity;
            $request['account'] = $person ? self::account($person, $locks[$person['user_id'] ?? ''] ?? null, $now) : [];
            $request['flags'] = self::flags($request, $contact, $nearby, $nameDiffers);
        }

        return $requests;
    }

    /** "e:ana@x.com" for an email, "p:" and the last 10 digits for a phone, or null when it is neither. */
    public static function contactKey(string $contact): ?string
    {
        $contact = trim($contact);
        if (str_contains($contact, '@')) {
            return 'e:'.mb_strtolower($contact);
        }
        $digits = preg_replace('/\D+/', '', $contact) ?? '';

        return strlen($digits) >= 7 ? 'p:'.substr($digits, -10) : null;
    }

    /** @return list<string> lower-case ASCII words, so "Dela Cruz", "dela-cruz" and "DELA CRUZ" read the same */
    public static function words(?string $text): array
    {
        $plain = preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower(Str::ascii((string) $text))) ?? '';

        return array_values(array_filter(explode(' ', $plain), static fn (string $word): bool => $word !== ''));
    }

    /**
     * The typed name holds the record's whole last name and its first name (first word) or preferred name.
     *
     * @param array<string, mixed> $person
     */
    public static function nameFits(array $person, string $typed): bool
    {
        $words = self::words($typed);
        $last = self::words($person['last_name'] ?? null);
        if ($last === [] || array_diff($last, $words) !== []) {
            return false;
        }
        $first = self::words($person['first_name'] ?? null);
        $preferred = self::words($person['preferred_name'] ?? null);

        return ($first !== [] && in_array($first[0], $words, true))
            || ($preferred !== [] && array_diff($preferred, $words) === []);
    }

    /**
     * @param  list<array<string, mixed>>  $people
     * @return array{0: array{tone: string, label: string}, 1: array<string, mixed>|null, 2: bool}
     */
    private function match(array $people, string $name, ?string $contact): array
    {
        $byContact = $contact === null ? [] : array_values(array_filter($people, static fn (array $p): bool => in_array($contact, $p['contacts'], true)));
        foreach ($byContact as $person) {
            if (self::nameFits($person, $name)) {
                return [['tone' => 'success', 'label' => 'Matches '.self::who($person)], $person, false];
            }
        }
        if ($byContact !== []) {
            $what = str_starts_with((string) $contact, 'e:') ? 'Email' : 'Phone';

            return [['tone' => 'danger', 'label' => $what.' is '.self::fullName($byContact[0])."'s, but the name is different"], $byContact[0], true];
        }
        $byName = array_values(array_filter($people, static fn (array $p): bool => self::nameFits($p, $name)));
        if (count($byName) === 1) {
            return [['tone' => 'warning', 'label' => 'Name matches '.self::who($byName[0]).', contact not on file'], $byName[0], false];
        }
        if ($byName !== []) {
            return [['tone' => 'warning', 'label' => 'Name matches '.count($byName).' people, contact not on file'], null, false];
        }

        return [['tone' => 'neutral', 'label' => 'No match'], null, false];
    }

    /**
     * @param array<string, mixed> $person
     * @return list<array{tone: string, label: string}>
     */
    private static function account(array $person, ?string $lockedUntil, CarbonImmutable $now): array
    {
        $badges = [];
        if ($person['user_id'] === null) {
            return [['tone' => 'purple', 'label' => 'No sign-in account']];
        }
        if (! (int) $person['is_active']) {
            $badges[] = ['tone' => 'danger', 'label' => 'Disabled'];
        }
        if ($lockedUntil !== null) {
            $until = CarbonImmutable::parse($lockedUntil);
            $badges[] = ['tone' => 'warning', 'label' => 'Locked until '.$until->format($until->isSameDay($now) ? 'g:i A' : 'M j, g:i A')];
        }
        $status = (string) ($person['employee_status'] ?? '');
        if ($status !== '' && $status !== 'Active') {
            $badges[] = ['tone' => in_array($status, ['Suspended', 'Terminated'], true) ? 'danger' : 'info', 'label' => $status.' in HR'];
        }
        $badges[] = ['tone' => 'neutral', 'label' => $person['last_login']
            ? 'Last sign-in '.CarbonImmutable::parse((string) $person['last_login'])->format('M j, Y g:i A')
            : 'Never signed in'];

        return $badges;
    }

    /**
     * @param  array<string, mixed>  $request
     * @param  list<array{id: string, ip: string|null, contact: string|null, at: int}>  $nearby
     * @return list<string>
     */
    private static function flags(array $request, ?string $contact, array $nearby, bool $nameDiffers): array
    {
        $flags = [];
        $ip = $request['ip_address'] ?? null;
        $at = strtotime((string) $request['created_at']);
        if ($ip) {
            $sameIp = count(array_filter($nearby, static fn (array $r): bool => $r['ip'] === $ip && abs($r['at'] - $at) <= 86400));
            if ($sameIp >= self::SAME_IP) {
                $flags[] = "IP $ip sent $sameIp requests within a day of this one";
            }
        }
        if ($nameDiffers) {
            $flags[] = 'The '.(str_starts_with((string) $contact, 'e:') ? 'email' : 'phone').' is on file for someone with another name';
        }
        if ($contact !== null) {
            $ips = array_unique(array_filter(array_map(
                static fn (array $r): ?string => $r['contact'] === $contact && abs($r['at'] - $at) <= self::SAME_CONTACT_DAYS * 86400 ? $r['ip'] : null,
                $nearby,
            )));
            if (count($ips) >= 2) {
                $flags[] = 'This '.(str_starts_with($contact, 'e:') ? 'email' : 'phone').' was sent from '.count($ips).' IPs within '.self::SAME_CONTACT_DAYS.' days ('.implode(', ', $ips).')';
            }
        }

        return $flags;
    }

    /**
     * Every employee and every account without an employee record, with the emails and phones on file.
     *
     * @return list<array<string, mixed>>
     */
    private function people(): array
    {
        $employees = Db::all('SELECT e.user_id, e.first_name, e.last_name, e.preferred_name, e.personal_email, e.phone,
                                     u.email, u.is_active, u.last_login, p.phone AS profile_phone,
                                     COALESCE(d.code, d.name) AS department, s.name AS employee_status
                                FROM employees e
                                LEFT JOIN users u ON u.user_id = e.user_id
                                LEFT JOIN user_profiles p ON p.user_id = e.user_id
                                LEFT JOIN departments d ON d.department_id = e.department_id
                                LEFT JOIN employee_statuses s ON s.status_id = e.status');
        $accounts = Db::all('SELECT u.user_id, p.first_name, p.last_name, NULL AS preferred_name, NULL AS personal_email, NULL AS phone,
                                    u.email, u.is_active, u.last_login, p.phone AS profile_phone, NULL AS department, NULL AS employee_status
                               FROM users u
                               LEFT JOIN user_profiles p ON p.user_id = u.user_id
                              WHERE NOT EXISTS (SELECT 1 FROM employees e WHERE e.user_id = u.user_id)');
        $people = [];
        foreach ([...$employees, ...$accounts] as $person) {
            $keys = array_map(self::contactKey(...), array_filter([$person['email'], $person['personal_email'], $person['phone'], $person['profile_phone']], 'is_string'));
            $person['contacts'] = array_values(array_unique(array_filter($keys)));
            $people[] = $person;
        }

        return $people;
    }

    /** @return array<string, string> user_id => when the account lock ends, for locks still running */
    private function locks(CarbonImmutable $now): array
    {
        $rows = Db::all("SELECT user_id, MAX(lock_expires_at) AS until FROM login_attempts
                          WHERE user_id IS NOT NULL AND lock_scope = 'account' AND lock_expires_at > ? GROUP BY user_id", [$now->format('Y-m-d H:i:s')]);

        return array_column($rows, 'until', 'user_id');
    }

    /**
     * Requests sent around the listed ones, to count repeats by IP and by contact.
     *
     * @param  list<array<string, mixed>>  $requests
     * @return list<array{id: string, ip: string|null, contact: string|null, at: int}>
     */
    private function nearby(array $requests): array
    {
        if ($requests === []) {
            return [];
        }
        $times = array_map(static fn (array $r): int => (int) strtotime((string) $r['created_at']), $requests);
        $window = self::SAME_CONTACT_DAYS * 86400;
        $rows = Db::all('SELECT request_id, ip_address, contact, created_at FROM sign_in_help_requests WHERE created_at BETWEEN ? AND ?',
            [date('Y-m-d H:i:s', min($times) - $window), date('Y-m-d H:i:s', max($times) + $window)]);

        return array_map(static fn (array $r): array => [
            'id' => (string) $r['request_id'],
            'ip' => $r['ip_address'] ?: null,
            'contact' => self::contactKey((string) $r['contact']),
            'at' => (int) strtotime((string) $r['created_at']),
        ], $rows);
    }

    /** @param array<string, mixed> $person */
    private static function fullName(array $person): string
    {
        $name = trim(($person['first_name'] ?? '').' '.($person['last_name'] ?? ''));

        return $name !== '' ? $name : (string) ($person['email'] ?? 'an account');
    }

    /** @param array<string, mixed> $person */
    private static function who(array $person): string
    {
        return self::fullName($person).($person['department'] ? ', '.$person['department'] : '');
    }
}
