<?php

namespace App\Core1\Booking;

use App\Core2\Restaurant\QrGuestService;
use App\Support\Db;
use App\Support\RateLimit;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The public guest website /booking/ (legacy app/Core1/Hotel/booking.php and site.php): guests are not staff users,
 * no sidebar, no RBAC, its own look (assets/css/site.css, "Hearth"). Page state (flash messages, form tokens,
 * attempt counts) lives in the Laravel session; a signed-in guest account is booking_customer_id there, signed out
 * after 30 minutes without activity.
 */
final class BookingSite
{
    public const MOBILE_HINT = 'Philippine mobile (09171234567 or +639171234567), or + and the country code for a number abroad.';

    public const IDLE_SECONDS = 1800;

    public function __construct(private Settings $settings, private Request $request) {}

    /** @return array<string, mixed> site_info() */
    public function info(): array
    {
        $get = fn (string $key, string $default): string => (string) ($this->settings->get($key, $default) ?? $default);

        return [
            'tagline' => $get('site_tagline', 'Warm stays, honest food.'),
            'intro' => $get('site_intro', ''),
            'highlights' => array_values(array_filter(array_map('trim', explode('|', $get('site_highlights', ''))))),
            'events' => $get('site_events_text', ''),
            'address' => $get('site_address', ''),
            'phone' => $get('site_phone', ''),
            'email' => $get('site_email', ''),
            'sample' => $get('site_info_is_sample', '0') === '1',
            'checkin' => $get('hotel_checkin_time', '14:00'),
            'checkout' => $get('hotel_checkout_time', '12:00'),
            'deposit_nights' => (int) $get('hotel_deposit_nights', '1'),
            'max_party' => max(1, (int) $get('site_table_max_party', '12')),
        ];
    }

    /** hr_flash(): a message shown at the top of the next page. */
    public function flash(string $type, string $message, ?string $link = null): void
    {
        $this->request->session()->push('booking_flash', ['type' => $type, 'message' => $message, 'link' => $link]);
    }

    /** @return list<array{type: string, message: string, link: ?string}> the messages to show now (and forget) */
    public function takeFlashes(): array
    {
        $messages = (array) $this->request->session()->pull('booking_flash', []);

        return array_values(array_map(static fn (array $flash): array => [
            'type' => in_array($flash['type'] ?? '', ['success', 'info', 'warning', 'danger', 'dev'], true) ? $flash['type'] : 'info',
            'message' => (string) ($flash['message'] ?? ''),
            'link' => isset($flash['link']) ? (string) $flash['link'] : null,
        ], $messages));
    }

    /**
     * booking_rate_limited(): $max attempts per $seconds for $key, per browser session and per address in the database
     * (a script that drops its cookie gets a new session every time). Many guests share one address (hotel Wi-Fi), so
     * the address may make four times as many attempts.
     */
    public function rateLimited(string $key, int $max = 5, int $seconds = 600): bool
    {
        $now = time();
        $session = $this->request->session();
        $hits = array_values(array_filter((array) $session->get('booking_rate.'.$key, []), static fn ($t) => $t > $now - $seconds));
        $hits[] = $now;
        $session->put('booking_rate.'.$key, $hits);

        return count($hits) > $max || RateLimit::hit('booking_'.$key, $max * 4, $seconds, $this->request->server->getString('REMOTE_ADDR'));
    }

    /** booking_mobile_normalize(): +639XXXXXXXXX for Philippine mobiles, + and 8 to 15 digits abroad, or null. */
    public static function mobile(string $phone): ?string
    {
        $phone = (string) preg_replace('/[\s\-().]/', '', $phone);
        if (preg_match('/^09\d{9}$/D', $phone)) {
            return '+63'.substr($phone, 1);
        }
        if (str_starts_with($phone, '+63')) {
            return preg_match('/^\+639\d{9}$/D', $phone) ? $phone : null;
        }

        return preg_match('/^\+[1-9]\d{7,14}$/D', $phone) ? $phone : null;
    }

    /** booking_mobile_attrs() */
    public static function mobileAttrs(): string
    {
        return 'type="tel" maxlength="16" pattern="09[0-9]{9}|\+639[0-9]{9}|\+(?!63)[1-9][0-9]{7,14}"'
            .' title="'.e(self::MOBILE_HINT).'" placeholder="09171234567" autocomplete="tel" inputmode="tel" data-mobile';
    }

    /** @return array<string, mixed>|null booking_customer(): the verified guest account signed in to this session */
    public function customer(): ?array
    {
        $session = $this->request->session();
        $id = $session->get('booking_customer_id');
        if (! is_string($id) || $id === '') {
            return null;
        }
        if (now()->getTimestamp() - (int) $session->get('booking_customer_last_activity', now()->getTimestamp()) > self::IDLE_SECONDS) {
            $session->forget(['booking_customer_id', 'booking_customer_last_activity']);
            $session->migrate(true);
            $this->flash('info', 'You were signed out after 30 minutes without activity. Sign in again to continue.');

            return null;
        }
        $customer = Db::one('SELECT customer_id, email, first_name, last_name, phone, email_verified_at FROM booking_customers WHERE customer_id = ?', [$id]);
        if (! $customer || empty($customer['email_verified_at'])) {
            $session->forget(['booking_customer_id', 'booking_customer_last_activity']);

            return null;
        }
        $session->put('booking_customer_last_activity', now()->getTimestamp());

        return $customer;
    }

    private const SAMPLE_ROOM_PHOTOS = [
        'suite' => ['room-suite-1.jpg', 'room-suite-2.jpg'],
        'deluxe' => ['room-deluxe-1.jpg', 'room-deluxe-2.jpg'],
        'standard' => ['room-standard-1.jpg', 'room-standard-2.jpg'],
    ];

