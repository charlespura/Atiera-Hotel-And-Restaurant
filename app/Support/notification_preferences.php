<?php
/**
 * Who wants which notifications, and where (docs/hr3-notifications.md, "Preferences").
 *
 *   Company-wide (Settings → Notification Management, notification_department_status):
 *     an HR administrator can turn alerts (email, Discord, pop-up) off for a whole department.
 *     The bell still shows those notifications.
 *   Per person (Settings → Notification Preferences):
 *     notification_preferences             Bell / Email / Discord for everything (one row per person)
 *     notification_department_preferences  Bell / Email / Discord per department (a row only once changed)
 *     A channel is on when both the "everything" switch and the department switch are on.
 *     Work waiting for the person (needs_action = 1) always shows in the bell, whatever the bell switches say.
 *
 * No dependencies besides notification_meta.php: the older HR3 pages and the cron jobs include it.
 * Missing tables (an install that has not imported the migration yet) mean "everything on".
 */
require_once __DIR__ . '/notification_meta.php';

/** Channel name => column in both preference tables. */
const APP_NOTIFICATION_CHANNELS = ['bell' => 'is_in_app_enabled', 'email' => 'is_email_enabled', 'discord' => 'is_discord_enabled'];

/** "`db`." for a trusted database name, or "" to use the connection's own database. */
function app_notification_schema_prefix(?string $schema): string
{
    if ($schema === null || $schema === '') {
        return '';
    }
    $schema = trim($schema, '`');
    if (!preg_match('/^[A-Za-z0-9_]+$/D', $schema)) {
        throw new InvalidArgumentException('Invalid notification database name.');
    }
    return '`' . $schema . '`.';
}

/** Company-wide alert switches: department code => on. Departments without a saved row are on. */
function app_notification_department_alerts(mysqli $db, ?string $schema = null): array
{
    $key = spl_object_id($db) . '|' . $schema;
    if (isset($GLOBALS['app_notification_department_cache'][$key])) {
        return $GLOBALS['app_notification_department_cache'][$key];
    }
    $on = array_fill_keys(array_keys(hr_notification_departments()), true);
    try {
        $result = $db->query('SELECT department, is_enabled FROM ' . app_notification_schema_prefix($schema) . 'notification_department_status');
        foreach ($result ? $result->fetch_all(MYSQLI_ASSOC) : [] as $row) {
            if (isset($on[$row['department']])) {
                $on[$row['department']] = (bool) $row['is_enabled'];
            }
        }
    } catch (Throwable $error) {
        // Not imported yet (1146: no such table): alerts stay on rather than blocking the action that sends it.
        if ($error->getCode() !== 1146) {
            error_log('Notification department switches unavailable: ' . $error->getMessage());
        }
    }
    return $GLOBALS['app_notification_department_cache'][$key] = $on;
}

/** Forget cached switches and preferences (after Settings saves them in the same request). */
function app_notification_preferences_reset(): void
{
    $GLOBALS['app_notification_prefs_cache'] = [];
    $GLOBALS['app_notification_department_cache'] = [];
}

/**
 * One person's preferences:
 *   ['bell' => bool, 'email' => bool, 'discord' => bool,
 *    'departments' => ['HR3' => ['bell' => bool, 'email' => bool, 'discord' => bool], …]]
 * Everything is on until the person turns it off.
 */
function app_notification_user_preferences(mysqli $db, string $userId, ?string $schema = null): array
{
    $cacheKey = spl_object_id($db) . '|' . $schema . '|' . $userId;
    if (isset($GLOBALS['app_notification_prefs_cache'][$cacheKey])) {
        return $GLOBALS['app_notification_prefs_cache'][$cacheKey];
    }
    $prefs = ['bell' => true, 'email' => true, 'discord' => true, 'departments' => []];
    foreach (array_keys(hr_notification_departments()) as $department) {
        $prefs['departments'][$department] = ['bell' => true, 'email' => true, 'discord' => true];
    }
    $prefix = app_notification_schema_prefix($schema);
    try {
        $stmt = $db->prepare("SELECT is_in_app_enabled, is_email_enabled, is_discord_enabled FROM {$prefix}notification_preferences WHERE user_id = ? LIMIT 1");
        $stmt->bind_param('s', $userId);
        $stmt->execute();
        if ($row = $stmt->get_result()->fetch_assoc()) {
            foreach (APP_NOTIFICATION_CHANNELS as $channel => $column) {
                $prefs[$channel] = (bool) ($row[$column] ?? 1);
            }
        }
        $stmt->close();
    } catch (Throwable $error) {
        error_log('Notification preferences unavailable: ' . $error->getMessage());
    }
    try {
        $stmt = $db->prepare("SELECT department, is_in_app_enabled, is_email_enabled, is_discord_enabled FROM {$prefix}notification_department_preferences WHERE user_id = ?");
        $stmt->bind_param('s', $userId);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            if (isset($prefs['departments'][$row['department']])) {
                foreach (APP_NOTIFICATION_CHANNELS as $channel => $column) {
                    $prefs['departments'][$row['department']][$channel] = (bool) $row[$column];
                }
            }
        }
        $stmt->close();
    } catch (Throwable $error) {
        // Not imported yet (1146: no such table): every department stays on.
        if ($error->getCode() !== 1146) {
            error_log('Notification department preferences unavailable: ' . $error->getMessage());
        }
    }
    return $GLOBALS['app_notification_prefs_cache'][$cacheKey] = $prefs;
}

/** Whether a person wants a notification of this type on a channel ('bell', 'email' or 'discord'). */
function app_notification_channel_on(mysqli $db, string $userId, string $source, string $channel, ?string $schema = null): bool
{
    $prefs = app_notification_user_preferences($db, $userId, $schema);
    return $prefs[$channel] && ($prefs['departments'][hr_notification_department($source)][$channel] ?? true);
}

/** Departments whose notifications a person hides from the bell (all of them when the bell is off for everything). */
function app_notification_bell_hidden_departments(array $prefs): array
{
    if (!$prefs['bell']) {
        return array_keys(hr_notification_departments());
    }
    return array_keys(array_filter($prefs['departments'], static fn (array $department) => !$department['bell']));
}
