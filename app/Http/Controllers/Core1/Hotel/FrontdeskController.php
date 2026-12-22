<?php

namespace App\Http\Controllers\Core1\Hotel;

use App\Core1\Hotel\Folio;
use App\Core1\Hotel\FrontDeskService;
use App\Core1\Hotel\GuestService;
use App\Core1\Hotel\HotelOperations;
use App\Core1\Hotel\HotelQueries;
use App\Core1\Hotel\LoyaltyCodes;
use App\Core1\Hotel\LoyaltyMembers;
use App\Core1\Hotel\LoyaltyPoints;
use App\Core1\Hotel\LoyaltyRules;
use App\Exceptions\RuleViolation;
use App\Support\Format;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** CORE1 Front desk: arrivals, in-house guests and departures, the guest folio, and the night audit. */
final class FrontdeskController
{
    public function __construct(
        private FrontDeskService $frontDesk,
        private HotelOperations $hotel,
        private HotelQueries $hotelQueries,
        private Folio $folio,
        private GuestService $guests,
        private Settings $settings,
        private LoyaltyPoints $loyalty,
        private LoyaltyMembers $members,
        private LoyaltyRules $loyaltyRules,
        private LoyaltyCodes $codes,
    ) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');
        $target = route('core1.frontdesk.index', absolute: false);

