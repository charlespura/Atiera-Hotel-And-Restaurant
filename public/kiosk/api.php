<?php

/**
 * JSON endpoint of the self-service kiosk (docs/kiosk.md). No staff login: every request carries the kiosk's
 * device key (X-Kiosk-Key header), and every change carries the kiosk session's form token (X-CSRF-Token).
 *
 *   GET  ?action=state                 kiosk, menu, cart, room types, settings and a fresh form token
 *   POST action=cart       id, qty, note      set a dish in the cart (0 removes it)
 *   POST action=type       type               Dine-in or Take-out
 *   POST action=rooms      arrival, departure, guests
 *   POST action=order      name, note         send the cart to the restaurant (pay at the counter)
 *   POST action=room       type_id, dates, guests, first_name, last_name, phone, email, requests, consent
 *   POST action=ai         message            the AI helper (Groq), which can only change the cart and the room form
 *   POST action=reset                         start over for the next guest
 */
require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
require_once dirname(__DIR__, 2) . '/app/Core1/Hotel/guest-kiosk.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function guest_kiosk_json(array $body, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$kiosk = guest_kiosk_device((string) ($_SERVER['HTTP_X_KIOSK_KEY'] ?? ''));
if (!$kiosk) {
    guest_kiosk_json(['ok' => false, 'error' => 'This kiosk is not set up or was turned off. Please ask our staff.', 'code' => 'kiosk'], 403);
}
guest_kiosk_touch($kiosk);
// A session belongs to one kiosk. If the key changes (another kiosk link on this screen), start fresh.
if (($_SESSION['kiosk_id'] ?? null) !== $kiosk['kiosk_id']) {
    guest_kiosk_reset();
    $_SESSION['kiosk_id'] = $kiosk['kiosk_id'];
}
$type = guest_kiosk_order_type((string) ($_SESSION['kiosk_type'] ?? 'Take-out'));
$action = hr_in('action');

$cartBody = static function () use (&$type): array {
    return ['cart' => guest_kiosk_cart_view($type), 'order_type' => $type];
};

if (!hr_is_post()) {
    if ($action !== 'state') {
        guest_kiosk_json(['ok' => false, 'error' => 'Unknown request.'], 400);
    }
    $info = site_info();
    $outlet = $kiosk['outlet'];
    guest_kiosk_json(['ok' => true, 'token' => hr_csrf_token(),
        'kiosk' => ['name' => $kiosk['name'], 'takes_food' => $kiosk['takes_food'], 'takes_rooms' => $kiosk['takes_rooms'],
            'enabled' => guest_kiosk_enabled(), 'ai' => guest_kiosk_ai_enabled()],
        'outlet' => $outlet ? ['name' => $outlet['name'], 'open' => qr_outlet_open($outlet), 'hours' => site_hours($outlet)] : null,
        'menu' => $kiosk['takes_food'] ? (static function (): array {
            $menu = guest_kiosk_menu();
            $photos = site_menu_photo_urls(array_column($menu, 'id'));
            return array_map(static fn ($m) => array_diff_key($m, ['code' => 1]) + ['photo' => $photos[$m['id']] ?? null], $menu);
        })() : [],
        'service_charge_rate' => [ 'Dine-in' => sc_applies_to_order('Dine-in') ? sc_rate() : 0, 'Take-out' => sc_applies_to_order('Take-out') ? sc_rate() : 0],
        'hotel' => ['checkin' => $info['checkin'], 'checkout' => $info['checkout'], 'phone' => $info['phone'], 'today' => date('Y-m-d')],
        'room_draft' => $_SESSION['kiosk_room_draft'] ?? null] + $cartBody());
}

$sent = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if ($sent === '' || !hash_equals(hr_csrf_token(), $sent)) {
    guest_kiosk_json(['ok' => false, 'error' => 'The screen was open too long. Please try again.', 'code' => 'token', 'token' => hr_csrf_token()], 419);
}

