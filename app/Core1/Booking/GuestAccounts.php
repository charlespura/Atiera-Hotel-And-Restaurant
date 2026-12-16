<?php

namespace App\Core1\Booking;

use App\Support\Db;

/**
 * The optional guest account's records in booking_customers: sign-up, email verification, password reset, and the
 * room and table requests made with the account's email. Tokens are stored only as SHA-256 hashes.
 */
final class GuestAccounts
{
    /** @param  'verify'|'reset'  $kind */
    public function tokenIsValid(string $kind, string $token, string $now): bool
    {
        return $token !== ''
            && (bool) Db::val("SELECT 1 FROM booking_customers WHERE {$kind}_token_hash = ? AND {$kind}_expires_at > ?", [hash('sha256', $token), $now]);
    }

    public function emailTaken(string $email): bool
    {
        return (bool) Db::val('SELECT 1 FROM booking_customers WHERE email = ?', [$email]);
    }

    public function create(string $id, string $email, string $passwordHash, string $first, string $last, ?string $phone, string $now): void
    {
        Db::exec('INSERT INTO booking_customers (customer_id, email, password_hash, first_name, last_name, phone, consent_accepted_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, $email, $passwordHash, $first, $last, $phone, $now]);
    }

    /** @return array<string, mixed>|null */
    public function byEmail(string $email): ?array
    {
        return Db::one('SELECT * FROM booking_customers WHERE email = ?', [$email]);
    }

    /** @return array<string, mixed>|null the account an unexpired verification link belongs to */
    public function byVerifyHash(string $hash, string $now): ?array
    {
        return Db::one('SELECT customer_id FROM booking_customers WHERE verify_token_hash = ? AND verify_expires_at > ?', [$hash, $now]);
    }

    /** Marks the email verified and uses up the link. Returns false when the link was already used or ran out. */
    public function markVerified(string $customerId, string $hash, string $now): bool
    {
        return Db::exec('UPDATE booking_customers SET email_verified_at = ?, verify_token_hash = NULL, verify_expires_at = NULL
                          WHERE customer_id = ? AND verify_token_hash = ? AND verify_expires_at > ?', [$now, $customerId, $hash, $now]) === 1;
    }

    public function startReset(string $customerId, string $hash, string $expiresAt): void
    {
        Db::exec('UPDATE booking_customers SET reset_token_hash = ?, reset_expires_at = ? WHERE customer_id = ?', [$hash, $expiresAt, $customerId]);
    }

    /** @return array<string, mixed>|null the account an unexpired reset link belongs to */
    public function byResetHash(string $hash, string $now): ?array
    {
        return Db::one('SELECT customer_id FROM booking_customers WHERE reset_token_hash = ? AND reset_expires_at > ?', [$hash, $now]);
    }

    /**
     * Sets the new password and uses up the link. The emailed link proves the guest owns the address, so it also
     * verifies an unverified account. Returns false when the link was already used or ran out.
     */
    public function finishReset(string $customerId, string $hash, string $passwordHash, string $now): bool
    {
        return Db::exec('UPDATE booking_customers SET password_hash = ?, reset_token_hash = NULL, reset_expires_at = NULL,
                                email_verified_at = COALESCE(email_verified_at, ?), verify_token_hash = NULL, verify_expires_at = NULL
                          WHERE customer_id = ? AND reset_token_hash = ? AND reset_expires_at > ?',
            [$passwordHash, $now, $customerId, $hash, $now]) === 1;
    }

    /** @return array<int, array<string, mixed>> */
    public function roomRequests(string $email): array
    {
        return Db::all('SELECT r.res_no AS ref, r.status, r.arrival, r.departure, r.stay_total, r.created_at, t.name AS place
                          FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id
                          JOIN hotel_room_types t ON t.type_id = r.type_id WHERE g.email = ?', [$email]);
    }

    /** @return array<int, array<string, mixed>> */
    public function tableRequests(string $email): array
    {
        return Db::all('SELECT b.booking_no AS ref, b.status, b.reserved_at, b.party_size, b.review_note, b.created_at, o.name AS place
                          FROM rest_table_bookings b JOIN rest_outlets o ON o.outlet_id = b.outlet_id WHERE b.email = ?', [$email]);
    }
}
