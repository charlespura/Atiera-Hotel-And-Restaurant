<?php
/**
 * Shared ATIERA notification writer.
 * All modules, including the legacy HR3 pages and APIs, write to the same notifications table.
 * Notification group defaults are applied here in PHP; no database trigger is needed.
 */

/** Resolve a trusted database name to a quoted identifier. */
function app_notification_schema(string $schema): string
{
    $schema = trim($schema, '`');
    if (!preg_match('/^[A-Za-z0-9_]+$/D', $schema)) {
        throw new InvalidArgumentException('Invalid notification database name.');
    }
    return '`' . $schema . '`';
}

/** Whether alerts are enabled for a group. Missing legacy settings default to on. */
function app_notification_group_alerts_enabled(mysqli $db, string $schema, string $role): bool
{
    static $cache = [];
    try {
        $schema = app_notification_schema($schema);
        $cacheKey = spl_object_id($db) . '|' . $schema . '|' . $role;
        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }
        $stmt = $db->prepare("SELECT is_enabled FROM $schema.notification_role_status WHERE recipient_role = ? LIMIT 1");
        if (!$stmt) {
            throw new RuntimeException($db->error ?: 'Could not read notification group settings.');
        }
        $stmt->bind_param('s', $role);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $cache[$cacheKey] = $row ? (bool) $row['is_enabled'] : true;
    } catch (Throwable $error) {
        // A missing settings table on an older install should not block the action or its notification.
        error_log('Notification group settings unavailable: ' . $error->getMessage());
        if (isset($cacheKey)) {
            $cache[$cacheKey] = true;
        }
        return true;
    }
}

/**
 * Save one notification for any ATIERA module.
 * $alerts=false keeps it in the in-app bell while suppressing email, Discord and mobile alerts.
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
    bool $alerts = true
): bool {
    try {
        $schema = app_notification_schema($schema);
        $isEnabled = $alerts && app_notification_group_alerts_enabled($db, trim($schema, '`'), $recipientRole) ? 1 : 0;
        $stmt = $db->prepare("INSERT INTO $schema.notifications
            (recipient_role, recipient_id, department_id, source_table, source_id, title, message, is_enabled)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            throw new RuntimeException($db->error ?: 'Could not prepare notification insert.');
        }
        $source = substr($source, 0, 50);
        $sourceId = substr($sourceId, 0, 100);
        $title = function_exists('mb_substr') ? mb_substr($title, 0, 255) : substr($title, 0, 255);
        $stmt->bind_param('sssssssi', $recipientRole, $recipientId, $departmentId, $source, $sourceId, $title, $message, $isEnabled);
        $stmt->execute();
        $stmt->close();
        return true;
    } catch (Throwable $error) {
        error_log('Notification write failed: ' . $error->getMessage());
        return false;
    }
}
