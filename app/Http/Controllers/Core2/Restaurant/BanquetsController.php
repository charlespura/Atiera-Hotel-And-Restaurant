<?php

namespace App\Http\Controllers\Core2\Restaurant;

use App\Core1\Hotel\HotelOperations;
use App\Core2\Restaurant\BanquetService;
use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Format;
use App\Support\ListPage;
use App\Support\Lookups;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** CORE2 Banquets and events: inquiries, hall reservations, deposits, billing, and cancellation. */
final class BanquetsController
{
    public function __construct(
        private BanquetService $banquets,
        private HotelOperations $hotel,
    ) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');
        $target = route('core2.banquets.index', absolute: false);

        return redirect()->away($target.($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request): Response
    {
        $upcoming = $this->banquets->upcomingCount();
        $toBill = $this->banquets->toBillCount();
        $tabs = [
            'upcoming' => $upcoming > 0 ? "Upcoming ($upcoming)" : 'Upcoming',
            'tobill' => $toBill > 0 ? "To bill ($toBill)" : 'To bill',
            'all' => 'All events',
            'new' => 'New event inquiry',
        ];
        $requested = $request->string('tab')->toString();
        $tab = isset($tabs[$requested]) ? $requested : 'upcoming';

        $id = $request->string('id')->toString();
        $view = $id !== '' ? $this->banquets->find($id) : null;

        return Inertia::render('core2/restaurant/banquets', [
            'tabs' => $tabs,
            'tab' => $tab,
            'today' => date('Y-m-d'),
            'halls' => $this->banquets->halls(),
            'customers' => $this->banquets->customers(),
            'eventTypes' => Lookups::types('banquet_event_type', $view['event_type'] ?? null),
            'depositMethods' => BanquetService::DEPOSIT_METHODS,
            'cashAccounts' => $this->hotel->cashAccounts(),
            'view' => $view,
            'events' => $view === null && $tab !== 'new' ? $this->banquets->list($tab, ListPage::from($request)) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $f = $this->banquets->fields($this->validatedEventFields($request));
        $extra = $request->validate([
            'customer_id' => ['nullable', 'string', 'max:36'],
            'new_customer' => ['nullable', 'string', 'max:160'],
            'contact_name' => ['nullable', 'string', 'max:128'],
            'contact_email' => ['nullable', 'string', 'max:128'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'form_key' => ['required', 'uuid'],
        ]);
        [$id, $no, $clash] = $this->banquets->create($f, $extra, Me::of(User::signedIn($request)), (string) $extra['form_key']);

        $redirect = redirect()->route('core2.banquets.index', ['id' => $id])
            ->with('success', __(':value1 saved as an inquiry (:value2). Confirm it to book :value3.', ['value1' => $no, 'value2' => Format::money($f['total']), 'value3' => $f['hall']]));
        if ($clash) {
            $redirect->with('warning', __(':value1 is already booked then: :value2. Change the time or hall before confirming.', ['value1' => $f['hall'], 'value2' => $clash['purpose']]));
        }

        return $redirect;
    }

    public function update(Request $request, string $event): RedirectResponse
    {
        $evt = $this->requireEvent($event);
        $this->banquets->checkOpen($evt);
        $f = $this->banquets->fields($this->validatedEventFields($request, $evt['event_id']));
        $this->banquets->update($evt, $f);

        return redirect()->route('core2.banquets.index', ['id' => $evt['event_id']])
            ->with('success', __('Event updated: :value1.', ['value1' => Format::money($f['total'])]));
    }

    public function confirm(Request $request, string $event): RedirectResponse
    {
        $evt = $this->requireEvent($event);
        $this->banquets->confirm($evt, Me::of(User::signedIn($request)));

        return redirect()->route('core2.banquets.index', ['id' => $evt['event_id']])
            ->with('success', __(':value1 confirmed and :value2 is booked in ADM Facilities.', ['value1' => $evt['event_no'], 'value2' => $evt['hall']]));
    }

    public function deposit(Request $request, string $event): RedirectResponse
    {
        $evt = $this->requireEvent($event);
        $input = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'string', 'max:30'],
            'cash_account' => ['nullable', 'string', 'max:16'],
            'reference' => ['nullable', 'string', 'max:64'],
            'form_key' => ['required', 'uuid'],
        ]);
        [$receipt, $amount] = $this->banquets->deposit(
            $evt,
            (float) $input['amount'],
            $input['method'],
            (string) ($input['cash_account'] ?? ''),
            (string) ($input['reference'] ?? ''),
            Me::of(User::signedIn($request)),
            (string) $input['form_key'],
        );

        return redirect()->route('core2.banquets.index', ['id' => $evt['event_id']])
            ->with('success', __('Official receipt :value1: deposit of :value2 (held in 2300 until the event is billed).', ['value1' => $receipt, 'value2' => Format::money($amount)]));
    }

    public function complete(Request $request, string $event): RedirectResponse
    {
        $evt = $this->requireEvent($event);
        $input = $request->validate([
            'final_pax' => ['required', 'integer', 'min:1'],
            'final_other' => ['nullable', 'numeric', 'min:0'],
        ]);
        [$invoiceNo, $total, $deposit] = $this->banquets->complete(
            $evt,
            (int) $input['final_pax'],
            isset($input['final_other']) ? (float) $input['final_other'] : null,
            Me::of(User::signedIn($request)),
        );
        $applied = min($deposit, $total);
        $redirect = redirect()->route('core2.banquets.index', ['id' => $evt['event_id']])
            ->with('success', __('Billed as FIN invoice :value1: :value2, less the deposit of :value3.', ['value1' => $invoiceNo, 'value2' => Format::money($total), 'value3' => Format::money($applied)]));
        if ($deposit > $total) {
            $redirect->with('warning', __('The deposit is more than the final bill. Refund the difference of :value1 from FIN.', ['value1' => Format::money($deposit - $total)]));
        }

        return $redirect;
    }

    public function cancel(Request $request, string $event): RedirectResponse
    {
        $evt = $this->requireEvent($event);
        $input = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'deposit' => ['nullable', 'string', 'in:keep,refund'],
            'cash_account' => ['nullable', 'string', 'max:16'],
        ]);
        $keep = $this->banquets->cancel(
            $evt,
            $input['reason'],
            ($input['deposit'] ?? 'keep') === 'refund',
            (string) ($input['cash_account'] ?? ''),
            Me::of(User::signedIn($request)),
        );
        $evt = $this->requireEvent($event); // with a deposit saved just before the cancellation
        $depMsg = (float) $evt['deposit_paid'] > 0
            ? ($keep ? ' The deposit was kept as a fee.' : ' The deposit was refunded.')
            : '';

