<?php

namespace App\Http\Controllers\Core1\Hotel;

use App\Core1\Hotel\Folio;
use App\Core1\Hotel\FrontDeskService;
use App\Core1\Hotel\GuestService;
use App\Core1\Hotel\HotelOperations;
use App\Exceptions\RuleViolation;
use App\Support\Db;
use App\Support\Format;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** CORE1 Front desk: arrivals, in-house guests and departures, the guest folio, and the night audit. */
final class FrontdeskController
{
    public function __construct(
        private FrontDeskService $frontDesk,
        private HotelOperations $hotel,
        private Folio $folio,
        private GuestService $guests,
        private Settings $settings,
    ) {
    }

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');
        $target = route('core1.frontdesk.index', absolute: false);

        return redirect()->away($target . ($query === '' ? '' : '?' . $query), 308);
    }

    public function index(Request $request): Response
    {
        $today = date('Y-m-d');
        $counts = $this->frontDesk->counts();
        $tabs = [
            'arrivals' => $counts['arrivals'] > 0 ? "Arrivals ({$counts['arrivals']})" : 'Arrivals',
            'inhouse' => $counts['inhouse'] > 0 ? "In house ({$counts['inhouse']})" : 'In house',
            'departures' => $counts['departures'] > 0 ? "Departures ({$counts['departures']})" : 'Departures',
            'audit' => 'Night audit',
            'reports' => 'Voids, discounts and refunds',
        ];
        $requested = $request->string('tab')->toString();
        $tab = isset($tabs[$requested]) ? $requested : 'arrivals';

        $id = $request->string('id')->toString();
        $view = $id !== '' ? $this->detailData($id, $today) : null;

        $data = [];
        if ($view === null) {
            if ($tab === 'reports') {
                $day = $request->string('day')->toString();
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
                    $day = $today;
                }
                $actions = $this->frontDesk->managerActionReport($day);
                $byClerk = [];
                foreach ($actions as $event) {
                    $clerk = (string) ($event['requested_by'] ?? 'Unknown');
                    $byClerk[$clerk] ??= ['clerk' => $clerk, 'count' => 0, 'amount' => 0.0];
                    $byClerk[$clerk]['count']++;
                    $byClerk[$clerk]['amount'] += (float) $event['amount'];
                }
                ksort($byClerk);
                $data = ['day' => $day, 'byClerk' => array_values($byClerk), 'actions' => $actions];
            } elseif ($tab === 'audit') {
                $data = [
                    'inhouse' => Db::all(
                        "SELECT r.*, rm.room_no,
                                (SELECT COUNT(*) FROM hotel_folio_items f WHERE f.reservation_id = r.reservation_id AND f.source = 'Room night' AND f.source_id = CURDATE()) AS charged
                           FROM hotel_reservations r
                           LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
                          WHERE r.status = 'Checked in'
                          ORDER BY rm.room_no",
                    ),
                    'noShows' => Db::all(
                        "SELECT r.reservation_id, r.res_no, CONCAT(g.first_name, ' ', g.last_name) AS guest_name, r.arrival
                           FROM hotel_reservations r
                           JOIN hotel_guests g ON g.guest_id = r.guest_id
                          WHERE r.status = 'Confirmed' AND r.arrival < CURDATE()
                          ORDER BY r.arrival",
                    ),
                ];
            } else {
                $where = match ($tab) {
                    'inhouse' => "r.status = 'Checked in'",
                    'departures' => "r.status = 'Checked in' AND r.departure <= CURDATE()",
                    default => "r.status = 'Confirmed' AND r.arrival <= CURDATE()",
                };
                $data = [
                    'reservations' => Db::all(
                        "SELECT r.*, CONCAT(g.first_name, ' ', g.last_name) AS guest_name, g.vip, t.code, rm.room_no, rm.housekeeping_status,
                                (SELECT COALESCE(SUM(amount), 0) FROM hotel_folio_items f WHERE f.reservation_id = r.reservation_id) AS balance
                           FROM hotel_reservations r
                           JOIN hotel_guests g ON g.guest_id = r.guest_id
                           JOIN hotel_room_types t ON t.type_id = r.type_id
                           LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
                          WHERE $where
                          ORDER BY rm.room_no, r.arrival",
                    ),
                ];
            }
        }

        return Inertia::render('core1/hotel/frontdesk', [
            'tabs' => $tabs,
            'tab' => $tab,
            'today' => $today,
            'checkinTime' => (string) $this->settings->get('hotel_checkin_time', '14:00'),
            'checkoutTime' => (string) $this->settings->get('hotel_checkout_time', '12:00'),
            'view' => $view,
            'data' => $data,
        ]);
    }

    public function nightAudit(Request $request): RedirectResponse
    {
        $today = date('Y-m-d');
        $input = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = $input['date'] ?? $today;
        [$nights, $value] = $this->frontDesk->nightAudit($date, $today);

        return redirect()->route('core1.frontdesk.index', ['tab' => 'audit'])
            ->with('success', 'Night audit for ' . Format::date($date) . ': ' . $nights . ' room night(s) posted (' . Format::money($value) . '). Tomorrow\'s stay-over cleaning is planned.');
    }

    public function checkIn(Request $request, string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $input = $request->validate([
            'room_id' => ['nullable', 'string', 'max:36'],
            'id_type' => ['nullable', 'string', 'max:40'],
            'id_number' => ['nullable', 'string', 'max:60'],
            'nationality' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);
        $room = $this->frontDesk->checkIn($res, (string) ($input['room_id'] ?? ''), $input, date('Y-m-d'));

        return redirect()->route('core1.frontdesk.index', ['id' => $res['reservation_id']])
            ->with('success', $res['guest_name'] . ' checked in to room ' . $room['room_no'] . '.');
    }

    public function postCharge(Request $request, string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $input = $request->validate([
            'discount' => ['nullable', 'boolean'],
            'kind' => ['nullable', 'string', 'max:30'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'description' => ['required', 'string', 'max:200'],
            'manager_username' => ['nullable', 'string', 'max:80'],
            'manager_pin' => ['nullable', 'string', 'max:6'],
            'form_key' => ['nullable', 'uuid'],
        ]);
        $isDiscount = (bool) ($input['discount'] ?? false);
        $amount = $this->frontDesk->postCharge(
            $res,
            $isDiscount,
            (float) $input['amount'],
            (string) $input['description'],
            (string) ($input['kind'] ?? 'Other'),
            ['username' => $input['manager_username'] ?? '', 'pin' => $input['manager_pin'] ?? ''],
            (string) $request->user()->user_id,
            isset($input['form_key']) ? (string) $input['form_key'] : null,
        );

        return redirect()->route('core1.frontdesk.index', ['id' => $res['reservation_id']])
            ->with('success', ($isDiscount ? 'Discount of ' : 'Charge of ') . Format::money($amount) . ' posted.');
    }

    public function payment(Request $request, string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $input = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'method' => ['nullable', 'string', 'max:30'],
            'reference' => ['nullable', 'string', 'max:64'],
            'cash_account' => ['nullable', 'string', 'max:16'],
            'form_key' => ['nullable', 'uuid'],
        ]);
        $amount = $this->frontDesk->payment(
            $res,
            (float) $input['amount'],
            (string) ($input['method'] ?? 'Cash'),
            (string) ($input['reference'] ?? ''),
            (string) ($input['cash_account'] ?? '1000'),
            isset($input['form_key']) ? (string) $input['form_key'] : null,
        );

        return redirect()->route('core1.frontdesk.index', ['id' => $res['reservation_id']])
            ->with('success', 'Payment of ' . Format::money($amount) . ' recorded. Official receipt: issue from FIN if the guest asks.');
    }

    public function cityLedger(Request $request, string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $input = $request->validate(['customer_id' => ['nullable', 'string', 'max:36']]);
        [$balance, $customer, $invoiceNo] = $this->frontDesk->moveToCityLedger(
            $res,
            (string) ($input['customer_id'] ?? ''),
            (string) $request->user()->user_id,
        );

        return redirect()->route('core1.frontdesk.index', ['id' => $res['reservation_id']])
            ->with('success', Format::money($balance) . ' moved to ' . $customer['name'] . " as FIN invoice $invoiceNo.");
    }

    public function checkOut(string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $out = $this->frontDesk->checkOut($res, date('Y-m-d'));
        if (!isset($out['link'])) {
            $posted = $out['posted'] ?? 0;
            $balance = $out['balance'] ?? 0.0;
            $tone = $posted > 0 ? 'info' : 'warning';
            $message = ($posted > 0 ? "$posted room night(s) were posted. " : '')
                . 'Balance ' . Format::money($balance) . ': record the payment'
                . ($balance < 0 ? ' refund' : '') . ' or move it to the city ledger, then check out.';

            return redirect()->route('core1.frontdesk.index', ['id' => $res['reservation_id']])->with($tone, $message);
        }

        return redirect()->route('core1.frontdesk.index', ['id' => $res['reservation_id']])
            ->with('success', $res['guest_name'] . ' checked out. Room ' . ($res['room_no'] ?? '') . ' is sent to housekeeping.')
            ->with('info', 'Guest feedback link: ' . $out['link']);
    }

    public function refundBalance(Request $request, string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $input = $request->validate([
            'cash_account' => ['nullable', 'string', 'max:16'],
            'manager_username' => ['nullable', 'string', 'max:80'],
            'manager_pin' => ['nullable', 'string', 'max:6'],
        ]);
        $refunded = $this->frontDesk->refundBalance(
            $res,
            (string) ($input['cash_account'] ?? '1000'),
            ['username' => $input['manager_username'] ?? '', 'pin' => $input['manager_pin'] ?? ''],
            (string) $request->user()->user_id,
        );

        return redirect()->route('core1.frontdesk.index', ['id' => $res['reservation_id']])
            ->with('success', Format::money($refunded) . ' refunded to the guest.');
    }

    /** @return array<string, mixed> */
    private function requireReservation(string $id): array
    {
        $res = $this->hotel->findReservation($id);
        if (!$res) {
            throw new RuleViolation('Reservation not found.');
        }

        return $res;
    }

    /** @return ?array<string, mixed> */
    private function detailData(string $id, string $today): ?array
    {
        $res = $this->hotel->findReservation($id);
        if (!$res) {
            return null;
        }
        $rooms = Db::all(
            "SELECT room_id, room_no, housekeeping_status FROM hotel_rooms
              WHERE type_id = ? AND is_active = 1 AND housekeeping_status IN ('Clean', 'Inspected') ORDER BY room_no",
            [$res['type_id']],
        );
        $cleanRooms = array_values(array_filter(
            $rooms,
            fn (array $room): bool => $this->hotel->roomFree(
                (string) $room['room_id'],
                $today,
                (string) $res['departure'],
                (string) $res['reservation_id'],
            ) && !Db::val("SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status = 'Checked in'", [$room['room_id']]),
        ));

        return [
            'reservation' => $res,
            'items' => Db::all(
                'SELECT f.*, ru.username AS requester_name, au.username AS approver_name
                   FROM hotel_folio_items f
                   LEFT JOIN users ru ON ru.user_id = f.requested_by
                   LEFT JOIN users au ON au.user_id = f.approved_by
                  WHERE f.reservation_id = ?
                  ORDER BY f.posted_date, f.created_at',
                [$res['reservation_id']],
            ),
            'balance' => $this->folio->balance((string) $res['reservation_id']),
            'cleanRooms' => $cleanRooms,
            'customers' => $this->guests->customers(),
            'chargeKinds' => HotelOperations::CHARGE_KINDS,
            'payMethods' => HotelOperations::PAY_METHODS,
            'cashAccounts' => $this->hotel->cashAccounts(),
            'discountLimitAmount' => (float) $this->settings->get('hotel_discount_manager_amount', 1000),
            'discountLimitPercent' => (float) $this->settings->get('hotel_discount_manager_percent', 10),
            'feedbackLink' => $res['status'] === 'Checked out' && !empty($res['feedback_token'])
                ? url('/booking/feedback.php?t=' . $res['feedback_token'])
                : null,
            'today' => $today,
        ];
    }
}
