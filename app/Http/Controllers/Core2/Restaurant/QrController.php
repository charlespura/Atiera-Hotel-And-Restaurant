<?php

namespace App\Http\Controllers\Core2\Restaurant;

use App\Core2\Restaurant\QrService;
use App\Support\Db;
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
        private Settings $settings,
    ) {
    }

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');
        $target = route('core2.qr.index', absolute: false);

        return redirect()->away($target . ($query === '' ? '' : '?' . $query), 308);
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
            $outlets = Db::all('SELECT outlet_id, name FROM rest_outlets WHERE is_active = 1 ORDER BY name');
            $outletId = $request->string('outlet')->toString() ?: (string) ($outlets[0]['outlet_id'] ?? '');
            $data = [
                'outlets' => $outlets,
                'outletId' => $outletId,
                'qrEnabled' => (string) $this->settings->get('qr_ordering_enabled', '1') === '1',
                'tables' => $outletId !== '' ? Db::all('SELECT table_id, name, seats, qr_key FROM rest_tables WHERE outlet_id = ? AND is_active = 1 ORDER BY name', [$outletId]) : [],
                'rooms' => Db::all('SELECT room_id, room_no, floor, qr_key FROM hotel_rooms WHERE is_active = 1 ORDER BY floor, room_no'),
            ];
        } elseif ($tab === 'kiosks' && $canCodes) {
            $data = [
                'kiosks' => Db::all(
                    'SELECT k.*, o.name AS outlet_name FROM guest_kiosks k LEFT JOIN rest_outlets o ON o.outlet_id = k.outlet_id ORDER BY k.name',
                ),
                'outlets' => Db::all('SELECT outlet_id, name FROM rest_outlets WHERE is_active = 1 ORDER BY name'),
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
        $orderId = $this->qr->accept((string) $q['qr_order_id'], Me::of($request->user()), (int) ($input['covers'] ?? 1));

        if (!empty($input['open'])) {
            return redirect()->route('core2.pos.index', ['outlet' => $q['outlet_id'], 'order' => $orderId])
                ->with('success', $q['ref_no'] . ' accepted for ' . $q['place'] . ' and sent to the kitchen.');
        }

        return redirect()->route('core2.qr.index', ['tab' => 'incoming'])
            ->with('success', $q['ref_no'] . ' accepted for ' . $q['place'] . ' and sent to the kitchen.');
    }

    public function reject(Request $request, string $qrOrder): RedirectResponse
    {
        Gate::authorize('pos.use');
        $q = $this->qr->find($qrOrder);
        $input = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->qr->reject((string) $q['qr_order_id'], Me::of($request->user()), $input['reason']);

        return redirect()->route('core2.qr.index', ['tab' => 'incoming'])
            ->with('info', $q['ref_no'] . ' rejected. The guest sees your reason on their phone.');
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
            ->with('success', 'New QR code made. Print it and replace the old one: the old code no longer works.');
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
        $name = $this->qr->saveKiosk($kioskId, $isNew, $input['name'], $outletId, (bool) ($input['takes_rooms'] ?? false), (string) $request->user()->user_id);

        return redirect()->route('core2.qr.index', ['tab' => 'kiosks'])
            ->with('success', $isNew ? "$name added. Open its link on the kiosk screen." : "$name saved.");
    }

    public function kioskKey(string $kiosk): RedirectResponse
    {
        $this->authorizeCodes();
        $this->qr->newKioskLink($kiosk);

        return redirect()->route('core2.qr.index', ['tab' => 'kiosks'])
            ->with('success', 'New link made. Open it on the kiosk: the old link no longer works.');
    }

    public function kioskActive(Request $request, string $kiosk): RedirectResponse
    {
        $this->authorizeCodes();
        $input = $request->validate(['on' => ['required', 'boolean']]);
        $on = (bool) $input['on'];
        $this->qr->setKioskActive($kiosk, $on);

        return redirect()->route('core2.qr.index', ['tab' => 'kiosks'])
            ->with('info', $on ? 'Kiosk turned on.' : 'Kiosk turned off: its screen asks guests to see our staff.');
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
            ->with('info', ($setting === 'kiosk_enabled' ? 'Kiosks are ' : 'The AI helper is ') . ($on ? 'on.' : 'off.'));
    }

    private function authorizeCodes(): void
    {
        if (!Gate::allows('table.manage') && !Gate::allows('pos.supervise')) {
            abort(403);
        }
    }
}
