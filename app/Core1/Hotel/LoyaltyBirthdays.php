<?php

namespace App\Core1\Hotel;

use App\Support\Db;
use Illuminate\Support\Carbon;

/**
 * Birthday points (Loyalty > Rules): once a year, for active members who earned points in the last months. The job looks
 * back a week, so a birthday is not missed when the server was off. Birthday points do not restart the expiry clock.
 */
final class LoyaltyBirthdays
{
    private const DAYS_BACK = 7;

    public function __construct(private LoyaltyRules $rules, private LoyaltyPoints $points, private LoyaltyMail $mail) {}

    /**
     * Give today's birthday points, and those of the last week that were not given yet.
     *
     * @return list<array{member_no: string, points: int}>
     */
    public function give(bool $dryRun = false): array
    {
        $points = (int) $this->rules->get('loyalty_birthday_points');
        if ($points < 1 || ! $this->rules->enabled()) {
            return [];
        }
        $given = [];
        for ($back = self::DAYS_BACK; $back >= 0; $back--) {
            $day = today()->subDays($back);
            foreach ($this->bornOn($day) as $member) {
                $sourceId = $member['member_id'].':'.$day->year;
                if (Db::val("SELECT 1 FROM loyalty_points WHERE kind = 'Bonus' AND source = 'birthday' AND source_id = ?", [$sourceId])) {
                    continue;
                }
                if (! $dryRun) {
                    if (! Db::tx(fn (): bool => $this->points->add($member, 'Bonus', $points, 0, 'birthday', $sourceId, 'Happy birthday'))) {
                        continue; // another run gave them a moment ago
                    }
                    $this->mail->send((string) $member['email'], 'Happy birthday from ATIERA', [
                        'Happy birthday, '.$member['first_name'].'! We added '.number_format($points).' loyalty points to your membership '.$member['member_no'].'.',
                        'Your next meal or stay with us can cost a little less. We hope to see you soon.',
                    ]);
                }
                $given[] = ['member_no' => (string) $member['member_no'], 'points' => $points];
            }
        }

        return $given;
    }

    /** @return array<int, array<string, mixed>> active members with this birthday who joined by then and still come here */
    private function bornOn(Carbon $day): array
    {
        $days = [$day->day];
        if ($day->month === 2 && $day->day === 28 && ! $day->isLeapYear()) {
            $days[] = 29; // born on February 29: the day before March in other years
        }
        $months = (int) $this->rules->get('loyalty_expiry_months') ?: 12;

        return Db::all(
            "SELECT m.*, g.first_name FROM loyalty_members m JOIN hotel_guests g ON g.guest_id = m.guest_id
              WHERE m.status = 'Active' AND m.birth_month = ? AND m.birth_day IN (".implode(',', $days).") AND m.joined_at < ?
                AND EXISTS (SELECT 1 FROM loyalty_points p WHERE p.member_id = m.member_id AND p.kind = 'Earned' AND p.created_at >= ?)
              ORDER BY m.member_no",
            [$day->month, $day->copy()->addDay()->toDateString(), now()->subMonthsNoOverflow($months)->format('Y-m-d H:i:s')],
        );
    }
}