try {
    switch ($action) {
        case 'cart':
            if (!$kiosk['takes_food']) {
                throw new RuntimeException('This kiosk does not take food orders.');
            }
            guest_kiosk_cart_set(hr_in('id'), (int) hr_in('qty'), isset($_POST['note']) ? hr_in('note') : null);
            guest_kiosk_json(['ok' => true] + $cartBody());

            // no break
        case 'type':
            $type = guest_kiosk_order_type(hr_in('type'));
            $_SESSION['kiosk_type'] = $type;
            guest_kiosk_json(['ok' => true] + $cartBody());

            // no break
        case 'rooms':
            if (!$kiosk['takes_rooms']) {
                throw new RuntimeException('This kiosk does not take room requests.');
            }
            guest_kiosk_json(['ok' => true, 'rooms' => guest_kiosk_rooms(hr_in('arrival'), hr_in('departure'), (int) hr_in('guests'))]);

            // no break
        case 'order':
            if (hr_in('website') !== '') {
                throw new RuntimeException('Your order could not be sent.');
            }
            if (booking_rate_limited('kiosk_order', 20, 600)) {
                throw new RuntimeException('Many orders were sent from this kiosk just now. Please order at the counter.');
            }
            $order = guest_kiosk_place_order($kiosk, $type, hr_in('name'), hr_in('note'));
            guest_kiosk_reset();
            guest_kiosk_json(['ok' => true, 'order' => ['ref_no' => $order['ref_no'], 'type' => $order['order_type'], 'name' => $order['guest_name'],
                'total' => $order['total'], 'outlet' => $kiosk['outlet']['name'],
                'status_url' => hr_absolute_url('/kiosk/status.php?o=' . $order['guest_token'])]] + $cartBody());

            // no break
        case 'room':
            if (hr_in('website') !== '') {
                throw new RuntimeException('Your request could not be sent.');
            }
            if (booking_rate_limited('kiosk_room', 8, 900)) {
                throw new RuntimeException('Many room requests were sent from this kiosk just now. Please ask the front desk.');
            }
            $done = guest_kiosk_request_room($kiosk, $_POST);
            guest_kiosk_reset();
            guest_kiosk_json(['ok' => true, 'request' => $done]);

            // no break
        case 'reset':
            guest_kiosk_reset();
            guest_kiosk_json(['ok' => true] + $cartBody());

            // no break
        case 'ai':
            guest_kiosk_ai_answer($kiosk, $type);
    }
    guest_kiosk_json(['ok' => false, 'error' => 'Unknown request.'], 400);
} catch (mysqli_sql_exception $error) {
    error_log('Kiosk: ' . $error->getMessage());
    guest_kiosk_json(['ok' => false, 'error' => 'Something went wrong. Please try again or ask our staff.'], 500);
} catch (RuntimeException $error) {
    guest_kiosk_json(['ok' => false, 'error' => $error->getMessage()] + $cartBody(), 422);
}

/** The AI helper's answer, with what changed on the screen. Uses ATIERAbot's Groq key and shared limits. */
function guest_kiosk_ai_answer(array $kiosk, string $type): never
{
    if (!guest_kiosk_ai_enabled()) {
        guest_kiosk_json(['ok' => false, 'error' => 'The AI helper is off. You can still order with the buttons.'], 503);
    }
    if (booking_rate_limited('kiosk_ai', 15, 60)) {
        guest_kiosk_json(['ok' => false, 'error' => 'Please wait a moment before asking again.', 'retry_after' => 20], 429);
    }
    if ((int) ($_SESSION['kiosk_ai_retry_at'] ?? 0) > time()) {
        guest_kiosk_json(['ok' => false, 'error' => 'The AI helper is busy. Please use the buttons, or try again shortly.', 'retry_after' => $_SESSION['kiosk_ai_retry_at'] - time()], 429);
    }
    $message = hr_in('message');
    require_once APP_ROOT . '/vendor/autoload.php';
    require_once APP_ROOT . '/app/Services/Chatbot/GroqClient.php';
    require_once APP_ROOT . '/app/Services/Kiosk/KioskAssistant.php';
    Dotenv\Dotenv::createImmutable(APP_ROOT)->safeLoad();
    $apiKey = trim((string) ($_ENV['GROQ_API_CHATBOT'] ?? getenv('GROQ_API_CHATBOT') ?: ''));
    if ($apiKey === '') {
        guest_kiosk_json(['ok' => false, 'error' => 'The AI helper is not set up yet. You can still order with the buttons.'], 503);
    }
    $model = trim((string) ($_ENV['GROQ_KIOSK_MODEL'] ?? getenv('GROQ_KIOSK_MODEL') ?: ($_ENV['GROQ_CHATBOT_MODEL'] ?? getenv('GROQ_CHATBOT_MODEL') ?: 'openai/gpt-oss-120b')));
    $fallback = trim((string) ($_ENV['GROQ_CHATBOT_FALLBACK_MODEL'] ?? getenv('GROQ_CHATBOT_FALLBACK_MODEL') ?: 'openai/gpt-oss-20b'));
    try {
        $client = new GroqClient($apiKey, $model, null, 0, ChatbotProviderBudget::configured($model));
        if ($fallback !== 'none') {
            $client->withFallback($fallback, ChatbotProviderBudget::configured($fallback));
        }
        $assistant = new KioskAssistant($client, $kiosk, $kiosk['takes_food'] ? guest_kiosk_menu() : []);
        $result = $assistant->answer($message, is_array($_SESSION['kiosk_ai'] ?? null) ? $_SESSION['kiosk_ai'] : [], $type);
    } catch (GroqRateLimitException $error) {
        $_SESSION['kiosk_ai_retry_at'] = time() + $error->retryAfter;
        guest_kiosk_json(['ok' => false, 'error' => 'The AI helper is busy right now. Please use the buttons, or try again in ' . $error->retryAfter . ' seconds.', 'retry_after' => $error->retryAfter], 429);
    } catch (RuntimeException $error) {
        $status = $error->getCode() === 400 && !$error instanceof mysqli_sql_exception ? 400 : 503;
        error_log('Kiosk AI: ' . $error->getMessage());
        guest_kiosk_json(['ok' => false, 'error' => $status === 400 ? $error->getMessage() : 'The AI helper could not answer just now. You can still order with the buttons.'], $status);
    }
    $_SESSION['kiosk_ai'] = $result['history'];
    $type = guest_kiosk_order_type((string) ($_SESSION['kiosk_type'] ?? $type));
    guest_kiosk_json(['ok' => true, 'reply' => $result['reply'], 'events' => $result['events'], 'cart' => guest_kiosk_cart_view($type), 'order_type' => $type,
        'room_draft' => $_SESSION['kiosk_room_draft'] ?? null]);
}
