<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use Illuminate\Support\Str;

/**
 * Using points on a stay or a restaurant bill. The member gets a one-time code by email and reads it to the staff, so
 * nobody can use a guest's points without the guest. The front desk and the POS share these rules; each puts the
 * amount on its own bill inside its own transaction.
 */
final class LoyaltyCodes
{
    private const MINUTES = 10;

    private const TRIES = 5;

    private const PER_HOUR = 5;

    /** loyalty_points.source of every Used and Returned row; its source_id is the code. */
    private const SOURCE = 'loyalty_codes';

    public function __construct(
        private LoyaltyPoints $points,
        private LoyaltyRules $rules,
        private LoyaltyMembers $members,
        private LoyaltyMail $mail,
        private AuditTrail $audit,
    ) {}

    /**
     * How many points this member can use on this bill now.
     *
     * @param  array<string, mixed>  $member
     * @param  float  $bill  the bill before points: the part of it that points may pay is a rule
     * @param  float  $left  what is still to be paid
     * @param  float  $already  pesos points already took off this bill
     * @return array{min: int, max: int} max is 0 when no points can be used
     */
    public function usable(array $member, float $bill, float $left, float $already): array
    {
        $min = (int) $this->rules->get('loyalty_min_redeem');
        if (! $this->rules->enabled() || $member['status'] !== 'Active') {
            return ['min' => $min, 'max' => 0];
        }
        $pesos = min($bill * $this->rules->get('loyalty_max_bill_percent') / 100 - $already, $left);
        $max = min($this->points->balance((string) $member['member_id']), (int) floor(round($pesos / $this->rules->get('loyalty_point_value'), 6)));

        return ['min' => $min, 'max' => $max >= $min ? $max : 0];
    }

    /** @return array{points: int, worth: float, expires_at: string}|null the code sent for this bill that still works */
    public function pending(string $source, string $sourceId): ?array
    {
        $code = $this->latest($source, $sourceId);

        return $code === null ? null : ['points' => (int) $code['points'], 'worth' => $this->rules->worth((int) $code['points']), 'expires_at' => (string) $code['expires_at']];
    }

    /**
     * Email a code for this many points on this bill. A new code cancels the one before it.
     *
     * @param  array<string, mixed>  $member
     * @param  array{min: int, max: int}  $usable
     * @param  string  $label  the bill as the guest reads it, e.g. "bill ORD-2026-0001"
     * @return ?string the code itself, only in local development where no email is sent
     */
    public function send(array $member, string $source, string $sourceId, string $label, int $points, array $usable, string $userId): ?string
    {
        $this->members->refuseOwn($member, $userId);
        $this->refuseTooMany($points, $usable);
        $now = now();
        $sent = (int) Db::val('SELECT COUNT(*) FROM loyalty_codes WHERE member_id = ? AND created_at > ?', [$member['member_id'], $now->copy()->subHour()->format('Y-m-d H:i:s')]);
        if ($sent >= self::PER_HOUR) {
            throw new RuleViolation(__('Too many codes were sent to this member. Try again in an hour.'));
        }
        $codeId = (string) Str::uuid();
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Db::tx(function () use ($member, $source, $sourceId, $points, $userId, $now, $codeId, $code): void {
            $this->cancelPending($source, $sourceId);
            Db::exec(
                'INSERT INTO loyalty_codes (code_id, member_id, source, source_id, points, code_hash, expires_at, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$codeId, $member['member_id'], $source, $sourceId, $points, self::hash($codeId, $code), $now->copy()->addMinutes(self::MINUTES)->format('Y-m-d H:i:s'), $userId, $now->format('Y-m-d H:i:s')],
            );
        });
        $sent = $this->mail->send((string) $member['email'], 'Your ATIERA code: '.$code, [
            'Your code is '.$code.'. Tell it to our staff to use '.number_format($points).' points and take '.Format::money($this->rules->worth($points)).' off your '.$label.'.',
            'The code works once, for the next '.self::MINUTES.' minutes. If you are not at ATIERA right now, do not share it and tell the front desk.',
        ]);
        if (! $sent) {
            $this->cancelPending($source, $sourceId);
            throw new RuleViolation(__('The code could not be emailed. Try again in a moment.'));
        }
        $this->audit->log('core1.loyalty.code', ['member_no' => $member['member_no'], 'points' => $points, 'for' => $label]);

        return app()->isLocal() ? $code : null;
    }

    /**
     * Check the code the guest read out. The try is counted before the code is compared, and outside the transaction
     * that uses the points, so wrong codes are always counted and two tries at once cannot both be free.
     *
     * @return array<string, mixed> the code's row
     */
    public function check(string $source, string $sourceId, string $code): array
    {
        $row = $this->latest($source, $sourceId);
        if ($row === null || Db::exec(
            'UPDATE loyalty_codes SET attempts = attempts + 1 WHERE code_id = ? AND attempts < ? AND used_at IS NULL AND expires_at > ?',
            [$row['code_id'], self::TRIES, now()->format('Y-m-d H:i:s')],
        ) !== 1) {
            throw new RuleViolation(__('That code no longer works. Send the guest a new one.'));
        }
        if (! hash_equals((string) $row['code_hash'], self::hash((string) $row['code_id'], trim($code)))) {
            throw new RuleViolation(__('The code is not correct. Ask the guest to read it again.'));
        }

        return $row;
    }

