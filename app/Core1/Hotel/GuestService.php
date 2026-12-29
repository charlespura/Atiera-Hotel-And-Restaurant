<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\FieldCrypto;
use App\Support\ListPage;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

/**
 * @phpstan-import-type Listed from ListPage
 */
final class GuestService
{
    public function __construct(private FieldCrypto $crypto, private AuditTrail $audit) {}

    /** @return Listed one page of the guests, the latest arrivals first */
    public function listing(ListPage $list): array
    {
        return $list->read(
            "g.guest_id, g.first_name, g.last_name, g.email, g.phone, g.vip, g.blacklisted,
             (SELECT COUNT(*) FROM hotel_reservations r WHERE r.guest_id = g.guest_id AND r.status = 'Checked out') AS stays,
             (SELECT MAX(arrival) FROM hotel_reservations r WHERE r.guest_id = g.guest_id) AS last_arrival",
            'hotel_guests g', '1 = 1', [], 'last_arrival DESC, g.last_name, g.first_name, g.guest_id',
            ["CONCAT(g.first_name, ' ', g.last_name)", 'g.email', 'g.phone'],
        );
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return Db::one(
            'SELECT guest_id, first_name, last_name, email, phone, address, nationality, id_type, id_number,
                    vip, blacklisted, blacklist_reason, notes, customer_id FROM hotel_guests WHERE guest_id = ?',
            [$id],
        );
    }

    /**
     * @param array<string, mixed> $guest
     * @return array<string, mixed>
     */
    public function profile(array $guest): array
    {
        $guest['masked_id'] = $guest['id_type'] ? $this->crypto->mask($this->crypto->decrypt($guest['id_number'])) : null;
        unset($guest['id_number']);

        return $guest;
    }

    /** @return list<array<string, mixed>> */
    public function stays(string $guest): array
    {
        return Db::all(
            "SELECT r.reservation_id, r.res_no, r.arrival, r.departure, r.status, t.name AS type_name, rm.room_no,
                    (SELECT COALESCE(SUM(f.amount), 0) FROM hotel_folio_items f
                      WHERE f.reservation_id = r.reservation_id AND f.kind NOT IN ('Payment', 'Deposit', 'Refund', 'City ledger')) AS spent,
                    fb.rating, fb.comments
               FROM hotel_reservations r JOIN hotel_room_types t ON t.type_id = r.type_id
               LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
               LEFT JOIN hotel_feedback fb ON fb.reservation_id = r.reservation_id
              WHERE r.guest_id = ? ORDER BY r.arrival DESC",
            [$guest],
        );
    }

    /**
     * @param list<array<string, mixed>> $stays
     * @return array<string, mixed>
     */
    public function statistics(array $stays): array
    {
        $nights = $finished = $sum = $count = 0;
        foreach ($stays as $stay) {
            if ($stay['status'] === 'Checked out') {
                $finished++;
                $nights += max(0, (int) round((strtotime($stay['departure']) - strtotime($stay['arrival'])) / 86400));
            }
            if ($stay['rating']) {
                $count++;
                $sum += (int) $stay['rating'];
            }
        }

        return [
            'stays' => $finished, 'nights' => $nights, 'spent' => array_sum(array_column($stays, 'spent')),
            'rating' => $count ? round($sum / $count, 1) : null,
        ];
    }

    /** @return Listed one page of the guests' feedback, newest first */
    public function feedback(ListPage $list): array
    {
        $guest = "CONCAT(g.first_name, ' ', g.last_name)";

        return $list->read(
            "f.feedback_id, f.guest_id, f.rating, f.comments, f.source, f.created_at, r.res_no, $guest AS guest_name",
            'hotel_feedback f JOIN hotel_reservations r ON r.reservation_id = f.reservation_id JOIN hotel_guests g ON g.guest_id = f.guest_id',
            '1 = 1', [], 'f.created_at DESC, f.feedback_id', [$guest, 'r.res_no', 'f.comments', 'f.source'],
        );
    }

    /** @return array{count: int, average: float, high: int, low: int} all feedback: how many, their average, rated 4 or 5, rated 1 or 2 */
    public function feedbackTotals(): array
    {
        $row = Db::one('SELECT COUNT(*) AS n, AVG(rating) AS average, SUM(rating >= 4) AS high, SUM(rating <= 2) AS low FROM hotel_feedback') ?? [];

        return ['count' => (int) ($row['n'] ?? 0), 'average' => (float) ($row['average'] ?? 0), 'high' => (int) ($row['high'] ?? 0), 'low' => (int) ($row['low'] ?? 0)];
    }

    /** @return list<array<string, mixed>> */
    public function customers(): array
    {
        return Db::all('SELECT customer_id, name FROM fin_customers WHERE is_active = 1 ORDER BY name');
    }

    /**
     * @param array<string, mixed> $guest
     * @param array<mixed> $data
     */
    public function save(array $guest, array $data): void
    {
        $blacklisted = (bool) ($data['blacklisted'] ?? false);
        $reason = $data['blacklist_reason'] ?? '';
        if ($blacklisted && $reason === '') {
            throw new RuleViolation(__('Write why the guest is blacklisted.'));
        }
        $email = $data['email'] ?? '';
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuleViolation(__('Enter a valid email address.'));
        }
        $customer = isset($data['customer_id'])
            ? Db::val('SELECT customer_id FROM fin_customers WHERE customer_id = ?', [$data['customer_id']])
            : null;
        $vip = (bool) ($data['vip'] ?? false);

        LaravelDB::table('hotel_guests')->where('guest_id', $guest['guest_id'])->update([
            'first_name' => ($data['first_name'] ?? '') ?: $guest['first_name'],
            'last_name' => ($data['last_name'] ?? '') ?: $guest['last_name'],
            'email' => mb_strtolower($email) ?: null,
            'phone' => ($data['phone'] ?? '') ?: null,
            'address' => ($data['address'] ?? '') ?: null,
            'nationality' => ($data['nationality'] ?? '') ?: null,
            'vip' => $vip,
            'blacklisted' => $blacklisted,
            'blacklist_reason' => $blacklisted ? $reason : null,
            'notes' => ($data['notes'] ?? '') ?: null,
            'customer_id' => $customer,
        ]);
        $this->audit->log('core1.guest.update', ['guest_id' => $guest['guest_id'], 'vip' => $vip, 'blacklisted' => $blacklisted]);
    }

    public function saveFeedback(string $guest, ?string $reservation, int $rating, ?string $comments): void
    {
        Db::tx(function () use ($guest, $reservation, $rating, $comments): void {
            $finished = LaravelDB::table('hotel_reservations')->where([
                'reservation_id' => $reservation,
                'guest_id' => $guest,
                'status' => 'Checked out',
            ])->lockForUpdate()->first(['reservation_id']);

            if ($finished === null || $rating < 1 || $rating > 5) {
                throw new RuleViolation(__('Choose a finished stay and a rating from 1 to 5.'));
            }

            LaravelDB::table('hotel_feedback')->upsert([[
                'feedback_id' => (string) Str::uuid(),
                'reservation_id' => $reservation,
                'guest_id' => $guest,
                'rating' => $rating,
                'comments' => $comments ?: null,
                'source' => 'Staff',
            ]], ['reservation_id'], ['rating', 'comments']);
        });
    }
}
