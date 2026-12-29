<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\ListPage;
use App\Support\ManagerOverride;
use Illuminate\Support\Str;

/**
 * Loyalty members: enrolling guests, finding a member, their points history, and changes a manager approves.
 *
 * @phpstan-import-type Listed from ListPage
 */
final class LoyaltyMembers
{
    /** The member with the guest's name and the balance, for lists and single records. */
    private const COLUMNS = "m.*, g.first_name, g.last_name, g.phone, CONCAT(g.first_name, ' ', g.last_name) AS guest_name,
            (SELECT COALESCE(SUM(p.points), 0) FROM loyalty_points p WHERE p.member_id = m.member_id) AS balance";

    private const FROM = 'loyalty_members m JOIN hotel_guests g ON g.guest_id = m.guest_id';

    private const SELECT = 'SELECT '.self::COLUMNS.' FROM '.self::FROM;

    /** A phone number without spaces and signs, so 0917 123 4567 and +639171234567 are found by the same last digits. */
    private const PHONE = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(g.phone, ' ', ''), '-', ''), '(', ''), ')', ''), '.', '')";

    public function __construct(
        private LoyaltyPoints $points,
        private LoyaltyRules $rules,
        private LoyaltyMail $mail,
        private HotelOperations $hotel,
        private BudgetGuard $numbers,
        private ManagerOverride $overrides,
        private AuditTrail $audit,
    ) {}

    /** @return Listed one page of the members, the latest activity first */
    public function listing(ListPage $list): array
    {
        $members = $list->read(self::COLUMNS, self::FROM, '1 = 1', [], 'm.last_activity_at DESC, m.member_no DESC',
            ['m.member_no', 'm.email', "CONCAT(g.first_name, ' ', g.last_name)", 'g.phone', 'm.status']);
        $ids = array_column($members['rows'], 'member_id');
        $spent = $ids === [] ? [] : array_column(Db::all("SELECT member_id, SUM(amount) AS spent FROM loyalty_points WHERE kind = 'Earned' AND created_at >= ? AND member_id IN (".implode(', ', array_fill(0, count($ids), '?')).') GROUP BY member_id',
            [now()->subMonths(12)->format('Y-m-d H:i:s'), ...$ids]), 'spent', 'member_id');
        $members['rows'] = array_map(fn (array $row): array => [
            'member_id' => $row['member_id'], 'member_no' => $row['member_no'], 'guest_name' => $row['guest_name'], 'email' => $row['email'],
            'phone' => $row['phone'], 'status' => $row['status'], 'balance' => (int) $row['balance'], 'level' => $this->rules->level((float) ($spent[$row['member_id']] ?? 0)),
            'last_activity_at' => $row['last_activity_at'],
        ], $members['rows']);

        return $members;
    }

    /** @return array{members: int, active: int, owed: int} */
    public function counts(): array
    {
        $row = Db::one("SELECT COUNT(*) AS members, COALESCE(SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END), 0) AS active FROM loyalty_members") ?? [];

        return ['members' => (int) ($row['members'] ?? 0), 'active' => (int) ($row['active'] ?? 0), 'owed' => (int) Db::val('SELECT COALESCE(SUM(points), 0) FROM loyalty_points')];
    }

    /** @return array<string, mixed>|null */
    public function find(string $memberId): ?array
    {
        return Db::one(self::SELECT.' WHERE m.member_id = ?', [$memberId]);
    }

    /** @return array<string, mixed>|null */
    public function ofGuest(string $guestId): ?array
    {
        return Db::one(self::SELECT.' WHERE m.guest_id = ?', [$guestId]);
    }

    /** @return array<string, mixed>|null the membership with this email, such as a website account's verified email */
    public function ofEmail(string $email): ?array
    {
        return Db::one(self::SELECT.' WHERE m.email = ?', [mb_strtolower(trim($email))]);
    }

    /** @return array<string, mixed> */
    public function need(string $memberId): array
    {
        return $this->find($memberId) ?? throw new RuleViolation(__('Loyalty member not found.'));
    }

    /**
     * What the staff pages show about a member: number, level, points and what they are worth.
     *
     * @param  array<string, mixed>  $member
     * @return array<string, mixed>
     */
    public function card(array $member): array
    {
        $id = (string) $member['member_id'];
        $balance = isset($member['balance']) ? (int) $member['balance'] : $this->points->balance($id);
        $spent = $this->points->spent($id);

        return [
            'member_id' => $id, 'member_no' => $member['member_no'], 'guest_id' => $member['guest_id'],
            'guest_name' => $member['guest_name'] ?? (string) Db::val("SELECT CONCAT(first_name, ' ', last_name) FROM hotel_guests WHERE guest_id = ?", [$member['guest_id']]),
            'status' => $member['status'], 'level' => $this->rules->level($spent), 'spent' => $spent,
            'balance' => $balance, 'worth' => $this->rules->worth($balance), 'masked_email' => self::maskEmail((string) $member['email']),
        ];
    }

    /** @return array<int, array<string, mixed>> newest first */
    public function history(string $memberId, int $limit = 300): array
    {
        return Db::all(
            "SELECT p.entry_id, p.kind, p.points, p.amount, p.description, p.created_at,
                    COALESCE(CONCAT(re.first_name, ' ', re.last_name), ru.username) AS requested_by,
                    COALESCE(CONCAT(ae.first_name, ' ', ae.last_name), au.username) AS approved_by
               FROM loyalty_points p
               LEFT JOIN users ru ON ru.user_id = p.requested_by LEFT JOIN employees re ON re.user_id = p.requested_by
               LEFT JOIN users au ON au.user_id = p.approved_by LEFT JOIN employees ae ON ae.user_id = p.approved_by
              WHERE p.member_id = ? ORDER BY p.entry_id DESC LIMIT ".max(1, $limit),
            [$memberId],
        );
    }

    /**
     * The one member with this exact member number, email or phone. The restaurant uses it, so it never lists guests.
     *
     * @return array<string, mixed>
     */
    public function lookup(string $value): array
    {
        $value = trim($value);
        $digits = substr((string) preg_replace('/\D/', '', $value), -10);
        $found = match (true) {
            $value === '' => [],
            str_contains($value, '@') => Db::all(self::SELECT.' WHERE m.email = ?', [mb_strtolower($value)]),
            (bool) preg_match('/^LM-/i', $value) => Db::all(self::SELECT.' WHERE m.member_no = ?', [mb_strtoupper($value)]),
            strlen($digits) >= 7 => Db::all(self::SELECT.' WHERE '.self::PHONE.' LIKE ? LIMIT 2', ['%'.$digits]),
            default => [],
        };
        if ($found === []) {
            throw new RuleViolation(__('No loyalty member has that member number, email or phone.'));
        }
        if (count($found) > 1) {
            throw new RuleViolation(__('More than one member uses that phone. Ask for the member number or email.'));
        }

        return $found[0];
    }

    /** @return array<int, array<string, mixed>> guests who can be enrolled (not members yet), for the Enroll tab's search */
    public function guestsToEnroll(string $search): array
    {
        return mb_strlen($search) < 2 ? [] : Db::all(
            'SELECT g.guest_id, g.first_name, g.last_name, g.email, g.phone FROM hotel_guests g
              WHERE (g.first_name LIKE ? OR g.last_name LIKE ? OR g.email LIKE ? OR g.phone LIKE ?) AND g.blacklisted = 0
                AND NOT EXISTS (SELECT 1 FROM loyalty_members m WHERE m.guest_id = g.guest_id)
              ORDER BY g.last_name, g.first_name LIMIT 20',
            array_fill(0, 4, "%$search%"),
        );
    }

    /**
     * Make a guest a member. With a guest_id the profile's own email is used when it has one; without it the guest is
     * found by email or made new.
     *
     * @param  array<string, mixed>  $data  guest_id, first_name, last_name, email, phone, birth_month, birth_day
     * @param  ?string  $userId  the staff member, or null when the guest joins on the website
     * @return array<string, mixed>
     */
    public function enroll(array $data, ?string $userId): array
    {
        if (! $this->rules->enabled()) {
            throw new RuleViolation(__('The loyalty program is paused.'));
        }
        $guest = ! empty($data['guest_id'])
            ? (Db::one('SELECT * FROM hotel_guests WHERE guest_id = ?', [$data['guest_id']]) ?? throw new RuleViolation(__('Guest not found.')))
            : null;
        $first = trim((string) ($guest['first_name'] ?? $data['first_name'] ?? ''));
        $last = trim((string) ($guest['last_name'] ?? $data['last_name'] ?? ''));
        $email = mb_strtolower(trim((string) (($guest['email'] ?? '') ?: ($data['email'] ?? ''))));
        $phone = trim((string) ($data['phone'] ?? ''));
        if ($first === '' || $last === '') {
            throw new RuleViolation(__('Enter the first and last name.'));
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 128) {
            throw new RuleViolation(__('Enter a valid email address. The code for using points is sent to it.'));
        }
        if ($userId !== null && $this->isStaffEmail($email, $userId)) {
            throw new RuleViolation(__('You cannot enroll yourself. Ask another staff member.'));
        }
        [$month, $day] = self::birthday($data['birth_month'] ?? null, $data['birth_day'] ?? null);

        $memberId = Db::tx(function () use ($guest, $first, $last, $email, $phone, $month, $day, $userId): string {
            if ($no = Db::val('SELECT member_no FROM loyalty_members WHERE email = ?', [$email])) {
                throw new RuleViolation(__('That email is already a member: :no.', ['no' => $no]));
            }
            $guestId = $guest['guest_id'] ?? $this->hotel->upsertGuest($first, $last, $email, $phone ?: null);
            $profile = Db::one('SELECT email, blacklisted FROM hotel_guests WHERE guest_id = ?', [$guestId]) ?? [];
            if (! empty($profile['blacklisted'])) {
                throw new RuleViolation(__('This guest is on the blacklist. A manager must clear the guest profile first.'));
            }
            if ($no = Db::val('SELECT member_no FROM loyalty_members WHERE guest_id = ?', [$guestId])) {
                throw new RuleViolation(__('This guest is already a member: :no.', ['no' => $no]));
            }
            if (empty($profile['email'])) {
                Db::exec('UPDATE hotel_guests SET email = ? WHERE guest_id = ?', [$email, $guestId]);
            }
            $memberId = (string) Str::uuid();
            $now = now()->format('Y-m-d H:i:s');
            Db::exec(
                'INSERT INTO loyalty_members (member_id, member_no, guest_id, email, birth_month, birth_day, join_source, joined_at, last_activity_at, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$memberId, $this->numbers->nextNumber('LM'), $guestId, $email, $month, $day, $userId === null ? 'Website' : 'Front desk', $now, $now, $userId],
            );

            return $memberId;
        });
        $member = $this->need($memberId);
        $this->audit->log('core1.loyalty.enroll', ['member_no' => $member['member_no'], 'guest_id' => $member['guest_id'], 'from' => $member['join_source']]);
        $this->mail->later(['email' => $email] + $member, 'Welcome to ATIERA Loyalty', [
            'Hi '.$member['first_name'].', you are now a loyalty member. Your member number is '.$member['member_no'].'.',
            'Give this number, your email or your phone at the restaurant, and use the same email when you book a room, so your points are counted.',
            'If you did not ask to join, reply to this email or tell the front desk.',
        ], 'The welcome email with the member number could not be sent to '.$member['guest_name'].' ('.$email.'). Please check the email address with the member.');

        return $member;
    }

    /**
     * Add or take away points by hand. Always two people: the staff member who asks and a different manager's PIN.
     *
     * @param  array{username?: string, pin?: string}  $managerAuth
     */
    public function adjust(string $memberId, int $points, string $reason, array $managerAuth, string $userId, string $formKey): void
    {
        $member = $this->need($memberId);
        $reason = mb_substr(trim($reason), 0, 200);
        if ($points === 0 || abs($points) > 100000 || $reason === '') {
            throw new RuleViolation(__('Enter the points to add or take away, and the reason.'));
        }
        $this->refuseOwn($member, $userId);
        $manager = $this->overrides->require('loyalty.manage', (string) ($managerAuth['username'] ?? ''), (string) ($managerAuth['pin'] ?? ''));
        $this->refuseOwn($member, $manager['user_id']);

        $added = Db::tx(fn (): bool => $this->points->add($member, 'Adjusted', $points, 0, 'manual', $formKey, $reason, $userId, $manager['user_id']));
        if ($added) {
            $this->audit->log('core1.loyalty.adjust', ['member_no' => $member['member_no'], 'points' => $points, 'reason' => $reason, 'approved_by' => $manager['username']]);
        }
    }

    /** Pause a member (no earning, no using points) or make them active again. */
    public function setPaused(string $memberId, bool $paused, string $note, string $userId): void
    {
        $member = $this->need($memberId);
        $note = mb_substr(trim($note), 0, 255);
        if ($paused && $note === '') {
            throw new RuleViolation(__('Write why the member is paused.'));
        }
        $this->refuseOwn($member, $userId);
        // An old expiry warning no longer counts: the guest could not use points while paused.
        Db::exec('UPDATE loyalty_members SET status = ?, status_note = ?, expiry_warned_at = NULL WHERE member_id = ?', [$paused ? 'Paused' : 'Active', $paused ? $note : null, $memberId]);
        $this->audit->log('core1.loyalty.status', ['member_no' => $member['member_no'], 'status' => $paused ? 'Paused' : 'Active', 'reason' => $note]);
    }

    public function setBirthday(string $memberId, mixed $month, mixed $day): void
    {
        $member = $this->need($memberId);
        [$month, $day] = self::birthday($month, $day);
        Db::exec('UPDATE loyalty_members SET birth_month = ?, birth_day = ? WHERE member_id = ?', [$month, $day, $memberId]);
        $this->audit->log('core1.loyalty.birthday', ['member_no' => $member['member_no']]);
    }

    /**
     * The code for using points goes to this email, so a change needs a different manager's PIN.
     *
     * @param  array{username?: string, pin?: string}  $managerAuth
     */
    public function changeEmail(string $memberId, string $email, array $managerAuth, string $userId): void
    {
        $member = $this->need($memberId);
        $email = mb_strtolower(trim($email));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 128) {
            throw new RuleViolation(__('Enter a valid email address.'));
        }
        if ($email === $member['email']) {
            return;
        }
        if ($no = Db::val('SELECT member_no FROM loyalty_members WHERE email = ?', [$email])) {
            throw new RuleViolation(__('That email is already a member: :no.', ['no' => $no]));
        }
        if ($this->isStaffEmail($email, $userId)) {
            throw new RuleViolation(__('Staff cannot change their own membership or points. Ask another staff member.'));
        }
        $manager = $this->overrides->require('loyalty.manage', (string) ($managerAuth['username'] ?? ''), (string) ($managerAuth['pin'] ?? ''));
        Db::exec('UPDATE loyalty_members SET email = ? WHERE member_id = ?', [$email, $memberId]);
        $this->audit->log('core1.loyalty.email', ['member_no' => $member['member_no'], 'approved_by' => $manager['username']],
            ['before' => ['email' => $member['email']], 'after' => ['email' => $email]]);
        $this->mail->later($member, 'Your ATIERA Loyalty email was changed', [
            'The email of your membership '.$member['member_no'].' was changed to '.self::maskEmail($email).'. If you did not ask for this, tell the front desk.',
        ], 'The email telling '.$member['guest_name'].' that the membership email was changed could not be sent to the old address, '.$member['email'].'. Please call the member to check that they asked for it.');
    }

    /**
     * Save the program's rules (CORE1 > Loyalty > Rules). They apply from the next bill; points already given stay.
     *
     * @param  array<string, mixed>  $input
     * @return bool false when nothing changed
     */
    public function saveRules(array $input): bool
    {
        $before = $this->rules->all();
        $values = ['loyalty_enabled' => (bool) ($input['loyalty_enabled'] ?? false) ? '1' : '0'];
        foreach (LoyaltyRules::FIELDS as $key => $rule) {
            $value = $input[$key] ?? null;
            if (! is_numeric($value) || $value < $rule['min'] || $value > $rule['max'] || ($rule['whole'] && (float) $value !== floor((float) $value))) {
                throw new RuleViolation(__('Check the rules: one of the numbers is missing or outside its limits.'));
            }
            $values[$key] = (string) ($rule['whole'] ? (int) $value : round((float) $value, 2));
        }
        if ((float) $values['loyalty_gold_spend'] <= (float) $values['loyalty_silver_spend']) {
            throw new RuleViolation(__('Gold must need more spending than Silver.'));
        }
        $this->rules->save($values);
        $after = $this->rules->all();
        if ($before === $after) {
            return false;
        }
        foreach (['loyalty_enabled', 'loyalty_expiry_months', 'loyalty_expiry_warning_days'] as $key) {
            if ($before[$key] !== $after[$key]) {
                Db::exec('UPDATE loyalty_members SET expiry_warned_at = NULL WHERE expiry_warned_at IS NOT NULL'); // everyone is warned again first
                break;
            }
        }
        $this->audit->log('core1.loyalty.rules', [], ['before' => $before, 'after' => $after]);

        return true;
    }

    /**
     * Staff may not handle their own membership.
     *
     * @param  array<string, mixed>  $member
     */
    public function refuseOwn(array $member, string $userId): void
    {
        if ($this->isStaffEmail((string) $member['email'], $userId)) {
            throw new RuleViolation(__('Staff cannot change their own membership or points. Ask another staff member.'));
        }
    }

    private function isStaffEmail(string $email, string $userId): bool
    {
        $row = Db::one('SELECT u.email, e.personal_email FROM users u LEFT JOIN employees e ON e.user_id = u.user_id WHERE u.user_id = ?', [$userId]) ?? [];

        return in_array(mb_strtolower($email), array_map(static fn ($own): string => mb_strtolower((string) $own), array_filter([$row['email'] ?? '', $row['personal_email'] ?? ''])), true);
    }

    /** @return array{0: ?int, 1: ?int} the month and day, or nothing when the birthday is left blank */
    public static function birthday(mixed $month, mixed $day): array
    {
        $month = (int) $month;
        $day = (int) $day;
        if ($month === 0 && $day === 0) {
            return [null, null];
        }
        if (! checkdate($month ?: 13, $day, 2024)) { // a leap year, so February 29 is accepted
            throw new RuleViolation(__('Choose the birthday month and day, or leave both blank.'));
        }

        return [$month, $day];
    }

    /** ju***@example.com: enough for the guest to recognize the address. */
    public static function maskEmail(string $email): string
    {
        [$name, $host] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, min(2, max(1, mb_strlen($name) - 1))).'***@'.$host;
    }
}