    /**
     * Use the points of a checked code, inside the bill's Db::tx() with the bill already locked.
     *
     * @param  array<string, mixed>  $member  the member on the bill now
     * @param  array<string, mixed>  $code  from check()
     * @param  array{min: int, max: int}  $usable  worked out from the locked bill
     * @return float the pesos to take off the bill
     */
    public function spend(array $member, array $code, array $usable, string $description, string $userId): float
    {
        if ($member['member_id'] !== $code['member_id']) {
            throw new RuleViolation(__('That code no longer works. Send the guest a new one.'));
        }
        $this->members->refuseOwn($member, $userId);
        $points = (int) $code['points'];
        $this->refuseTooMany($points, $usable);
        if (Db::exec('UPDATE loyalty_codes SET used_at = ? WHERE code_id = ? AND used_at IS NULL', [now()->format('Y-m-d H:i:s'), $code['code_id']]) !== 1) {
            throw new RuleViolation(__('That code no longer works. Send the guest a new one.'));
        }
        $pesos = $this->rules->worth($points);
        $this->points->add($member, 'Used', -$points, $pesos, self::SOURCE, (string) $code['code_id'], $description, $userId);

        return $pesos;
    }

    /**
     * Points used on this bill and not given back.
     *
     * @return array<int, array{code_id: string, member_id: string, points: int, amount: float}>
     */
    public function inUse(string $source, string $sourceId): array
    {
        return array_map(static fn (array $row): array => [
            'code_id' => (string) $row['code_id'], 'member_id' => (string) $row['member_id'], 'points' => (int) $row['points'], 'amount' => (float) $row['amount'],
        ], Db::all(
            "SELECT c.code_id, p.member_id, -p.points AS points, p.amount
               FROM loyalty_codes c JOIN loyalty_points p ON p.kind = 'Used' AND p.source = ? AND p.source_id = c.code_id
              WHERE c.source = ? AND c.source_id = ?
                AND NOT EXISTS (SELECT 1 FROM loyalty_points r WHERE r.kind = 'Returned' AND r.source = p.source AND r.source_id = p.source_id)
              ORDER BY p.entry_id",
            [self::SOURCE, $source, $sourceId],
        ));
    }

    /** @return array{points: int, amount: float} the points on this bill now, and what they take off */
    public function onBill(string $source, string $sourceId): array
    {
        $used = $this->inUse($source, $sourceId);

        return ['points' => array_sum(array_column($used, 'points')), 'amount' => round(array_sum(array_column($used, 'amount')), 2)];
    }

    /**
     * Give back every point used on this bill, inside the bill's Db::tx() with the bill already locked.
     *
     * @return array<int, array{code_id: string, member_id: string, points: int, amount: float}> what was given back
     */
    public function giveBack(string $source, string $sourceId, string $description, string $userId): array
    {
        $used = $this->inUse($source, $sourceId);
        foreach ($used as $row) {
            $member = $this->points->member($row['member_id']) ?? throw new RuleViolation(__('Loyalty member not found.'));
            $this->points->add($member, 'Returned', $row['points'], $row['amount'], self::SOURCE, $row['code_id'], $description, $userId);
        }

        return $used;
    }

    /** Remove codes that were never used and are a month old. Used codes stay: giving points back needs them. */
    public function forgetOld(): int
    {
        return Db::exec('DELETE FROM loyalty_codes WHERE used_at IS NULL AND created_at < ?', [now()->subDays(30)->format('Y-m-d H:i:s')]);
    }

    /** @param array{min: int, max: int} $usable */
    private function refuseTooMany(int $points, array $usable): void
    {
        if ($usable['max'] === 0) {
            throw new RuleViolation(__('No points can be used on this bill now.'));
        }
        if ($points < $usable['min'] || $points > $usable['max']) {
            throw new RuleViolation(__('Between :min and :max points can be used on this bill now.', ['min' => number_format($usable['min']), 'max' => number_format($usable['max'])]));
        }
    }

    /** @return array<string, mixed>|null the newest code for this bill, while it still works */
    private function latest(string $source, string $sourceId): ?array
    {
        return Db::one(
            'SELECT * FROM loyalty_codes WHERE source = ? AND source_id = ? AND used_at IS NULL AND attempts < ? AND expires_at > ? ORDER BY created_at DESC, expires_at DESC LIMIT 1',
            [$source, $sourceId, self::TRIES, now()->format('Y-m-d H:i:s')],
        );
    }

    private function cancelPending(string $source, string $sourceId): void
    {
        $now = now()->format('Y-m-d H:i:s');
        Db::exec('UPDATE loyalty_codes SET expires_at = ? WHERE source = ? AND source_id = ? AND used_at IS NULL AND expires_at > ?', [$now, $source, $sourceId, $now]);
    }

    private static function hash(string $codeId, string $code): string
    {
        return hash_hmac('sha256', $codeId.'|'.$code, (string) config('app.key'));
    }
}
