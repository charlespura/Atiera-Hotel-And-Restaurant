<?php

/**
 * Form token for the older HR3 pages, which do not load hr.php. It is the same session value as
 * hr_csrf_token(), so either kind of page accepts the other's forms.
 * Anything that changes data (approve, reject, delete) must be a POST that carries it: a plain link can be
 * opened again by a refresh, a double click, the browser history or another website.
 */

function app_form_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['hr_csrf'])) {
        $_SESSION['hr_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['hr_csrf'];
}

function app_form_token_field(): string
{
    return '<input type="hidden" name="_token" value="' . htmlspecialchars(app_form_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/** True when this POST carries the session's form token. */
function app_form_token_valid(): bool
{
    $sent = $_POST['_token'] ?? '';
    return is_string($sent) && $sent !== '' && hash_equals(app_form_token(), $sent);
}
