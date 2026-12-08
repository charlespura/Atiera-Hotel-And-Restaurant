<?php

/**
 * Where clock-in may happen (public/hr3/time-check/clockin-python.php, verify-python.php, geo-location.php).
 *
 * The phone or browser reports its own location, so a location alone can be faked. Three checks together:
 *   1. Registered kiosk  HR registers the kiosk browser once (Time & Attendance → Set Office Location → Kiosk
 *                        devices). It gets a secret cookie; only its SHA-256 is stored. Once at least one kiosk is
 *                        registered (and payroll setting attendance_kiosk_only = 1), clock-in works only on a
 *                        registered, not revoked kiosk.
 *   2. Office network    optional: erp_settings attendance_office_ips (IP addresses or CIDR ranges, comma
 *                        separated). When set, clock-in works only from those addresses.
 *   3. Location          the browser's position inside an office radius, checked at most KIOSK_GEO_MINUTES ago
 *                        (no longer valid for the whole browser session), with a believable accuracy.
 */
require_once dirname(__DIR__, 2) . '/Support/system/hr.php';

const KIOSK_COOKIE = 'atiera_kiosk';
const KIOSK_GEO_MINUTES = 15;

function kiosk_hash(string $token): string
{
    return hash('sha256', $token);
}

/** The active registered kiosk this browser is, or null. */
function kiosk_current(): ?array
{
    $token = (string) ($_COOKIE[KIOSK_COOKIE] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    try {
        $device = hr_one('SELECT * FROM kiosk_devices WHERE token_hash = ? AND revoked_at IS NULL', [kiosk_hash($token)]);
    } catch (Throwable $error) {
        return null;
    }
    if ($device && (empty($device['last_used_at']) || strtotime($device['last_used_at']) < time() - 300)) {
        hr_exec('UPDATE kiosk_devices SET last_used_at = NOW(), last_ip = ? WHERE device_id = ?', [kiosk_client_ip(), $device['device_id']]);
    }
    return $device ?: null;
}

/** True when clock-in must come from a registered kiosk: the setting is on and a kiosk is registered. */
function kiosk_required(): bool
{
    try {
        return hr_setting('attendance_kiosk_only', 1) >= 1 && (bool) hr_val('SELECT 1 FROM kiosk_devices WHERE revoked_at IS NULL LIMIT 1');
    } catch (Throwable $error) {
        return false; // the kiosk table is not installed yet (migration 20261217): the location check still applies
    }
}

/** The address the request came from (REMOTE_ADDR: forwarded headers are not trusted, anyone can send them). */
function kiosk_client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

/** True when $ip is one of the comma-separated IPs or CIDR ranges in $list (empty list = no rule). */
function kiosk_ip_in(string $ip, string $list): bool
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
        $net = @inet_pton($network);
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

function kiosk_office_ips(): string
{
    try {
        return (string) (hr_val("SELECT value FROM erp_settings WHERE setting_key = 'attendance_office_ips'") ?? '');
    } catch (Throwable $error) {
        return '';
    }
}

/** Why this browser may not clock in now (registered kiosk, office network, fresh location), or null. */
function kiosk_problem(array $session): ?string
{
    if (kiosk_required() && !kiosk_current()) {
        return 'This device is not a registered ATIERA kiosk. Clock in at the kiosk, or ask HR to register this device.';
    }
    if (!kiosk_ip_in(kiosk_client_ip(), kiosk_office_ips())) {
        return 'Clock-in works only on the office network.';
    }
    if (($session['geo_allowed'] ?? false) !== true || (int) ($session['geo_checked_at'] ?? 0) < time() - KIOSK_GEO_MINUTES * 60) {
        return 'Location verification required.';
    }
    return null;
}

/** Register this browser as a kiosk (HR). Sets the cookie; returns the new device id. */
function kiosk_register(string $name, ?int $officeId): string
{
    $token = bin2hex(random_bytes(32));
    $id = hr_uuid();
    hr_exec(
        'INSERT INTO kiosk_devices (device_id, name, token_hash, office_location_id, created_by) VALUES (?, ?, ?, ?, ?)',
        [$id, mb_substr(trim($name) ?: 'Kiosk', 0, 100), kiosk_hash($token), $officeId, $_SESSION['user_id'] ?? null]
    );
    $secure = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    setcookie(KIOSK_COOKIE, $token, ['expires' => time() + 2 * 365 * 86400, 'path' => '/', 'secure' => $secure,
        'httponly' => true, 'samesite' => 'Strict']);
    $_COOKIE[KIOSK_COOKIE] = $token;
    hr_audit('attendance.kiosk.register', ['description' => 'Registered kiosk device ' . $name, 'details' => ['device_id' => $id]]);
    return $id;
}

function kiosk_revoke(string $deviceId): bool
{
    $done = hr_exec('UPDATE kiosk_devices SET revoked_at = NOW() WHERE device_id = ? AND revoked_at IS NULL', [$deviceId]) === 1;
    if ($done) {
        hr_audit('attendance.kiosk.revoke', ['description' => 'Revoked kiosk device', 'details' => ['device_id' => $deviceId]]);
    }
    return $done;
}
