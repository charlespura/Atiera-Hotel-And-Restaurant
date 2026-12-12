<?php

namespace Tests\Database;

use App\Models\User;
use App\Shared\Notifications\NotificationFeed;
use App\Support\Db;
use Tests\TestCase;

final class SharedNotificationsTest extends TestCase
{
    use Hr4Parity;

    public function test_bell_scope_hidden_departments_and_links_match_legacy(): void
    {
        $seed = <<<'SQL'
            INSERT INTO notifications (recipient_role, recipient_id, source_table, source_id, title, message, is_read, needs_action, created_at) VALUES
            ('employee', 'user-admin', 'leave_requests', 'p1', 'Parity leave', 'm', 0, 0, '2030-01-05 09:00:00'),
            ('employee', 'user-admin', 'purchase_requests', 'p2', 'Parity PR', 'm', 0, 1, '2030-01-04 09:00:00'),
            ('employee', 'user-admin', 'purchase_orders', 'p3', 'Parity PO', 'm', 0, 0, '2030-01-03 09:00:00'),
            ('employee', 'user-admin', 'helpdesk', 'p4', 'Parity ticket', 'm', 1, 0, '2030-01-02 09:00:00'),
            ('employee', 'someone-else', 'leave_requests', 'p5', 'Parity other', 'm', 0, 0, '2030-01-01 09:00:00');
            DELETE FROM notification_department_preferences WHERE user_id = 'user-admin';
            INSERT INTO notification_department_preferences (user_id, department, is_in_app_enabled, is_email_enabled, is_discord_enabled) VALUES ('user-admin', 'LOG1', 0, 1, 1)
            SQL;
        $statements = array_filter(array_map('trim', explode(";\n", $seed)));
        $script = '$seed = '.var_export(array_values($statements), true).";\n".<<<'PHP'
            foreach ($seed as $sql) { hr_exec($sql); }
            require_once APP_ROOT . '/app/Shared/Notifications/notification-scope.php';
            hr_refresh_session_access(hr_db());
            [$scope, , $sp] = hr_notification_scope(hr_db());
            [$bell, , $bp] = hr_notification_bell_filter(hr_db());
            $rows = hr_all("SELECT * FROM notifications WHERE $scope AND $bell AND title LIKE 'Parity%' ORDER BY created_at DESC, notification_id DESC", array_merge($sp, $bp));
            $out['items'] = array_map(static fn ($r) => [$r['title'], hr_notification_link($r)], $rows);
            $out['unread'] = (int) hr_val("SELECT COUNT(*) FROM notifications WHERE $scope AND $bell AND is_read = 0", array_merge($sp, $bp));
            PHP;
        $expected = $this->legacy('demo.admin', $script);
        $this->assertCount(3, $expected['items']);

        foreach ($statements as $sql) {
            Db::exec($sql);
        }
        $user = User::query()->findOrFail('user-admin');
        $feed = app(NotificationFeed::class);
        $items = array_values(array_filter($feed->feed($user, ['limit' => 100])['items'], static fn ($i) => str_starts_with((string) $i['title'], 'Parity')));
        $this->assertSame($expected['items'], array_map(static fn ($i) => [$i['title'], $i['link']], $items));
        $this->assertSame($expected['unread'], $feed->unread($user));
    }
}
