<?php

namespace App\Shared\Notifications;

use App\Models\User;
use App\Shared\Settings\NotificationPreferenceService;
use App\Support\Db;
use Illuminate\Support\Facades\Schema;

/**
 * The bell and the notifications page (legacy include/get-notifications.php, mark-as-read.php, mark-all-as-read.php,
 * open-notification.php and app/Shared/Notifications/notification-scope.php): a person sees their own notifications,
 * minus the departments they turned the bell off for, except work waiting for them (needs_action = 1). Where a click
 * goes is decided here for the viewer (NotificationRoutes::link()), never a page they cannot open.
 */
final class NotificationFeed
{
    public const PAGE = '/shared/settings/view-notification';

    public function __construct(private NotificationRoutes $routes, private NotificationPreferenceService $preferences) {}

    /**
     * hr_notification_scope(): the person's own notifications.
     *
     * @return array{0: string, 1: list<string>}
     */
    public function scope(User $user): array
    {
        return ["(recipient_role = 'employee' AND recipient_id = ?)", [(string) $user->user_id]];
    }

    /**
     * hr_notification_bell_filter(): leaves out the departments the person hid from the bell, except work waiting.
     *
     * @return array{0: string, 1: list<string>}
     */
    public function bellFilter(User $user): array
    {
        $prefs = $this->preferences->preferences((string) $user->user_id);
        $hidden = ! $prefs['bell']
            ? array_keys(NotificationPreferenceService::DEPARTMENTS)
            : array_keys(array_filter($prefs['departments'], static fn (array $d): bool => ! $d['bell']));
        if (! $hidden) {
            return ['1 = 1', []];
        }
        [$sql, $params] = NotificationRoutes::departmentsSql($hidden);
        $work = Schema::hasColumn('notifications', 'needs_action') ? 'needs_action = 1 OR ' : '';

        return ["($work NOT $sql)", $params];
    }

    /** What the bell counts as unread. */
    public function unread(User $user): int
    {
        [$scope, $scopeParams] = $this->scope($user);
        [$bell, $bellParams] = $this->bellFilter($user);

        return (int) Db::val("SELECT COUNT(*) FROM notifications WHERE $scope AND $bell AND is_read = 0", [...$scopeParams, ...$bellParams]);
    }

    /**
     * get-notifications.php: $options limit (1–100, default 20), before (a notification id: the next page, older than
     * it), department (code), unread, summary (per-department totals).
     *
     * @param array<string, mixed> $options
     * @return array{items: list<array<string, mixed>>, unread: int, has_more: bool, departments?: array<string, array{label: string, total: int, unread: int}>}
     */
    public function feed(User $user, array $options): array
    {
        [$scope, $scopeParams] = $this->scope($user);
        [$bell, $bellParams] = $this->bellFilter($user);
        $where = "$scope AND $bell";
        $params = [...$scopeParams, ...$bellParams];
        $response = ['items' => [], 'unread' => (int) Db::val("SELECT COUNT(*) FROM notifications WHERE $where AND is_read = 0", $params), 'has_more' => false];

        if (! empty($options['summary'])) {
            $departments = [];
            foreach (NotificationPreferenceService::DEPARTMENTS as $code => $label) {
                $departments[$code] = ['label' => $label, 'total' => 0, 'unread' => 0];
            }
            // SUM(is_read = 0) is MySQL only: the unread count is a CASE.
            foreach (Db::all("SELECT source_table, COUNT(*) AS total, SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END) AS unread
                                FROM notifications WHERE $where GROUP BY source_table", $params) as $row) {
                $code = NotificationRoutes::meta((string) $row['source_table'])['department'];
                if (! isset($departments[$code])) {
                    continue;
                }
                $departments[$code]['total'] += (int) $row['total'];
                $departments[$code]['unread'] += (int) $row['unread'];
            }
            $response['departments'] = array_filter($departments, static fn (array $d): bool => $d['total'] > 0);
        }

        $listWhere = $where;
        $listParams = $params;
        $department = (string) ($options['department'] ?? '');
        if ($department !== '' && isset(NotificationPreferenceService::DEPARTMENTS[$department])) {
            [$sql, $departmentParams] = NotificationRoutes::departmentsSql([$department]);
            $listWhere .= " AND $sql";
            array_push($listParams, ...$departmentParams);
        }
        if (! empty($options['unread'])) {
            $listWhere .= ' AND is_read = 0';
        }
        $before = filter_var($options['before'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($before) {
            $cursor = Db::val("SELECT created_at FROM notifications WHERE notification_id = ? AND $scope", [$before, ...$scopeParams]);
            if ($cursor !== null) {
                $listWhere .= ' AND (created_at < ? OR (created_at = ? AND notification_id < ?))';
                array_push($listParams, $cursor, $cursor, $before);
            }
        }
        $limit = min(max((int) ($options['limit'] ?? 20), 1), 100);
        $rows = Db::all("SELECT * FROM notifications WHERE $listWhere ORDER BY created_at DESC, notification_id DESC LIMIT ".($limit + 1), $listParams);
        $response['has_more'] = count($rows) > $limit;
        foreach (array_slice($rows, 0, $limit) as $row) {
            $response['items'][] = [
                'notification_id' => (int) $row['notification_id'],
                'source_table' => $row['source_table'],
                'source_id' => $row['source_id'],
                'title' => $row['title'],
                'message' => $row['message'],
                'is_read' => (int) $row['is_read'],
                'is_enabled' => (int) $row['is_enabled'],
                'needs_action' => (int) ($row['needs_action'] ?? 0),
                'created_at' => (string) $row['created_at'],
                'link' => $this->routes->link($user, $row),
            ] + NotificationRoutes::meta((string) $row['source_table']);
        }

        return $response;
    }

    /** mark-as-read.php: marks one of the person's notifications read; false when it is not theirs. */
    public function markRead(User $user, int $id): bool
    {
        [$scope, $params] = $this->scope($user);
        Db::exec("UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND $scope", [$id, ...$params]);

        return (bool) Db::val("SELECT 1 FROM notifications WHERE notification_id = ? AND $scope", [$id, ...$params]);
    }

    /** mark-all-as-read.php: everything the person sees in the bell. Returns how many changed. */
    public function markAllRead(User $user): int
    {
        [$scope, $scopeParams] = $this->scope($user);
        [$bell, $bellParams] = $this->bellFilter($user);

        return Db::exec("UPDATE notifications SET is_read = 1 WHERE is_read = 0 AND $scope AND $bell", [...$scopeParams, ...$bellParams]);
    }

    /** open-notification.php: marks it read and returns the page it opens for $user (the notifications page otherwise). */
    public function open(User $user, int $id): string
    {
        [$scope, $params] = $this->scope($user);
        $notification = Db::one("SELECT * FROM notifications WHERE notification_id = ? AND $scope LIMIT 1", [$id, ...$params]);
        if (! $notification) {
            return self::PAGE;
        }
        Db::exec("UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND $scope", [$id, ...$params]);

        return $this->routes->link($user, $notification) ?? self::PAGE;
    }
}
