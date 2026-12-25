<?php

namespace App\Http\Controllers\Core2\Restaurant;

use App\Core2\Restaurant\QrService;
use App\Core2\Restaurant\RestaurantQueries;
use App\Models\User;
use App\Support\Lookups;
use App\Support\Me;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** CORE2 QR ordering and self-service kiosks: incoming orders, QR codes, and kiosk management. */
final class QrController
{
    public function __construct(
        private QrService $qr,
        private RestaurantQueries $restaurant,
        private Settings $settings,
    ) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');
        $target = route('core2.qr.index', absolute: false);

        return redirect()->away($target.($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request): Response
    {
        $canTake = Gate::allows('pos.use');
        $canCodes = Gate::allows('table.manage') || Gate::allows('pos.supervise');

        $tabs = [];
        if ($canTake) {
            $pending = $this->qr->pendingCount();
            $tabs['incoming'] = $pending > 0 ? "Incoming ($pending)" : 'Incoming';
        }
        if ($canCodes) {
            $tabs['codes'] = 'QR codes';
            $tabs['kiosks'] = 'Kiosks';
        }
        $requested = $request->string('tab')->toString();
        $tab = isset($tabs[$requested]) ? $requested : (string) array_key_first($tabs);

        $data = [];
        if ($tab === 'codes' && $canCodes) {
            $this->qr->fillMissingKeys();
            $outlets = Lookups::outlets();
            $outletId = $request->string('outlet')->toString() ?: (string) ($outlets[0]['outlet_id'] ?? '');
            $data = [
                'outlets' => $outlets,
                'outletId' => $outletId,
                'qrEnabled' => (string) $this->settings->get('qr_ordering_enabled', '1') === '1',
                'tables' => $outletId !== '' ? $this->restaurant->tableCodes($outletId) : [],
                'rooms' => $this->restaurant->roomCodes(),
            ];
        } elseif ($tab === 'kiosks' && $canCodes) {
            $data = [
                'kiosks' => $this->restaurant->kiosks(),
                'outlets' => Lookups::outlets(),
                'kioskEnabled' => (string) $this->settings->get('kiosk_enabled', '1') === '1',
                'kioskAiEnabled' => (string) $this->settings->get('kiosk_ai_enabled', '1') === '1',
            ];
        } else {
            $data = ['orders' => $this->qr->pendingOrders()];
        }

        return Inertia::render('core2/restaurant/qr', [
            'tabs' => $tabs,
            'tab' => $tab,
            'canTake' => $canTake,
            'canCodes' => $canCodes,
            'data' => $data,
        ]);
    }

    public function accept(Request $request, string $qrOrder): RedirectResponse
    {
        Gate::authorize('pos.use');
        $q = $this->qr->find($qrOrder);
        $input = $request->validate([
            'covers' => ['nullable', 'integer', 'min:1', 'max:60'],
            'open' => ['nullable', 'boolean'],
        ]);
        $orderId = $this->qr->accept((string) $q['qr_order_id'], Me::of(User::signedIn($request)), (int) ($input['covers'] ?? 1));

        if (! empty($input['open'])) {
            return redirect()->route('core2.pos.index', ['outlet' => $q['outlet_id'], 'order' => $orderId])
                ->with('success', __(':value1 accepted for :value2 and sent to the kitchen.', ['value1' => $q['ref_no'], 'value2' => $q['place']]));
        }

        return redirect()->route('core2.qr.index', ['tab' => 'incoming'])
            ->with('success', __(':value1 accepted for :value2 and sent to the kitchen.', ['value1' => $q['ref_no'], 'value2' => $q['place']]));
    }

    public function reject(Request $request, string $qrOrder): RedirectResponse
    {
        Gate::authorize('pos.use');
        $q = $this->qr->find($qrOrder);
        $input = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->qr->reject((string) $q['qr_order_id'], Me::of(User::signedIn($request)), $input['reason']);

        return redirect()->route('core2.qr.index', ['tab' => 'incoming'])
            ->with('info', __(':value1 rejected. The guest sees your reason on their phone.', ['value1' => $q['ref_no']]));
    }

    public function newCode(Request $request): RedirectResponse
    {
        $this->authorizeCodes();
        $input = $request->validate([
            'kind' => ['required', 'string', 'in:room,table'],
            'id' => ['required', 'string', 'max:36'],
            'outlet' => ['nullable', 'string', 'max:36'],
        ]);
        $this->qr->newCode($input['kind'], $input['id']);

        return redirect()->route('core2.qr.index', array_filter(['tab' => 'codes', 'outlet' => $input['outlet'] ?? '']))
            ->with('success', __('New QR code made. Print it and replace the old one: the old code no longer works.'));
    }

    public function toggle(Request $request): RedirectResponse
    {
        $this->authorizeCodes();
        $input = $request->validate(['on' => ['required', 'boolean']]);
        $on = (bool) $input['on'];
        $this->qr->setQrOrdering($on);

        return redirect()->route('core2.qr.index', ['tab' => 'codes'])
            ->with($on ? 'success' : 'info', $on ? 'Guests can order by QR code again.' : 'QR ordering is off. Guests who scan a code are asked to call the staff.');
    }

    public function saveKiosk(Request $request): RedirectResponse
    {
        $this->authorizeCodes();
        $input = $request->validate([
            'kiosk_id' => ['nullable', 'string', 'max:36'],
            'name' => ['required', 'string', 'max:80'],
            'outlet_id' => ['nullable', 'string', 'max:36'],
            'takes_rooms' => ['nullable', 'boolean'],
        ]);
        $kioskId = (string) ($input['kiosk_id'] ?? '');
        $outletId = (string) ($input['outlet_id'] ?? '');
        $this->qr->checkOutlet($outletId);
        $isNew = $kioskId === '';
        $name = $this->qr->saveKiosk($kioskId, $isNew, $input['name'], $outletId, (bool) ($input['takes_rooms'] ?? false), (string) User::signedIn($request)->user_id);

        return redirect()->route('core2.qr.index', ['tab' => 'kiosks'])
            ->with('success', ($isNew ? __(':value1 added. Open its link on the kiosk screen.', ['value1' => $name]) : __(':value1 saved.', ['value1' => $name])));
    }

    public function kioskKey(string $kiosk): RedirectResponse
    {
        $this->authorizeCodes();
        $this->qr->newKioskLink($kiosk);

        return redirect()->route('core2.qr.index', ['tab' => 'kiosks'])
            ->with('success', __('New link made. Open it on the kiosk: the old link no longer works.'));
    }

    public function kioskActive(Request $request, string $kiosk): RedirectResponse
    {
        $this->authorizeCodes();
        $input = $request->validate(['on' => ['required', 'boolean']]);
        $on = (bool) $input['on'];
        $this->qr->setKioskActive($kiosk, $on);

        return redirect()->route('core2.qr.index', ['tab' => 'kiosks'])
            ->with('info', ($on ? __('Kiosk turned on.') : __('Kiosk turned off: its screen asks guests to see our staff.')));
    }

    public function kioskSetting(Request $request): RedirectResponse
    {
        $this->authorizeCodes();
        $input = $request->validate([
            'setting' => ['required', 'string', 'in:kiosk_enabled,kiosk_ai_enabled'],
            'on' => ['required', 'boolean'],
        ]);
        $on = (bool) $input['on'];
        $setting = $this->qr->setKioskSetting($input['setting'], $on);

        return redirect()->route('core2.qr.index', ['tab' => 'kiosks'])
            ->with('info', ($setting === 'kiosk_enabled' ? 'Kiosks are ' : 'The AI helper is ').($on ? 'on.' : 'off.'));
    }

    private function authorizeCodes(): void
    {
        if (! Gate::allows('table.manage') && ! Gate::allows('pos.supervise')) {
            abort(403);
        }
    }
}
