<?php

namespace App\Core1\Booking;

use App\Core1\Hotel\LoyaltyExpiry;
use App\Core1\Hotel\LoyaltyMembers;
use App\Core1\Hotel\LoyaltyRules;
use App\Exceptions\RuleViolation;
use App\Support\Db;

/**
 * The loyalty program on a guest's website account. The membership is the one with the account's email, which the guest
 * proved to own. A guest can look and join here; points are used only at the front desk or the restaurant.
 */
final class GuestLoyalty
{
    public function __construct(private LoyaltyMembers $members, private LoyaltyRules $rules, private LoyaltyExpiry $expiry) {}

    /**
     * What the account page shows, or null when the program is paused and the guest is not a member.
     *
     * @param  array<string, mixed>  $customer
     * @return array<string, mixed>|null
     */
    public function panel(array $customer): ?array
    {
        $enabled = $this->rules->enabled();
        $member = $this->members->ofEmail((string) $customer['email']);
        if ($member === null && ! $enabled) {
            return null;
        }

        return [
            'enabled' => $enabled,
            'rules' => [
                'pesos' => $this->rules->get('loyalty_pesos_per_point'), 'value' => $this->rules->get('loyalty_point_value'),
                'min' => (int) $this->rules->get('loyalty_min_redeem'), 'percent' => (int) $this->rules->get('loyalty_max_bill_percent'),
                'months' => (int) $this->rules->get('loyalty_expiry_months'),
            ],
            'member' => $member === null ? null : $this->membership($member),
        ];
    }

    /** @param array<string, mixed> $customer */
    public function join(array $customer, string $month, string $day): string
    {
        $email = mb_strtolower((string) $customer['email']);
        if (Db::val('SELECT 1 FROM hotel_guests WHERE email = ? AND blacklisted = 1', [$email])) {
            throw new RuleViolation(__('We could not add you online. Please ask the front desk.'));
        }

        return (string) $this->members->enroll([
            'first_name' => $customer['first_name'], 'last_name' => $customer['last_name'], 'email' => $email, 'phone' => $customer['phone'] ?? null,
            'birth_month' => $month, 'birth_day' => $day,
        ], null)['member_no'];
    }

    /**
     * A guest sets their birthday once; after that only staff can change it, so nobody collects a birthday every month.
     *
     * @param  array<string, mixed>  $customer
     */
    public function saveBirthday(array $customer, string $month, string $day): void
    {
        $member = $this->members->ofEmail((string) $customer['email']);
        if ($member === null || $member['birth_month'] !== null) {
            throw new RuleViolation(__('Please ask the front desk to change your birthday.'));
        }
        $this->members->setBirthday((string) $member['member_id'], $month, $day);
    }

    /**
     * @param  array<string, mixed>  $member
     * @return array<string, mixed>
     */
    private function membership(array $member): array
    {
        $card = $this->members->card($member);

        return [
            'member_no' => $card['member_no'], 'active' => $card['status'] === 'Active', 'level' => $card['level'], 'points' => $card['balance'], 'worth' => $card['worth'],
            'next_level' => $this->rules->nextLevel((float) $card['spent']), 'has_birthday' => $member['birth_month'] !== null,
            'use_by' => $this->rules->enabled() ? $this->expiry->lastDay($member, (int) $card['balance']) : null,
            // A manager's reason for changing points is for staff only.
            'history' => array_map(static fn (array $row): array => [
                'id' => $row['entry_id'], 'kind' => $row['kind'], 'points' => (int) $row['points'], 'at' => $row['created_at'],
                'description' => $row['kind'] === 'Adjusted' ? null : $row['description'],
            ], $this->members->history((string) $member['member_id'], 50)),
        ];
    }
}
