<?php

/**
 * Form token check (CSRF protection) for every request that changes something, on every page.
 *
 * Another website cannot read this site's pages, so it cannot know the session's form token. A request
 * that carries the token therefore came from one of our own pages, not from a hidden form or script on
 * someone else's site that rides on a signed-in person's cookie.
 *
 * app_csrf_guard() runs once per request, from bootstrap/app.php (pages) and from
 * app/Support/audit_request.php (endpoints without the bootstrap), so all pages are covered,
 * including old HR3 pages that never checked a token themselves.
 *
 *   Checked   POST, PUT, PATCH and DELETE from a signed-in staff session.
 *   Accepted  the "_token" form field or the "X-CSRF-Token" header, equal to $_SESSION['hr_csrf'], the same
 *             value as hr_csrf_token() (hr.php) and app_form_token() (form_token.php).
 *   Skipped   GET requests; requests with no staff session (sign-in, password reset and the clock-in kiosk
 *             check their own codes); and the pages in app_csrf_exempt_pages(), which check their own token.
 *
 * The browser side is public/assets/js/csrf.js: it adds the token to every same-site form, fetch() and
 * XMLHttpRequest, so the old pages need no changes. A blocked request is written to the audit trail
 * (security.csrf_blocked) and answered with "This page expired" (JSON for scripts, a short page for forms).
 *
 * Rule for new code: anything that changes data must be a POST. A plain link (GET) is never checked here.
 */
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';

/** Pages that check their own token. Entries ending in "/" cover a whole folder. */
function app_csrf_exempt_pages(): array
{
    return [
        'booking/' => 'guest booking site: its own session (ATIERA_BOOKING) and form token',
        'careers/' => 'careers portal: its own session (ATIERA_CAREERS) and form token',
        'kiosk/' => 'self-service kiosk: its own session (ATIERA_KIOSK) and form token in the X-CSRF-Token header',
        'api/chatbot.php' => 'ATIERAbot: its own token ($_SESSION[\'chatbot_csrf\']) in the X-CSRF-Token header',
        'api/chatbotApi.php' => 'ATIERAbot (older address): forwards to the same controller and token',
    ];
}

function app_csrf_guard(): void
{
    static $checked = false;
    if ($checked || PHP_SAPI === 'cli') {
        return;
    }
    $checked = true;

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        return;
    }
    $page = app_csrf_page();
    if (app_csrf_is_exempt($page)) {
        return;
    }

    if (session_status() === PHP_SESSION_NONE) {
        // Endpoints without the bootstrap start their own session later. Read it and close it again at once,
        // so their own session_start() still works as before.
        $cookie = $_COOKIE[session_name()] ?? '';
        if (!is_string($cookie) || $cookie === '') {
            return; // no session cookie: nobody is signed in on this browser, so there is nothing to misuse
        }
        if (headers_sent() || !@session_start(['read_and_close' => true])) {
            return;
        }
    }
    if (session_status() === PHP_SESSION_DISABLED || empty($_SESSION['user_id'])) {
        return; // signed-out flows (sign-in, forgot password, kiosk) check their own codes
    }

    $expected = $_SESSION['hr_csrf'] ?? '';
    $sent = app_csrf_sent_token();
    if (is_string($expected) && $expected !== '' && $sent !== '' && hash_equals($expected, $sent)) {
        return;
    }
    app_csrf_reject($page, $method, $sent === '' ? 'missing' : 'mismatch');
}

/** The script path inside public/, for example "employee/deleteEmployee.php" ('' when unknown). */
function app_csrf_page(): string
{
    $script = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) ?: '';
    $public = realpath(APP_PUBLIC_ROOT) ?: APP_PUBLIC_ROOT;
    if ($script === '' || strpos($script, $public . DIRECTORY_SEPARATOR) !== 0) {
        return '';
    }
    return str_replace('\\', '/', substr($script, strlen($public) + 1));
}

function app_csrf_is_exempt(string $page): bool
{
    if ($page === '') {
        return false;
    }
    foreach (array_keys(app_csrf_exempt_pages()) as $entry) {
        if (substr($entry, -1) === '/' ? strpos($page, $entry) === 0 : $page === $entry) {
            return true;
        }
    }
    return false;
}

/** The token this request sent: the X-CSRF-Token header (scripts) or the _token form field (forms). */
function app_csrf_sent_token(): string
{
    foreach ([$_SERVER['HTTP_X_CSRF_TOKEN'] ?? null, $_POST['_token'] ?? null] as $value) {
        if (is_string($value) && $value !== '') {
            return $value;
        }
    }
    return '';
}

/** PHP drops the whole form, token included, when an upload is bigger than post_max_size. */
function app_csrf_post_too_large(): bool
{
    $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    $limit = app_csrf_ini_bytes((string) ini_get('post_max_size'));
    return $limit > 0 && $length > $limit && empty($_POST) && empty($_FILES);
}

