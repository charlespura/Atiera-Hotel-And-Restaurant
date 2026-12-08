<?php

/**
 * Where each signed-in person is in the system right now, for the Live Office (app/Shared/Executive/live-office.php).
 *
 * Every staff page draws the shared sidebar (resources/views/layouts/sidebar.php), which calls hr_presence_touch().
 * It keeps ONE row per person in user_presence (database/migrations/20261215_live_office_presence.sql): the page
 * they opened last. A new page overwrites the row, so there is no history of pages, and clicks inside a page are
 * never recorded. Background calls (AJAX, polling, downloads) do not draw the sidebar, so they do not count either.
 *
 * Privacy: only the script path is stored (e.g. "hr1/recognition/wall.php"), never the ?query part, which can hold
 * record IDs. Only the Live Office reads it (executive.dashboard.view), and signing out deletes the row.
 * Speed: the same page is saved again at most every 5 minutes, so refreshing a page does not touch the database,
 * and a failed save never stops the page.
 * Times are UTC (UTC_TIMESTAMP()), so they compare the same on every connection whatever its time zone.
 */
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
require_once APP_ROOT . '/app/Support/system/audit.php';

/** Seconds before the same page is saved again; it keeps the person "seen" (the Live Office forgets people after 15 minutes). */
const HR_PRESENCE_RESAVE = 300;

/** Note the page this request shows for the signed-in person. */
function hr_presence_touch(): void
{
    if (PHP_SAPI === 'cli' || session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['user_id'])) {
        return;
    }
    $page = app_audit_page();
    if (!preg_match('~^[A-Za-z0-9_./-]{1,190}$~', $page)) {
        return;
    }
    $last = $_SESSION['hr_presence'] ?? null;
    if (is_array($last) && ($last['page'] ?? '') === $page && time() - (int) ($last['at'] ?? 0) < HR_PRESENCE_RESAVE) {
        return;
    }
    $_SESSION['hr_presence'] = ['page' => $page, 'at' => time()]; // also after a failure, so it is not retried on every page
    try {
        $db = app_audit_db();
        if ($db) {
            hr_presence_save($db, (string) $_SESSION['user_id'], $page, app_audit_page_module($page));
        }
    } catch (Throwable $error) {
        error_log('Live Office presence was not saved: ' . $error->getMessage());
    }
}

/** Save the person's current page; opened_at only moves when the page is a different one. */
function hr_presence_save(mysqli $db, string $userId, string $page, string $module): void
{
    // opened_at is assigned before page, so IF() still compares with the old page.
    $stmt = $db->prepare('INSERT INTO user_presence (user_id, page, module, opened_at, seen_at)
        VALUES (?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE opened_at = IF(page = VALUES(page), opened_at, VALUES(opened_at)),
            page = VALUES(page), module = VALUES(module), seen_at = VALUES(seen_at)');
    if (!$stmt) {
        throw new RuntimeException($db->error ?: 'prepare failed');
    }
    $module = substr($module, 0, 48);
    $stmt->bind_param('sss', $userId, $page, $module);
    $stmt->execute();
    $stmt->close();
}

/** Forget where a person is (sign-out). */
function hr_presence_forget(string $userId, ?mysqli $db = null): void
{
    if ($userId === '') {
        return;
    }
    try {
        $db = $db ?? app_audit_db();
        $stmt = $db ? $db->prepare('DELETE FROM user_presence WHERE user_id = ?') : null;
        if ($stmt) {
            $stmt->bind_param('s', $userId);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Throwable $error) {
        error_log('Live Office presence was not cleared: ' . $error->getMessage());
    }
}
