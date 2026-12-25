<?php

namespace App\Http\Controllers\Core2\Restaurant;

use App\Core2\Restaurant\TableService;
use App\Models\User;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** CORE2 Tables and table reservations: bookings, online requests, seating to POS, and table setup. */
final class TablesController
{
    public function __construct(private TableService $tables) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');
        $target = route('core2.tables.index', absolute: false);

        return redirect()->away($target.($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request): Response
    {
        $day = $request->string('day')->toString();
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            $day = date('Y-m-d');
        }
        $outlets = $this->tables->outlets();
        $outletId = $request->string('outlet')->toString() ?: (string) ($outlets[0]['outlet_id'] ?? '');
        $waiting = $this->tables->waiting();

        $tabs = [
            'bookings' => 'Bookings',
            'requests' => $waiting > 0 ? "Online requests ($waiting)" : 'Online requests',
            'setup' => 'Tables',
            'new' => 'New booking',
        ];
        $requested = $request->string('tab')->toString();
        $tab = $requested === '' && $waiting > 0 ? 'requests' : (isset($tabs[$requested]) ? $requested : 'bookings');

        $tables = $outletId !== '' ? $this->tables->tables($outletId) : [];
        $activeTables = array_values(array_filter($tables, static fn (array $t): bool => (bool) $t['is_active']));

        return Inertia::render('core2/restaurant/tables', [
            'tabs' => $tabs,
            'tab' => $tab,
            'day' => $day,
            'outlets' => $outlets,
            'outletId' => $outletId,
            'tables' => $tables,
            'activeTables' => $activeTables,
            'bookings' => $tab === 'bookings' && $outletId !== '' ? $this->tables->bookings($outletId, $day) : [],
            'requests' => $tab === 'requests' && $outletId !== '' ? $this->tables->requests($outletId) : [],
        ]);
    }

    public function book(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'outlet_id' => ['required', 'string', 'max:36'],
            'day' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'string', 'max:5'],
            'guest_name' => ['required', 'string', 'max:120'],
            'party_size' => ['nullable', 'integer', 'min:1', 'max:60'],
            'table_id' => ['nullable', 'string', 'max:36'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $at = $this->tables->book($input['outlet_id'], $input['day'], $input, (string) User::signedIn($request)->user_id);

        return redirect()->route('core2.tables.index', ['outlet' => $input['outlet_id'], 'day' => $input['day'], 'tab' => 'bookings'])
            ->with('success', __('Table booked for :value1 at :value2.', ['value1' => $input['guest_name'], 'value2' => date('g:i A', (int) strtotime($at))]));
    }

    public function confirm(Request $request, string $booking): RedirectResponse
    {
        $b = $this->tables->request($booking);
        $input = $request->validate(['table_id' => ['nullable', 'string', 'max:36']]);
        $table = $this->tables->confirm($b, (string) ($input['table_id'] ?? ''), (string) User::signedIn($request)->user_id);

        return redirect()->route('core2.tables.index', ['outlet' => $b['outlet_id'], 'tab' => 'requests'])
            ->with('success', __(':value1 confirmed:value2. The guest is emailed.', ['value1' => $b['booking_no'], 'value2' => $table ? ' on table '.$table['name'] : '']));
    }

    public function decline(Request $request, string $booking): RedirectResponse
    {
        $b = $this->tables->request($booking);
        $input = $request->validate(['note' => ['required', 'string', 'max:255']]);
        $this->tables->decline($b, $input['note'], (string) User::signedIn($request)->user_id);

        return redirect()->route('core2.tables.index', ['outlet' => $b['outlet_id'], 'tab' => 'requests'])
            ->with('info', __(':value1 declined. The guest is emailed with your note.', ['value1' => $b['booking_no']]));
    }

    public function seat(Request $request, string $booking): RedirectResponse
    {
        $b = $this->tables->booked($booking);
        $input = $request->validate(['table_id' => ['nullable', 'string', 'max:36']]);
        $orderId = $this->tables->seat($b, (string) ($input['table_id'] ?? ''), Me::of(User::signedIn($request)));

        return redirect('/core2/restaurant/pos.php?outlet='.rawurlencode((string) $b['outlet_id']).'&order='.rawurlencode($orderId));
    }

    public function close(Request $request, string $booking): RedirectResponse
    {
        $b = $this->tables->booked($booking);
        $input = $request->validate(['status' => ['required', 'string', 'in:Cancelled,No-show']]);
        $this->tables->close($b, $input['status']);

        return redirect()->route('core2.tables.index', ['outlet' => $b['outlet_id'], 'tab' => 'bookings'])
            ->with('info', __('Booking :value1', ['value1' => $input['status'] === 'Cancelled' ? 'cancelled.' : 'marked no-show.']));
    }

    public function saveTable(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'outlet_id' => ['required', 'string', 'max:36'],
            'table_id' => ['nullable', 'string', 'max:36'],
            'name' => ['required', 'string', 'max:20'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:30'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $name = $this->tables->saveTable($input['outlet_id'], $input);

        return redirect()->route('core2.tables.index', ['outlet' => $input['outlet_id'], 'tab' => 'setup'])
            ->with('success', __('Table :value1 saved.', ['value1' => $name]));
    }
}
