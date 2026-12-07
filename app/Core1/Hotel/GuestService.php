<?php

namespace Atiera\Core1\Hotel;

use Atiera\Exceptions\ValidationException;

/**
 * CORE1 Guests: guest profiles (VIP, blacklist with its reason, the company that pays in the FIN city ledger) and
 * feedback on finished stays.
 */
final class GuestService
{
    public function find(string $guestId): ?array
    {
        return hr_one('SELECT * FROM hotel_guests WHERE guest_id = ?', [$guestId]);
    }

    /**
     * Saves a guest profile. $in: first_name, last_name (blank keeps the old one), email, phone, address,
     * nationality, vip, blacklisted, blacklist_reason, notes, customer_id (an unknown company is cleared).
     */
    public function save(array $guest, array $in): void
    {
        $blacklisted = $in['blacklisted'] === '1';
        if ($blacklisted && $in['blacklist_reason'] === '') {
            throw new ValidationException('Write why the guest is blacklisted.');
        }
        if ($in['email'] !== '' && !filter_var($in['email'], FILTER_VALIDATE_EMAIL)) {
            throw new ValidationException('Enter a valid email address.');
        }
        $customer = $in['customer_id'] !== '' ? hr_val('SELECT customer_id FROM fin_customers WHERE customer_id = ?', [$in['customer_id']]) : null;
        hr_exec(
            'UPDATE hotel_guests SET first_name = ?, last_name = ?, email = ?, phone = ?, address = ?, nationality = ?, vip = ?, blacklisted = ?, blacklist_reason = ?, notes = ?, customer_id = ? WHERE guest_id = ?',
            [mb_substr($in['first_name'], 0, 80) ?: $guest['first_name'], mb_substr($in['last_name'], 0, 80) ?: $guest['last_name'], mb_strtolower($in['email']) ?: null,
             mb_substr($in['phone'], 0, 40) ?: null, mb_substr($in['address'], 0, 255) ?: null, mb_substr($in['nationality'], 0, 60) ?: null, $in['vip'] === '1' ? 1 : 0,
             $blacklisted ? 1 : 0, $blacklisted ? mb_substr($in['blacklist_reason'], 0, 255) : null, mb_substr($in['notes'], 0, 500) ?: null, $customer, $guest['guest_id']]
        );
        hr_audit('core1.guest.update', ['guest_id' => $guest['guest_id'], 'vip' => $in['vip'] === '1', 'blacklisted' => $blacklisted]);
    }

    /** Records (or replaces) the feedback on one of the guest's finished stays, rated 1 to 5. */
    public function saveFeedback(array $guest, string $reservationId, string $rating, string $comments): void
    {
        $res = hr_one("SELECT reservation_id FROM hotel_reservations WHERE reservation_id = ? AND guest_id = ? AND status = 'Checked out'", [$reservationId, $guest['guest_id']]);
        $rating = (int) $rating;
        if (!$res || $rating < 1 || $rating > 5) {
            throw new ValidationException('Choose a finished stay and a rating from 1 to 5.');
        }
        hr_exec("INSERT INTO hotel_feedback (feedback_id, reservation_id, guest_id, rating, comments, source) VALUES (?, ?, ?, ?, ?, 'Staff')
                 ON DUPLICATE KEY UPDATE rating = VALUES(rating), comments = VALUES(comments)", [hr_uuid(), $res['reservation_id'], $guest['guest_id'], $rating, mb_substr($comments, 0, 2000) ?: null]);
    }

    /** Active companies and agencies: [customer_id => name]. */
    public function customers(): array
    {
        return array_column(hr_all('SELECT customer_id, name FROM fin_customers WHERE is_active = 1 ORDER BY name'), 'name', 'customer_id');
    }
}
