<?php

namespace App\Core1\Booking;

use App\Core1\Hotel\HotelOperations;
use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Str;

/**
 * Saves a room request a guest sends without staff: the booking website and the lobby kiosk. Each caller checks its
 * own form (name, phone, consent, honeypot) and words its own guest email; this is the one place that checks the room
 * is still free, prices the stay, saves the guest and the request, and tells the front desk.
 *
 * A request holds no room: the front desk confirms it in Core 1, and that step locks the room type and checks
 * availability again. The check here only stops a guest asking for a room that is already full.
 */
final class GuestRoomRequest
{
    public function __construct(
        private HotelOperations $hotel,
        private BudgetGuard $numbers,
        private Notifier $notifier,
    ) {}

    /**
     * @param  array<string, mixed>  $type  the hotel_room_types row
     * @param  string  $source  'Online' (website) or 'Kiosk'
     * @param  string  $sentFrom  the kiosk's name, or '' for the website
     * @return array{id: string, no: string, rate: float, total: float, nights: int}
     */
    public function submit(array $type, string $first, string $last, ?string $email, string $phone, string $arrival, string $departure, int $guests,
        string $source, string $sentFrom, ?string $notes): array
    {
        $quote = $this->hotel->quote((string) $type['type_id'], $arrival, $departure, $guests);
        $id = (string) Str::uuid();
        $no = Db::tx(function () use ($id, $type, $first, $last, $email, $phone, $arrival, $departure, $guests, $source, $notes, $quote): string {
            $this->hotel->lockType((string) $type['type_id']);
            if ($this->hotel->available((string) $type['type_id'], $arrival, $departure) < 1) {
                throw new RuleViolation(__('Sorry, :value1 was just booked for those dates. Please choose another room.', ['value1' => $type['name']]));
            }
            $guestId = $this->hotel->upsertGuest($first, $last, $email, $phone);
            $no = $this->numbers->nextNumber('RES');
            Db::exec("INSERT INTO hotel_reservations (reservation_id, res_no, guest_id, type_id, arrival, departure, adults, rate, stay_total, source, status, special_requests)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Request', ?)",
                [$id, $no, $guestId, $type['type_id'], $arrival, $departure, $guests, $quote['rate'], $quote['total'], $source, $notes !== null && $notes !== '' ? $notes : null]);

            return $no;
        });

        $asks = "$first $last asks for ".$type['name'].' from '.Format::date($arrival, 'M j').' to '.Format::date($departure, 'M j').' ('.Format::money($quote['total']).')';
        $this->notifier->permission('reservation.manage', null, 'hotel_reservations', $id,
            ($sentFrom !== '' ? 'Kiosk room request ' : 'Online booking request ').$no,
            $sentFrom !== '' ? "$asks, sent from $sentFrom. The guest is coming to the front desk." : "$asks.");

        return ['id' => $id, 'no' => $no, 'rate' => (float) $quote['rate'], 'total' => (float) $quote['total'], 'nights' => (int) $quote['nights']];
    }
}