function app_csrf_ini_bytes(string $value): int
{
    $value = trim($value);
    if ($value === '') {
        return 0;
    }
    $number = (int) $value;
    switch (strtoupper(substr($value, -1))) {
        case 'G': return $number * 1024 * 1024 * 1024;
        case 'M': return $number * 1024 * 1024;
        case 'K': return $number * 1024;
        default: return $number;
    }
}

/** fetch() and XMLHttpRequest get JSON; a normal form submit gets a page. */
function app_csrf_wants_json(): bool
{
    $mode = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? ''));
    if ($mode !== '') {
        return $mode !== 'navigate';
    }
    if (strcasecmp((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0 || !empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        return true;
    }
    $type = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    return strpos($type, 'application/json') !== false
        || (strpos($accept, 'json') !== false && strpos($accept, 'text/html') === false);
}

function app_csrf_reject(string $page, string $method, string $reason): void
{
    $tooLarge = $reason === 'missing' && app_csrf_post_too_large();
    if ($tooLarge) {
        $message = 'The upload is too large. The limit is ' . strtoupper((string) ini_get('post_max_size')) . 'B in total. Choose a smaller file and try again.';
    } else {
        $message = 'This page expired, so nothing was saved. Refresh the page and try again.';
        require_once APP_ROOT . '/app/Support/audit.php';
        $from = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($from === '' || $from === 'null') {
            $from = (string) (parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST) ?? '');
        }
        app_audit('security.csrf_blocked', [
            'module' => 'security',
            'status' => 'failed',
            'description' => 'Blocked a ' . $method . ' to ' . ($page !== '' ? $page : 'a page') . ' without a valid form token',
            'details' => ['page' => $page, 'reason' => $reason, 'sent_from' => $from !== '' ? substr($from, 0, 200) : 'unknown'],
        ]);
    }

    if (!headers_sent()) {
        http_response_code($tooLarge ? 413 : 403);
        header('Cache-Control: no-store');
    }
    if (app_csrf_wants_json()) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode(['success' => false, 'error' => $message, 'message' => $message, 'reason' => $tooLarge ? 'too_large' : 'csrf']);
        exit;
    }
    $back = app_csrf_same_site_referer();
    app_csrf_notice_page(
        $tooLarge ? 'Upload too large' : 'This page expired',
        $message,
        '<a class="primary" href="' . htmlspecialchars($back, ENT_QUOTES, 'UTF-8') . '">Go back to the page</a>'
    );
    exit;
}

/** The previous page when it is on this site, otherwise the app home. */
function app_csrf_same_site_referer(): string
{
    require_once APP_ROOT . '/app/Support/navigation.php';
    $home = app_url('/index.php');
    $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($referer !== '' && $host !== '' && strcasecmp((string) parse_url($referer, PHP_URL_HOST), (string) parse_url('//' . $host, PHP_URL_HOST)) === 0) {
        return $referer;
    }
    return $home;
}

/** A small stand-alone page (no shared assets, so it works even when the request was refused early). */
function app_csrf_notice_page(string $title, string $message, string $actionsHtml): void
{
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
    }
    $title = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $message = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{$title} | ATIERA</title>
<style>
:root { color-scheme: light dark; --bg: #f4f6fa; --card: #ffffff; --text: #1b2433; --muted: #5b6577; --line: #dde2ea; --accent: #2c4a86; --accent-text: #ffffff; }
@media (prefers-color-scheme: dark) { :root { --bg: #0f1522; --card: #182133; --text: #e8edf5; --muted: #a3adbf; --line: #2a3650; --accent: #c9a95c; --accent-text: #16110c; } }
* { box-sizing: border-box; }
body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 16px; background: var(--bg); color: var(--text); font: 16px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; }
main { width: 100%; max-width: 440px; background: var(--card); border: 1px solid var(--line); border-radius: 14px; padding: 28px; }
p.brand { margin: 0 0 12px; font-size: 12px; letter-spacing: .18em; text-transform: uppercase; color: var(--muted); }
h1 { margin: 0 0 8px; font-size: 22px; }
p { margin: 0 0 20px; color: var(--muted); }
.actions { display: flex; flex-wrap: wrap; gap: 10px; }
.actions form { margin: 0; }
.actions a, .actions button { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 10px 16px; border-radius: 8px; border: 1px solid var(--line); background: var(--card); color: var(--text); font: 600 13px/1.4 system-ui, -apple-system, "Segoe UI", sans-serif; text-decoration: none; cursor: pointer; transition: background-color 120ms ease, border-color 120ms ease, color 120ms ease; }
.actions a:hover, .actions button:hover { background: var(--bg); }
.actions .primary { background: #244b85; border-color: #244b85; color: #fff; }
.actions .primary:hover { background: #183867; border-color: #183867; }
.actions a:focus-visible, .actions button:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
</style>
</head>
<body>
<main>
<p class="brand">ATIERA</p>
<h1>{$title}</h1>
<p>{$message}</p>
<div class="actions">{$actionsHtml}</div>
</main>
</body>
</html>
HTML;
}
