<?php
/**
 * Shared ATIERA notification writer.
 * All modules, including the legacy HR3 pages and APIs, write to the same notifications table.
 * Every notification is personal (recipient_role 'employee', recipient_id = the user who sees it).
 * The department alert switch (Settings → Notification Management) is applied here in PHP; no trigger is needed.
 */
require_once __DIR__ . '/notification_preferences.php';

/** Resolve a trusted database name to a quoted identifier. */
function app_notification_schema(string $schema): string
{
    $schema = trim($schema, '`');
    if (!preg_match('/^[A-Za-z0-9_]+$/D', $schema)) {
        throw new InvalidArgumentException('Invalid notification database name.');
    }
    return '`' . $schema . '`';
}

/** Whether company-wide alerts are on for the department a notification type belongs to. */
function app_notification_department_alerts_enabled(mysqli $db, string $schema, string $source): bool
{
    return app_notification_department_alerts($db, $schema)[hr_notification_department($source)] ?? true;
}

/**
 * Save one notification for any ATIERA module.
 * $alerts=false keeps it in the in-app bell while suppressing email, Discord and pop-up alerts.
 * $needsAction=true: work waiting for this person (they approve it or do the work); it always shows in the bell.
 */
function app_notification_write(
    mysqli $db,
    string $schema,
    string $recipientRole,
    ?string $recipientId,
    ?string $departmentId,
    string $source,
    string $sourceId,
    string $title,
    string $message,
    bool $alerts = true,
    bool $needsAction = false
): bool {
    try {
        if ($recipientRole !== 'employee' || $recipientId === null || $recipientId === '') {
            // Shared "every admin" / "every manager" rows had one read flag for everyone; recipients are chosen by permission now.
            throw new InvalidArgumentException("Notifications go to one person; '$recipientRole' without a user is not saved.");
        }
        $quoted = app_notification_schema($schema);
        $isEnabled = $alerts && app_notification_department_alerts_enabled($db, trim($quoted, '`'), $source) ? 1 : 0;
        $action = $needsAction ? 1 : 0;
        $source = substr($source, 0, 50);
        $sourceId = substr($sourceId, 0, 100);
        $title = function_exists('mb_substr') ? mb_substr($title, 0, 255) : substr($title, 0, 255);
        try {
            $stmt = $db->prepare("INSERT INTO $quoted.notifications
                (recipient_role, recipient_id, department_id, source_table, source_id, title, message, is_enabled, needs_action)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$stmt) {
                throw new mysqli_sql_exception($db->error, $db->errno);
            }
            $stmt->bind_param('sssssssii', $recipientRole, $recipientId, $departmentId, $source, $sourceId, $title, $message, $isEnabled, $action);
        } catch (mysqli_sql_exception $error) {
            if ($error->getCode() !== 1054) {
                throw $error;
            }
            // 20261206_notification_upgrade.sql not imported yet (no needs_action column): save it without the flag.
            $stmt = $db->prepare("INSERT INTO $quoted.notifications
                (recipient_role, recipient_id, department_id, source_table, source_id, title, message, is_enabled)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$stmt) {
                throw new RuntimeException($db->error ?: 'Could not prepare notification insert.');
            }
            $stmt->bind_param('sssssssi', $recipientRole, $recipientId, $departmentId, $source, $sourceId, $title, $message, $isEnabled);
        }
        $stmt->execute();
        $stmt->close();
        return true;
    } catch (Throwable $error) {
        error_log('Notification write failed: ' . $error->getMessage());
        return false;
    }
}
