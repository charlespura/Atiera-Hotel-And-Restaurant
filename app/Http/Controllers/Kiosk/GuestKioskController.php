<?php

namespace App\Http\Controllers\Kiosk;

use App\Core1\Booking\BookingSite;
use App\Core1\Booking\GuestKiosk;
use App\Core2\Restaurant\QrGuestService;
use App\Exceptions\RuleViolation;
use App\Hr4\Payroll\ServiceChargeRules;
use App\Http\Controllers\Booking\BookingPage;
use App\Http\Controllers\StandalonePage;
use App\Services\Chatbot\ChatbotProviderBudget;
use App\Services\Chatbot\GroqClient;
use App\Services\Chatbot\GroqRateLimitException;
use App\Services\Kiosk\KioskAssistant;
use App\Support\Db;
use App\Support\Format;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * The self-service kiosk (legacy public/kiosk/: index.php, api.php, status.php; docs/kiosk.md). No staff login:
 * every API request carries the kiosk's device key (X-Kiosk-Key) and every change the kiosk session's form token
 * (X-CSRF-Token, checked here so an expired screen gets the legacy {code: token} answer and a fresh token).
 */
final class GuestKioskController
{
    /** GET /kiosk/: the full-screen page; the React kiosk reads api.php. */
    public function page(): \Symfony\Component\HttpFoundation\Response
    {
        $response = StandalonePage::render('kiosk/guest', 'standalone.kiosk', [
            'api' => url('/kiosk/api.php'), 'logo' => asset('picture/logo2.png'), 'brand' => BookingSite::asset('picture/logo.png'),
        ]);
        $response->headers->add(['X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'no-referrer']);

        return $response;
    }

    /** GET /kiosk/status.php?o=<guest_token>: a kiosk food order on the guest's own phone. */
    public function status(Request $request, QrGuestService $qr): \Symfony\Component\HttpFoundation\Response
    {
        $token = QrGuestService::cleanKey($request->input('o'));
        $order = $token !== '' ? Db::one('SELECT q.*, o.name AS outlet FROM rest_qr_orders q JOIN rest_outlets o ON o.outlet_id = q.outlet_id
                                           WHERE q.guest_token = ? AND q.kiosk_id IS NOT NULL', [$token]) : null;
        $status = $order ? $qr->guestStatus($order) : null;

        return BookingPage::render('kiosk-status', [
            'order' => $order ? [
                'order_type' => $order['order_type'], 'outlet' => $order['outlet'], 'ref_no' => $order['ref_no'], 'guest_name' => $order['guest_name'],
                'sent_text' => date('g:i A', (int) strtotime($order['created_at'])), 'reject_reason' => $order['reject_reason'],
            ] : null,
            'status' => $status ? [
                'step' => $status['step'], 'label' => $status['label'],
                'lines' => array_map(static fn (array $l): array => [
                    'qty' => (int) $l['qty'], 'name' => $l['name'], 'notes' => $l['notes'], 'void' => ($l['kitchen_status'] ?? '') === 'Void',
                    'total_text' => Format::money((float) $l['qty'] * (float) $l['unit_price']),
                ], $status['lines']),
            ] : null,
            'steps' => ['Received', 'Preparing', 'Ready', $order && $order['order_type'] === 'Take-out' ? 'Picked up' : 'Served'],
        ]);
    }

    /** GET|POST /kiosk/api.php */
    public function api(Request $request, GuestKiosk $kiosks, BookingSite $site, ServiceChargeRules $serviceCharge): JsonResponse
    {
        $session = $request->session();
        $kiosk = $kiosks->device((string) $request->header('X-Kiosk-Key', ''));
        if (! $kiosk) {
            return $this->json(['ok' => false, 'error' => 'This kiosk is not set up or was turned off. Please ask our staff.', 'code' => 'kiosk'], 403);
        }
        $kiosks->touch($kiosk);
        // A session belongs to one kiosk. If the key changes (another kiosk link on this screen), start fresh.
        if ($session->get('kiosk_id') !== $kiosk['kiosk_id']) {
            $kiosks->reset();
            $session->put('kiosk_id', $kiosk['kiosk_id']);
        }
        $type = GuestKiosk::orderType((string) $session->get('kiosk_type', 'Take-out'));
        $in = fn (string $key): string => is_scalar($value = $request->input($key)) ? trim((string) $value) : '';
        $action = $in('action');
        // By reference, as before: after action=type the reply shows the new order type.
        $cartBody = function () use (&$type, $kiosks): array {
            return ['cart' => $kiosks->cartView($type), 'order_type' => $type];
        };

        if (! $request->isMethod('post')) {
            if ($action !== 'state') {
                return $this->json(['ok' => false, 'error' => 'Unknown request.'], 400);
            }
            $info = $site->info();
            $outlet = $kiosk['outlet'];
            $menu = [];
            if ($kiosk['takes_food']) {
                $menu = $kiosks->menu();
                $photos = QrGuestService::menuPhotoUrls(array_column($menu, 'id'));
                $menu = array_map(static fn ($m) => array_diff_key($m, ['code' => 1]) + ['photo' => $photos[$m['id']] ?? null], $menu);
            }
            $rate = static fn (string $orderType): float => $serviceCharge->rate() > 0 && in_array($orderType, $serviceCharge->orderTypes(), true) ? $serviceCharge->rate() : 0;

            return $this->json(['ok' => true, 'token' => csrf_token(),
                'kiosk' => ['name' => $kiosk['name'], 'takes_food' => $kiosk['takes_food'], 'takes_rooms' => $kiosk['takes_rooms'],
                    'enabled' => $kiosks->enabled(), 'ai' => $kiosks->aiEnabled()],
                'outlet' => $outlet ? ['name' => $outlet['name'], 'open' => QrGuestService::outletOpen($outlet), 'hours' => BookingSite::hours($outlet)] : null,
                'menu' => $menu,
                'service_charge_rate' => ['Dine-in' => $rate('Dine-in'), 'Take-out' => $rate('Take-out')],
                'hotel' => ['checkin' => $info['checkin'], 'checkout' => $info['checkout'], 'phone' => $info['phone'], 'today' => date('Y-m-d')],
                'room_draft' => $session->get('kiosk_room_draft')] + $cartBody());
        }

        $sent = (string) $request->header('X-CSRF-Token', '');
        if ($sent === '' || ! hash_equals(csrf_token(), $sent)) {
            return $this->json(['ok' => false, 'error' => 'The screen was open too long. Please try again.', 'code' => 'token', 'token' => csrf_token()], 419);
        }

        try {
            switch ($action) {
                case 'cart':
                    if (! $kiosk['takes_food']) {
                        throw new RuleViolation('This kiosk does not take food orders.');
                    }
                    $kiosks->cartSet($in('id'), (int) $in('qty'), $request->has('note') ? $in('note') : null);

                    return $this->json(['ok' => true] + $cartBody());
                case 'type':
                    $type = GuestKiosk::orderType($in('type'));
                    $session->put('kiosk_type', $type);

                    return $this->json(['ok' => true] + $cartBody());
                case 'rooms':
                    if (! $kiosk['takes_rooms']) {
                        throw new RuleViolation('This kiosk does not take room requests.');
                    }

                    return $this->json(['ok' => true, 'rooms' => $kiosks->rooms($in('arrival'), $in('departure'), (int) $in('guests'))]);
                case 'order':
                    if ($in('website') !== '') {
                        throw new RuleViolation('Your order could not be sent.');
                    }
                    if ($site->rateLimited('kiosk_order', 20, 600)) {
                        throw new RuleViolation('Many orders were sent from this kiosk just now. Please order at the counter.');
                    }
                    $order = $kiosks->placeOrder($kiosk, $type, $in('name'), $in('note'));
                    $kiosks->reset();

                    return $this->json(['ok' => true, 'order' => ['ref_no' => $order['ref_no'], 'type' => $order['order_type'], 'name' => $order['guest_name'],
                        'total' => $order['total'], 'outlet' => $kiosk['outlet']['name'], 'status_url' => url('/kiosk/status.php?o='.$order['guest_token'])]] + $cartBody());
                case 'room':
                    if ($in('website') !== '') {
                        throw new RuleViolation('Your request could not be sent.');
                    }
                    if ($site->rateLimited('kiosk_room', 8, 900)) {
                        throw new RuleViolation('Many room requests were sent from this kiosk just now. Please ask the front desk.');
                    }
                    $done = $kiosks->requestRoom($kiosk, $request->all());
                    $kiosks->reset();

                    return $this->json(['ok' => true, 'request' => $done]);
                case 'reset':
                    $kiosks->reset();

                    return $this->json(['ok' => true] + $cartBody());
                case 'ai':
                    return $this->ai($request, $kiosks, $site, $kiosk, $type, $in('message'));
            }

            return $this->json(['ok' => false, 'error' => 'Unknown request.'], 400);
        } catch (RuleViolation $error) {
            return $this->json(['ok' => false, 'error' => $error->getMessage()] + $cartBody(), 422);
        } catch (Throwable $error) {
            Log::error('Kiosk: '.$error->getMessage());

            return $this->json(['ok' => false, 'error' => 'Something went wrong. Please try again or ask our staff.'], 500);
        }
    }

    /** The AI helper's answer, with what changed on the screen. Uses ATIERAbot's Groq key and shared limits. */
    private function ai(Request $request, GuestKiosk $kiosks, BookingSite $site, array $kiosk, string $type, string $message): JsonResponse
    {
        $session = $request->session();
        if (! $kiosks->aiEnabled()) {
            return $this->json(['ok' => false, 'error' => 'The AI helper is off. You can still order with the buttons.'], 503);
        }
        if ($site->rateLimited('kiosk_ai', 15, 60)) {
            return $this->json(['ok' => false, 'error' => 'Please wait a moment before asking again.', 'retry_after' => 20], 429);
        }
        if ((int) $session->get('kiosk_ai_retry_at', 0) > time()) {
            return $this->json(['ok' => false, 'error' => 'The AI helper is busy. Please use the buttons, or try again shortly.',
                'retry_after' => (int) $session->get('kiosk_ai_retry_at') - time()], 429);
        }
        $apiKey = trim((string) config('services.groq.key', ''));
        if ($apiKey === '') {
            return $this->json(['ok' => false, 'error' => 'The AI helper is not set up yet. You can still order with the buttons.'], 503);
        }
        $model = trim((string) (config('services.groq.kiosk_model') ?: config('services.groq.chatbot_model', 'openai/gpt-oss-120b')));
        $fallback = trim((string) config('services.groq.fallback_model', 'openai/gpt-oss-20b'));
        try {
            $client = new GroqClient($apiKey, $model, null, 0, ChatbotProviderBudget::configured($model));
            if ($fallback !== 'none') {
                $client->withFallback($fallback, ChatbotProviderBudget::configured($fallback));
            }
            $assistant = new KioskAssistant($client, $kiosk, $kiosk['takes_food'] ? $kiosks->menu() : [], $kiosks);
            $result = $assistant->answer($message, is_array($session->get('kiosk_ai')) ? $session->get('kiosk_ai') : [], $type);
        } catch (GroqRateLimitException $error) {
            $session->put('kiosk_ai_retry_at', time() + $error->retryAfter);

            return $this->json(['ok' => false, 'error' => 'The AI helper is busy right now. Please use the buttons, or try again in '.$error->retryAfter.' seconds.',
                'retry_after' => $error->retryAfter], 429);
        } catch (RuntimeException $error) {
            $status = $error->getCode() === 400 && ! $error instanceof QueryException ? 400 : 503;
            Log::error('Kiosk AI: '.$error->getMessage());

            return $this->json(['ok' => false, 'error' => $status === 400 ? $error->getMessage() : 'The AI helper could not answer just now. You can still order with the buttons.'], $status);
        }
        $session->put('kiosk_ai', $result['history']);
        $type = GuestKiosk::orderType((string) $session->get('kiosk_type', $type));

        return $this->json(['ok' => true, 'reply' => $result['reply'], 'events' => $result['events'], 'cart' => $kiosks->cartView($type), 'order_type' => $type,
            'room_draft' => $session->get('kiosk_room_draft')]);
    }

    /** @param array<string, mixed> $body */
    private function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status, ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
