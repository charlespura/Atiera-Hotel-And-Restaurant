<?php

namespace App\Core1\Hotel;

use App\Support\Db;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB as LaravelDB;

/**
 * Points expire when a member has not earned or used any for a while (Loyalty > Rules). The guest is always emailed
 * first and gets the full warning time, even when the job did not run for some days or a rule was made shorter.
 * A paused program or membership loses nothing. Run every morning by loyalty:daily.
 */
final class LoyaltyExpiry
{
    /** Active members who have points and were last active before a day, oldest first. */
    private const IDLE = "SELECT m.*, g.first_name FROM loyalty_members m JOIN hotel_guests g ON g.guest_id = m.guest_id
          WHERE m.status = 'Active' AND m.last_activity_at < ?
            AND (SELECT COALESCE(SUM(p.points), 0) FROM loyalty_points p WHERE p.member_id = m.member_id) > 0";

    public function __construct(private LoyaltyRules $rules, private LoyaltyPoints $points, private LoyaltyMail $mail) {}

    /**
     * The last day this member can use their points if they stay inactive, or null when the points do not expire now.
     *
     * @param  array<string, mixed>  $member
     */
    public function lastDay(array $member, int $balance): ?string
    {
        $months = $this->months();
        if ($months === 0 || $balance < 1 || $member['status'] !== 'Active') {
            return null;
        }
        $due = Carbon::parse($member['last_activity_at'])->startOfDay()->addMonthsNoOverflow($months);
        $warning = $this->warningDays();
        if ($warning > 0) {
            // Not warned yet: the warning time still has to start.
            $due = $due->max(Carbon::parse($member['expiry_warned_at'] ?? now())->startOfDay()->addDays($warning));
        }

        return $due->toDateString();
    }

    /**
     * Email members whose points expire soon.
     *
     * @return list<array{member_no: string, points: int, last_day: string, sent: bool}>
     */
    public function warn(bool $dryRun = false): array
    {
        $months = $this->months();
        $warning = $this->warningDays();
        if ($months === 0 || $warning === 0) {
            return [];
        }
        // Months differ in length, so the query looks a few days further and lastDay() decides.
        $rows = Db::all(self::IDLE.' AND m.expiry_warned_at IS NULL ORDER BY m.last_activity_at',
            [today()->addDays($warning + 4)->subMonthsNoOverflow($months)->toDateString()]);
        $told = [];
        foreach ($rows as $member) {
            $balance = $this->points->balance((string) $member['member_id']);
            $day = $this->lastDay($member, $balance);
            if ($day === null || $day > today()->addDays($warning)->toDateString()) {
                continue;
            }
            $until = Carbon::parse($day)->format('F j, Y');
            $sent = ! $dryRun && $this->mail->send((string) $member['email'], 'Your ATIERA Loyalty points expire soon', [
                'Hi '.$member['first_name'].', you have '.number_format($balance).' points, worth ₱'.number_format($this->rules->worth($balance), 2).' off a bill.',
                'Use them, or earn new points with a stay or a meal, by '.$until.'. After that day they expire.',
                'Your member number is '.$member['member_no'].'.',
            ]);
            if ($sent) {
                // Only when the guest did not earn or use points in the meantime.
                Db::exec('UPDATE loyalty_members SET expiry_warned_at = ? WHERE member_id = ? AND last_activity_at = ?',
                    [now()->format('Y-m-d H:i:s'), $member['member_id'], $member['last_activity_at']]);
            }
            $told[] = ['member_no' => (string) $member['member_no'], 'points' => $balance, 'last_day' => $day, 'sent' => $sent];
        }

        return $told;
    }

    /**
     * Take off the points whose last day has passed.
     *
     * @return list<array{member_no: string, points: int}>
     */
    public function expire(bool $dryRun = false): array
    {
        $months = $this->months();
        if ($months === 0) {
            return [];
        }
        $expired = [];
        foreach (Db::all(self::IDLE.' ORDER BY m.last_activity_at', [today()->addDays(4)->subMonthsNoOverflow($months)->toDateString()]) as $row) {
            $points = Db::tx(function () use ($row, $dryRun, $months): int {
                // Read again under a lock: the guest may be earning or using points right now.
                $member = (array) LaravelDB::table('loyalty_members')->where('member_id', $row['member_id'])->lockForUpdate()->first();
                $balance = $this->points->balance((string) $row['member_id']);
                $day = $member === [] ? null : $this->lastDay($member, $balance);
                if ($day === null || $day >= today()->toDateString()) {
                    return 0;
                }
                if (! $dryRun) {
                    $added = $this->points->add($member, 'Expired', -$balance, 0, 'expiry', $member['member_id'].':'.today()->toDateString(), "No points earned or used for $months months");
                    Db::exec('UPDATE loyalty_members SET expiry_warned_at = NULL WHERE member_id = ?', [$member['member_id']]);

                    return $added ? $balance : 0;
                }

                return $balance;
            });
            if ($points > 0) {
                $expired[] = ['member_no' => (string) $row['member_no'], 'points' => $points];
            }
        }

        return $expired;
    }

    /** Months without activity before points expire; 0 when they never do or the program is paused. */
    private function months(): int
    {
        return $this->rules->enabled() ? (int) $this->rules->get('loyalty_expiry_months') : 0;
    }

    private function warningDays(): int
    {
        return (int) $this->rules->get('loyalty_expiry_warning_days');
    }
}
