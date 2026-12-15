<?php

namespace App\Http\Controllers\Booking;

use App\Core1\Booking\BookingSite;
use App\Core2\Restaurant\QrGuestService;
use App\Exceptions\RuleViolation;
use App\Hr4\Payroll\ServiceChargeRules;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * QR ordering for guests (legacy public/booking/order.php, no staff login): digital room service and QR table
 * ordering. ?k=<qr_key> shows the menu and cart (a room first asks for the checked-in guest's last name, once per
 * visit); ?k=<qr_key>&o=<token> shows one order's status. Nothing is paid here.
 */
final class OrderController
{
    private const BASE = '/booking/order.php';

    public function __invoke(Request $request, BookingSite $site, QrGuestService $qr, AuditTrail $audit): Response|RedirectResponse
    {
        $session = $request->session();
        $key = QrGuestService::cleanKey($request->input('k'));
        $target = $key !== '' ? $qr->target($key) : null;
        $stayId = $target && $target['kind'] === 'room' ? $session->get('qr_stay.'.$key) : null;
        if ($target && $target['kind'] === 'room' && $stayId) {
            $stay = $qr->roomStay((string) $target['room_id']);
            if (! $stay || $stay['reservation_id'] !== $stayId) {
                $session->forget('qr_stay.'.$key); // checked out, or another guest's stay now
                $stayId = null;
            }
        }

        if ($request->isMethod('post')) {
            $in = fn (string $field): string => is_string($value = $request->input($field)) ? $value : '';
            $action = $in('action');
            $back = ['k' => $key];
            try {
                if (! $target) {
                    throw new RuleViolation('This QR code is not valid any more. Please ask our staff.');
                }
                if ($action === 'verify') {
                    if ($site->rateLimited('qr_verify', 5, 600)) {
                        throw new RuleViolation('Too many tries. Please wait a few minutes or call the front desk.');
                    }
                    $stay = $target['kind'] === 'room' ? $qr->roomStay((string) $target['room_id']) : null;
                    if (! $stay || ! QrGuestService::sameLastName($in('last_name'), (string) $stay['last_name'])) {
                        throw new RuleViolation('That last name does not match the guest checked in to '.$target['label'].'.');
                    }
                    $session->regenerate();
                    $session->put('qr_stay.'.$key, $stay['reservation_id']);
                    $site->flash('success', 'Welcome, '.$stay['first_name'].'. What would you like?');
                } elseif ($action === 'order') {
                    if ($in('website') !== '') {
                        throw new RuleViolation('Your order could not be sent.');
                    }
                    if ($site->rateLimited('qr_order', 6, 600)) {
                        throw new RuleViolation('Too many orders in a short time. Please wait a few minutes or ask our staff.');
                    }
                    if ($target['kind'] === 'room' && ! $stayId) {
                        throw new RuleViolation('Please confirm your last name first.');
                    }
                    $qty = is_array($request->input('qty')) ? $request->input('qty') : [];
                    $notes = is_array($request->input('notes')) ? $request->input('notes') : [];
                    $order = $qr->placeOrder($target, $qr->cartLines($qty, $notes), $in('guest_name'), $in('note'), $stayId);
                    $mine = (array) $session->get('qr_mine.'.$key, []);
                    $mine[] = $order['guest_token'];
                    $session->put('qr_mine.'.$key, array_slice($mine, -10));
                    $back['o'] = $order['guest_token'];
                } elseif ($action === 'cancel') {
                    $token = QrGuestService::cleanKey($request->input('o'));
                    $back['o'] = $token;
                    if (! Db::exec("UPDATE rest_qr_orders SET status = 'Cancelled', handled_at = ? WHERE guest_token = ? AND status = 'Pending'", [now(), $token])) {
                        throw new RuleViolation('The restaurant already took this order. Please ask our staff to change it.');
                    }
                    $audit->log('core2.qr_order.cancel', ['token_tail' => substr($token, -6)]);
                    $site->flash('info', 'Your order was cancelled.');
                }
            } catch (RuleViolation $error) {
                $site->flash('danger', $error->getMessage());
            }

            return redirect(self::BASE.'?'.http_build_query($back));
        }

        $token = QrGuestService::cleanKey($request->query('o'));
        $mine = $target && $token !== ''
            ? Db::one('SELECT * FROM rest_qr_orders WHERE guest_token = ? AND (table_id = ? OR room_id = ?)', [$token, $target['table_id'] ?? '', $target['room_id'] ?? ''])
            : null;
        $type = $target && $target['kind'] === 'room' ? 'Room service' : 'Dine-in';
        $recent = [];
        if ($target) {
            $tokens = array_values(array_filter((array) $session->get('qr_mine.'.$key, []), static fn ($t) => QrGuestService::cleanKey($t) !== ''));
            if ($tokens) {
                $recent = Db::all('SELECT * FROM rest_qr_orders WHERE guest_token IN ('.implode(', ', array_fill(0, count($tokens), '?')).') ORDER BY created_at DESC', $tokens);
            }
        }
        $status = $mine ? $qr->guestStatus($mine) : null;
        $menu = $target && ! $mine && ! ($target['kind'] === 'room' && ! $stayId) ? $qr->menu() : [];

        $scRate = $qr->serviceChargeApplies($type) ? app(ServiceChargeRules::class)->rate() : 0.0;
        $photos = QrGuestService::menuPhotoUrls(array_column($status ? $status['lines'] : array_merge([], ...array_values($menu)), 'menu_item_id'));
        $state = match (true) {
            ! $target || ! $qr->enabled() => 'unavailable',
            (bool) $mine => 'status',
            $target['kind'] === 'room' && ! $stayId => 'verify',
            default => 'menu',
        };

        return BookingPage::render('order', [
            'state' => $state,
            'paused' => (bool) $target,
            'qrKey' => $key,
            'token' => $token,
            'target' => $target ? ['label' => $target['label'], 'kind' => $target['kind'], 'outlet_name' => $target['outlet']['name']] : null,
            'hours' => $target ? BookingSite::hours($target['outlet']) : '',
            'open' => $target ? QrGuestService::outletOpen($target['outlet']) : false,
            'type' => $type,
            'scPercent' => $scRate > 0 ? rtrim(rtrim(number_format($scRate * 100, 2), '0'), '.') : null,
            'scRate' => $scRate,
            'steps' => $type === 'Room service' ? ['Received', 'Preparing', 'On the way', 'Delivered'] : ['Received', 'Preparing', 'Ready', 'Served'],
            'mine' => $mine ? ['ref_no' => $mine['ref_no'], 'status' => $mine['status'], 'sent_text' => date('g:i A', (int) strtotime($mine['created_at'])), 'reject_reason' => $mine['reject_reason']] : null,
            'status' => $status ? [
                'step' => $status['step'], 'label' => $status['label'],
                'lines' => array_map(static fn (array $l): array => [
                    'qty' => (int) $l['qty'], 'name' => $l['name'], 'notes' => $l['notes'], 'void' => ($l['kitchen_status'] ?? '') === 'Void',
                    'total_text' => Format::money((float) $l['qty'] * (float) $l['unit_price']), 'photo' => $photos[$l['menu_item_id'] ?? ''] ?? null,
                ], $status['lines']),
            ] : null,
            'recent' => array_map(static function (array $r) use ($qr): array {
                $s = $qr->guestStatus($r);

                return ['ref_no' => $r['ref_no'], 'tone' => $s['tone'], 'label' => strtok($s['label'], '·'), 'token' => $r['guest_token']];
            }, $recent),
            'menu' => array_map(static fn (array $items): array => ['category' => $items[0]['category'], 'items' => array_map(static fn (array $i): array => [
                'id' => $i['menu_item_id'], 'name' => $i['name'], 'description' => $i['description'], 'price' => (float) $i['price'],
                'price_text' => Format::money($i['price']), 'photo' => $photos[$i['menu_item_id']] ?? null,
            ], $items)], array_values($menu)),
            'maxQty' => QrGuestService::MAX_QTY,
        ]);
    }
}
