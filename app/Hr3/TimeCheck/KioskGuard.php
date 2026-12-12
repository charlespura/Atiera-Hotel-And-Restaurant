<?php

namespace App\Hr3\TimeCheck;

use App\Support\Db;
use App\Support\Settings;
use Illuminate\Http\Request;
use Throwable;

/**
 * Where clock-in may happen (legacy app/Hr3/TimeCheck/kiosk.php). A location alone can be faked, so three checks:
 *   1. Registered kiosk  once any kiosk is registered (and attendance_kiosk_only = 1), only a registered, not revoked
 *                        kiosk browser (cookie atiera_kiosk, only its SHA-256 is stored).
 *   2. Office network    erp_settings attendance_office_ips (IPs or CIDR ranges) when set.
 *   3. Location          the browser's position inside an office radius, checked less than GEO_MINUTES ago.
 * The client address is REMOTE_ADDR: forwarded headers are sent by the client and could name any address.
 */
final class KioskGuard
{
    public const COOKIE = 'atiera_kiosk';

    public const GEO_MINUTES = 15;

    public function __construct(private OfficeLocationService $offices, private Settings $settings) {}

    public static function clientIp(Request $request): string
    {
        return (string) $request->server('REMOTE_ADDR', '');
    }

    /** @return array<string, mixed>|null kiosk_current(): the active registered kiosk this browser is */
    public function current(Request $request): ?array
    {
        try {
            return $this->offices->currentKiosk((string) $request->cookie(self::COOKIE, ''), self::clientIp($request));
        } catch (Throwable) {
            return null;
        }
    }

    /** kiosk_required(): the setting is on and a kiosk is registered. */
    public function required(): bool
    {
        try {
            return (float) $this->settings->get('attendance_kiosk_only', 1) >= 1
                && (bool) Db::val('SELECT 1 FROM kiosk_devices WHERE revoked_at IS NULL LIMIT 1');
        } catch (Throwable) {
            return false; // the kiosk table is not installed yet: the location check still applies
        }
    }

    /** kiosk_ip_in(): $ip is one of the comma-separated IPs or CIDR ranges in $list (empty list = no rule). */
    public static function ipIn(string $ip, string $list): bool
    {
        $list = trim($list);
        if ($list === '') {
            return true;
        }
        $address = @inet_pton($ip);
        if ($address === false) {
            return false;
        }
        foreach (preg_split('/[\s,]+/', $list) ?: [] as $entry) {
            if ($entry === '') {
                continue;
            }
            [$network, $bits] = array_pad(explode('/', $entry, 2), 2, null);
            $net = @inet_pton((string) $network);
            if ($net === false || strlen($net) !== strlen($address)) {
                continue;
            }
            $bits = $bits === null ? strlen($net) * 8 : max(0, min(strlen($net) * 8, (int) $bits));
            $bytes = intdiv($bits, 8);
            $rest = $bits % 8;
            if (substr($address, 0, $bytes) !== substr($net, 0, $bytes)) {
                continue;
            }
            if ($rest === 0 || ((ord($address[$bytes]) ^ ord($net[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0) {
                return true;
            }
        }

        return false;
    }

    /** kiosk_problem(): why this browser may not clock in now, or null. */
    public function problem(Request $request): ?string
    {
        if ($this->required() && ! $this->current($request)) {
            return 'This device is not a registered ATIERA kiosk. Clock in at the kiosk, or ask HR to register this device.';
        }
        try {
            $ips = $this->offices->officeIps();
        } catch (Throwable) {
            $ips = '';
        }
        if (! self::ipIn(self::clientIp($request), $ips)) {
            return 'Clock-in works only on the office network.';
        }
        $session = $request->session();
        if ($session->get('geo_allowed') !== true || (int) $session->get('geo_checked_at', 0) < time() - self::GEO_MINUTES * 60) {
            return 'Location verification required.';
        }

        return null;
    }
}