    /** @return list<array<string, mixed>> site_photos(): one owner's photos in order, with their URL */
    public static function photos(string $ownerType, string $ownerId): array
    {
        return array_map(static fn (array $r): array => $r + ['url' => QrGuestService::photoUrl((string) $r['file'])],
            Db::all('SELECT photo_id, file, caption FROM site_photos WHERE owner_type = ? AND owner_id = ? ORDER BY sort_order, created_at', [$ownerType, $ownerId]));
    }

    /**
     * @param  array<string, mixed>  $type
     * @return list<array<string, mixed>> site_room_photos(): a room type's photos, or sample photos picked by its name
     */
    public static function roomPhotos(array $type): array
    {
        if ($photos = self::photos('room_type', (string) $type['type_id'])) {
            return $photos;
        }
        $name = mb_strtolower($type['name'].' '.($type['code'] ?? ''));
        $set = str_contains($name, 'suite') ? 'suite' : (str_contains($name, 'deluxe') || str_contains($name, 'family') ? 'deluxe' : 'standard');

        return array_map(static fn (string $f): array => ['photo_id' => null, 'file' => "asset:$f", 'caption' => $type['name'],
            'url' => QrGuestService::photoUrl("asset:$f"), 'sample' => true], self::SAMPLE_ROOM_PHOTOS[$set]);
    }

    /** @return list<array<string, mixed>> site_outlets(): outlets shown on the website, with their photos */
    public static function outlets(): array
    {
        return array_map(static fn (array $o): array => $o + ['photos' => self::photos('outlet', (string) $o['outlet_id'])],
            Db::all('SELECT * FROM rest_outlets WHERE is_active = 1 AND show_online = 1 ORDER BY takes_bookings DESC, name'));
    }

    /** hr_send_mail(): one HTML email; false (and logged) when it cannot be sent. */
    public static function mail(string $to, string $subject, string $html): bool
    {
        try {
            Mail::html($html, static function ($message) use ($to, $subject): void {
                $message->to($to)->subject($subject);
            });

            return true;
        } catch (Throwable $error) {
            Log::error('Guest website email could not be sent: '.$error->getMessage());

            return false;
        }
    }

    /** booking_customer_send_link(): account links; local development shows the link on screen instead of mailing it. */
    public function sendLink(string $to, string $subject, string $intro, string $buttonLabel, string $url): bool
    {
        if (app()->environment('local')) {
            Log::info("Local guest account email to $to ($subject): $url");
            $this->flash('dev', "Local development: use this link for $to:", $url);

            return true;
        }
        $html = '<p>'.e($intro).'</p><p><a href="'.e($url).'" style="display:inline-block;padding:10px 18px;background:#315b99;color:#fff;border-radius:8px;text-decoration:none">'
            .e($buttonLabel).'</a></p><p style="color:#68758b;font-size:13px">'.e($url).'</p>';
        if (self::mail($to, $subject, $html)) {
            return true;
        }
        Log::error("Guest account email could not be sent to $to ($subject).");
        $this->flash('warning', 'We could not send that email right now. Please contact ATIERA for help.');

        return false;
    }

    /** @param array{customer_id: string, email: string, first_name: string} $customer a single-use verification link (one day) */
    public function sendVerification(array $customer): void
    {
        $token = bin2hex(random_bytes(32));
        Db::exec('UPDATE booking_customers SET verify_token_hash = ?, verify_expires_at = ? WHERE customer_id = ?',
            [hash('sha256', $token), now()->addDay()->format('Y-m-d H:i:s'), $customer['customer_id']]);
        $this->sendLink($customer['email'], 'Verify your ATIERA guest account',
            'Hi '.$customer['first_name'].', confirm your email address to finish creating your guest account. If you did not create this account, ignore this email.',
            'Verify email', url('/booking/account.php?action=verify&token='.$token));
    }

    /** Sign this browser in to a guest account (a new session id first). */
    public function signIn(string $customerId): void
    {
        $session = $this->request->session();
        $session->regenerate(true);
        $session->put('booking_customer_id', $customerId);
        $session->put('booking_customer_last_activity', now()->getTimestamp());
    }

    /** booking_asset(): a public file's URL with its modified time, so browsers pick up changes. */
    public static function asset(string $path): string
    {
        $file = public_path(ltrim($path, '/'));

        return asset(ltrim($path, '/')).'?v='.(is_file($file) ? filemtime($file) : 1);
    }

    /**
     * @param array<string, mixed> $outlet site_table_slots(): half-hour times from opening to one hour before closing
     * @return list<string>
     */
    public static function tableSlots(array $outlet): array
    {
        if (! $outlet['opens_at'] || ! $outlet['closes_at']) {
            return [];
        }
        $open = strtotime('2000-01-01 '.$outlet['opens_at']);
        $close = strtotime('2000-01-01 '.$outlet['closes_at']);
        $slots = [];
        for ($t = (int) ceil($open / 1800) * 1800; $t <= $close - 3600; $t += 1800) {
            $slots[] = date('H:i', $t);
        }

        return $slots;
    }

    /** @param array<string, mixed> $outlet site_hours(): "6:30 AM – 10:00 PM", or "Open 24 hours" */
    public static function hours(array $outlet): string
    {
        if (! $outlet['opens_at'] || ! $outlet['closes_at']) {
            return '';
        }
        if ($outlet['opens_at'] === '00:00:00' && $outlet['closes_at'] >= '23:59:00') {
            return 'Open 24 hours';
        }
        $close = $outlet['closes_at'] >= '23:59:00' ? 'midnight' : date('g:i A', (int) strtotime((string) $outlet['closes_at']));

        return date('g:i A', (int) strtotime((string) $outlet['opens_at'])).' – '.$close;
    }
}