        return redirect()->away($target.($query === '' ? '' : '?'.$query), 308);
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
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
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
                    'inhouse' => $this->hotelQueries->auditInHouse(),
                    'noShows' => $this->hotelQueries->noShows(),
                ];
            } else {
                $data = ['reservations' => $this->hotelQueries->frontDeskList($tab)];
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
            ->with('success', __('Night audit for :value1: :value2 room night(s) posted (:value3). Tomorrow\'s stay-over cleaning is planned.', ['value1' => Format::date($date), 'value2' => $nights, 'value3' => Format::money($value)]));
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
            ->with('success', __(':value1 checked in to room :value2.', ['value1' => $res['guest_name'], 'value2' => $room['room_no']]));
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
            ->with('success', __(':value1:value2 posted.', ['value1' => $isDiscount ? 'Discount of ' : 'Charge of ', 'value2' => Format::money($amount)]));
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
            ->with('success', __('Payment of :value1 recorded. Official receipt: issue from FIN if the guest asks.', ['value1' => Format::money($amount)]));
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
            ->with('success', __(':value1 moved to :value2 as FIN invoice :value3.', ['value1' => Format::money($balance), 'value2' => $customer['name'], 'value3' => $invoiceNo]));
    }

    public function checkOut(string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $out = $this->frontDesk->checkOut($res, date('Y-m-d'));
        if (! isset($out['link'])) {
            $posted = $out['posted'] ?? 0;
            $balance = $out['balance'] ?? 0.0;
            $tone = $posted > 0 ? 'info' : 'warning';
            $message = ($posted > 0 ? "$posted room night(s) were posted. " : '')
                .'Balance '.Format::money($balance).': record the payment'
                .($balance < 0 ? ' refund' : '').' or move it to the city ledger, then check out.';

            return redirect()->route('core1.frontdesk.index', ['id' => $res['reservation_id']])->with($tone, $message);
        }

        return redirect()->route('core1.frontdesk.index', ['id' => $res['reservation_id']])
            ->with('success', __(':value1 checked out. Room :value2 is sent to housekeeping.', ['value1' => $res['guest_name'], 'value2' => $res['room_no'] ?? ''])
                .(($out['points'] ?? 0) > 0 ? ' '.__('The guest earned :points loyalty points.', ['points' => number_format($out['points'])]) : ''))
            ->with('info', __('Guest feedback link: :value1', ['value1' => $out['link']]));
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
            ->with('success', __(':value1 refunded to the guest.', ['value1' => Format::money($refunded)]));
    }

    public function pointsCode(Request $request, string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $input = $request->validate(['points' => ['required', 'integer', 'min:1', 'max:10000000']]);
        $code = $this->frontDesk->sendPointsCode($res, (int) $input['points'], (string) $request->user()->getAuthIdentifier());

        return redirect()->route('core1.frontdesk.index', ['id' => $res['reservation_id']])
            ->with($code === null ? 'success' : 'info', $code === null
                ? __('The code was emailed to the guest. Ask them to read it to you.')
                : __('No email is sent on this computer. The code is :code.', ['code' => $code]));
    }

    public function usePoints(Request $request, string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $input = $request->validate(['code' => ['required', 'digits:6']]);
        $used = $this->frontDesk->usePoints($res, $input['code'], (string) $request->user()->getAuthIdentifier());

        return redirect()->route('core1.frontdesk.index', ['id' => $res['reservation_id']])
            ->with('success', __(':points points used: :amount off the bill.', ['points' => number_format($used['points']), 'amount' => Format::money($used['amount'])]));
    }

    public function returnPoints(Request $request, string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $points = $this->frontDesk->returnPoints($res, (string) $request->user()->getAuthIdentifier());

        return redirect()->route('core1.frontdesk.index', ['id' => $res['reservation_id']])
            ->with('success', __('The guest got :points points back.', ['points' => number_format($points)]));
    }

    /** @return array<string, mixed> */
    private function requireReservation(string $id): array
    {
        $res = $this->hotel->findReservation($id);
        if (! $res) {
            throw new RuleViolation(__('Reservation not found.'));
        }

        return $res;
    }

    /** @return ?array<string, mixed> */
    private function detailData(string $id, string $today): ?array
    {
        $res = $this->hotel->findReservation($id);
        if (! $res) {
            return null;
        }
        $rooms = $this->hotelQueries->cleanRoomsOfType((string) $res['type_id']);
        $cleanRooms = array_values(array_filter(
            $rooms,
            fn (array $room): bool => $this->hotel->roomFree(
                (string) $room['room_id'],
                $today,
                (string) $res['departure'],
                (string) $res['reservation_id'],
            ) && ! $this->hotelQueries->roomOccupied((string) $room['room_id']),
        ));

        return [
            'reservation' => $res,
            'items' => $this->hotelQueries->folioItemsWithNames((string) $res['reservation_id']),
            'balance' => $this->folio->balance((string) $res['reservation_id']),
            'cleanRooms' => $cleanRooms,
            'customers' => $this->guests->customers(),
            'chargeKinds' => HotelOperations::CHARGE_KINDS,
            'payMethods' => HotelOperations::PAY_METHODS,
            'cashAccounts' => $this->hotel->cashAccounts(),
            'discountLimitAmount' => (float) $this->settings->get('hotel_discount_manager_amount', 1000),
            'discountLimitPercent' => (float) $this->settings->get('hotel_discount_manager_percent', 10),
            'feedbackLink' => $res['status'] === 'Checked out' && ! empty($res['feedback_token'])
                ? url('/booking/feedback.php?t='.$res['feedback_token'])
                : null,
            'today' => $today,
            'loyalty' => $this->loyaltyData($res),
        ];
    }

    /**
     * The guest's loyalty membership, and the points this stay earned.
     *
     * @param array<string, mixed> $res
     * @return array<string, mixed>
     */
    private function loyaltyData(array $res): array
    {
        $member = $this->loyalty->memberOfStay($res);

        return [
            'enabled' => $this->loyaltyRules->enabled(),
            'member' => $member ? $this->members->card($member) : null,
            'earned' => $member ? $this->loyalty->earnedOn(LoyaltyPoints::STAY, (string) $res['reservation_id']) : 0,
            'use' => $member ? $this->frontDesk->stayPoints($res, $member) : null,
            'pending' => $member && $res['status'] === 'Checked in' ? $this->codes->pending(LoyaltyPoints::STAY, (string) $res['reservation_id']) : null,
            'enroll' => $member === null && Gate::allows('loyalty.enroll') ? '/core1/hotel/loyalty?tab=enroll&guest='.rawurlencode((string) $res['guest_id']) : null,
        ];
    }
}