        return redirect()->route('core2.banquets.index', ['id' => $evt['event_id']])
            ->with('info', __(':value1 cancelled and the hall released.:value2', ['value1' => $evt['event_no'], 'value2' => $depMsg]));
    }

    /** @return array<string, mixed> */
    private function validatedEventFields(Request $request, string $eventId = ''): array
    {
        $input = $request->validate([
            'event_name' => ['required', 'string', 'max:160'],
            'event_type' => ['required', 'string', 'max:80'],
            'facility_id' => ['required', 'string', 'max:36'],
            'event_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'string', 'max:8'],
            'end_time' => ['required', 'string', 'max:8'],
            'pax' => ['required', 'integer', 'min:1'],
            'package' => ['nullable', 'string', 'max:255'],
            'price_per_head' => ['required', 'numeric', 'min:0'],
            'other_charges' => ['nullable', 'numeric', 'min:0'],
            'deposit_required' => ['nullable', 'numeric', 'min:0'],
        ]);
        $input['event_id'] = $eventId;

        return $input;
    }

    /** @return array<string, mixed> */
    private function requireEvent(string $id): array
    {
        $evt = $this->banquets->find($id);
        if (! $evt) {
            throw new RuleViolation(__('Event not found.'));
        }

        return $evt;
    }
}
