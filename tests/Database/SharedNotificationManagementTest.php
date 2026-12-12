<?php

namespace Tests\Database;

use App\Shared\Settings\NotificationAlertService;
use App\Shared\Settings\NotificationPreferenceService;
use App\Support\Db;
use Tests\TestCase;

final class SharedNotificationManagementTest extends TestCase
{
    use Hr4Parity;

    public function test_filters_recipients_and_department_switch_match_legacy(): void
    {
        $seed = <<<'SQL'
            INSERT INTO notifications (recipient_role, recipient_id, source_table, source_id, title, message, is_read, created_at) VALUES
            ('manager', 'user-admin', 'leave_requests', '49', 'Leave', 'Leave to approve', 0, '2026-12-11 09:00:00'),
            ('employee', 'user-admin', 'timesheet', '530350a0-9874-11f0-b0bf-d63e92cd2848', 'Timesheet', 'Timesheet ready', 1, '2026-12-10 09:00:00'),
            ('manager', 'user-admin', 'claims', 'claim_68e7684026d41', 'Claim', 'Claim filed', 0, '2026-12-09 09:00:00'),
            ('admin', 'nobody', 'helpdesk', 'h1', 'Ticket', 'New ticket', 0, '2026-12-08 09:00:00'),
            ('admin', 'user-admin', 'purchase_requests', 'pr1', 'PR', 'PR waiting', 0, '2026-12-07 09:00:00')
            SQL;
        $script = "hr_exec(<<<'SQL'\n$seed\nSQL);\n".<<<'PHP'
            require_once APP_ROOT . '/app/Shared/Notifications/notification-meta.php';
            $s = new Atiera\Shared\Settings\NotificationAlertService(hr_db());
            $counts = $s->typeCounts();
            $out['types'] = array_map(static fn ($r) => [$r['source_table'], (int) $r['n']], $counts);
            $out['counts'] = [];
            foreach (array_keys(hr_notification_departments()) as $d) {
                [$w, $p] = $s->where(['department' => $d], hr_notification_departments(), $counts);
                $out['counts'][$d] = $s->count($w, $p);
            }
            $rows = hr_all('SELECT * FROM notifications ORDER BY created_at DESC, notification_id DESC LIMIT 60');
            [$about, $sentTo] = $s->recipients($rows);
            $out['people'] = array_map(static fn ($n) => [$about($n), $sentTo($n)], $rows);
            $s->setDepartment('HR3', 0, 'parity');
            $out['after'] = (int) hr_val('SELECT COUNT(*) FROM notifications WHERE is_enabled = 0');
            PHP;
        $expected = $this->legacy('demo.admin', $script);
        $this->assertGreaterThanOrEqual(5, count($expected['people']));
        Db::exec($seed);

        $s = app(NotificationAlertService::class);
        $counts = $s->typeCounts();
        $this->assertSame($expected['types'], array_map(static fn ($r) => [$r['source_table'], (int) $r['n']], $counts));
        foreach (array_keys(NotificationPreferenceService::DEPARTMENTS) as $d) {
            [$w, $p] = $s->where(['department' => $d], $counts);
            $this->assertSame($expected['counts'][$d], $s->count($w, $p), $d);
        }
        $rows = Db::all('SELECT * FROM notifications ORDER BY created_at DESC, notification_id DESC LIMIT 60');
        [$about, $sentTo] = $s->recipients($rows);
        $this->assertSame($expected['people'], array_map(static fn ($n) => [$about($n), $sentTo($n)], $rows));
        $s->setDepartment('HR3', false, 'parity');
        $this->assertSame($expected['after'], (int) Db::val('SELECT COUNT(*) FROM notifications WHERE is_enabled = 0'));
    }
}
