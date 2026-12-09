<?php

namespace Atiera\Adm\Administrative;

use Atiera\Exceptions\ValidationException;

/**
 * ADM Visitors: pre-registering visitors (the host is you, or anyone for the front desk), walk-ins, check-in
 * (badge, type of ID shown; the host is told) and check-out. Only the type of ID is recorded, never its number.
 */
final class VisitorService
{
    /** A visit, with the host's user id (host_user_id). */
    public function find(string $id): ?array
    {
        return hr_one('SELECT v.*, e.user_id AS host_user_id FROM visitors v LEFT JOIN employees e ON e.employee_id = v.host_employee_id WHERE v.visit_id = ?', [$id]);
    }

    /**
     * Registers a visitor. The front desk ($canManage) may pick any host and record a walk-in (checked in at once,
     * the host is told); everyone else hosts their own visitors. $in: visitor_name, purpose, walk_in, id_type,
     * expected_at (Y-m-d\TH:i), host_employee_id, company, phone, badge_no. Returns the message to show.
     */
    public function register(array $me, bool $canManage, array $in): string
    {
        $name = mb_substr($in['visitor_name'], 0, 128);
        $purpose = mb_substr($in['purpose'], 0, 255);
        $walkIn = $canManage && $in['walk_in'] === '1';
        $idType = $in['id_type'];
        $expected = $walkIn ? date('Y-m-d H:i:s') : (($d = \DateTime::createFromFormat('Y-m-d\TH:i', $in['expected_at'])) ? $d->format('Y-m-d H:i:00') : null);
        $host = $canManage && $in['host_employee_id'] !== '' ? hr_one("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id = ?", [$in['host_employee_id']])
            : (!empty($me['employee_id']) ? hr_one("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id = ?", [$me['employee_id']]) : null);
        if ($name === '' || $purpose === '') {
            throw new ValidationException('Enter the visitor\'s name and the purpose of the visit.');
        } elseif ($walkIn && $idType !== '' && !hr_configurable_type_is_active('visitor_id_type', $idType)) {
            throw new ValidationException('Choose an active visitor ID type.');
        } elseif (!$host) {
            throw new ValidationException('Choose the host employee.');
        } elseif (!$expected) {
            throw new ValidationException('Enter when the visitor is expected.');
        } elseif (!$walkIn && strtotime($expected) < strtotime('-1 hour')) {
            throw new ValidationException('The expected time is in the past.');
        }
        $id = hr_uuid();
        hr_exec(
            'INSERT INTO visitors (visit_id, visitor_name, company, phone, purpose, host_employee_id, host_name, expected_at, checked_in_at, badge_no, id_type, status, registered_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $name, $in['company'] ?: null, $in['phone'] ?: null, $purpose, $host['employee_id'], $host['name'], $expected,
             $walkIn ? date('Y-m-d H:i:s') : null, $walkIn ? (mb_substr($in['badge_no'], 0, 20) ?: null) : null,
             $walkIn ? ($idType ?: null) : null, $walkIn ? 'Inside' : 'Expected', $me['user_id']]
        );
        if ($walkIn) {
            $v = $this->find($id);
            if ($v['host_user_id'] && $v['host_user_id'] !== $me['user_id']) {
                hr_notify('employee', $v['host_user_id'], null, 'visitors', $id, 'Your visitor has arrived', $name . ($v['company'] ? ' (' . $v['company'] . ')' : '') . ' is at the front desk: ' . $purpose . '.');
            }
        }
        return $walkIn ? "$name checked in." : "$name is pre-registered. The front desk will expect them.";
    }

    /** Cancels an expected visit: the host's own, or any for the front desk (code 1 when it cannot be). */
    public function cancel(?array $v, ?string $employeeId, bool $canManage): void
    {
        if (!$v || $v['status'] !== 'Expected' || ($v['host_employee_id'] !== $employeeId && !$canManage)) {
            throw new ValidationException('This visit cannot be cancelled.', 1);
        }
        hr_exec("UPDATE visitors SET status = 'Cancelled' WHERE visit_id = ?", [$v['visit_id']]);
    }

    /** Checks an expected visitor in and tells the host (code 1 when they are not waiting). */
    public function checkIn(?array $v, string $badgeNo, string $idType): void
    {
        if (!$v || $v['status'] !== 'Expected') {
            throw new ValidationException('This visitor is not waiting to check in.', 1);
        }
        if ($idType !== '' && !hr_configurable_type_is_active('visitor_id_type', $idType)) {
            throw new ValidationException('Choose an active visitor ID type.');
        }
        hr_exec(
            "UPDATE visitors SET status = 'Inside', checked_in_at = NOW(), badge_no = ?, id_type = ? WHERE visit_id = ?",
            [mb_substr($badgeNo, 0, 20) ?: null, $idType ?: null, $v['visit_id']]
        );
        if ($v['host_user_id']) {
            hr_notify(
                'employee',
                $v['host_user_id'],
                null,
                'visitors',
                $v['visit_id'],
                'Your visitor has arrived',
                $v['visitor_name'] . ($v['company'] ? ' (' . $v['company'] . ')' : '') . ' is at the front desk: ' . $v['purpose'] . '.'
            );
        }
    }

    /** Checks a visitor out (code 1 when they are not inside). */
    public function checkOut(?array $v): void
    {
        if (!$v || $v['status'] !== 'Inside') {
            throw new ValidationException('This visitor is not inside.', 1);
        }
        hr_exec("UPDATE visitors SET status = 'Left', checked_out_at = NOW() WHERE visit_id = ?", [$v['visit_id']]);
    }

    /** The front desk board for a day: that day's visits and everyone still inside. */
    public function board(string $date): array
    {
        return hr_all("SELECT * FROM visitors WHERE (DATE(expected_at) = ? AND status <> 'Cancelled') OR status = 'Inside'
                        ORDER BY FIELD(status, 'Inside', 'Expected', 'Left'), expected_at", [$date]);
    }

    /** The host's visitors of the last 30 days and to come. */
    public function mine(string $employeeId): array
    {
        return hr_all("SELECT * FROM visitors WHERE host_employee_id = ? AND expected_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) ORDER BY expected_at DESC", [$employeeId]);
    }

    /** The visitor log searched by visitor, company or host. */
    public function search(string $q): array
    {
        return hr_all("SELECT * FROM visitors WHERE visitor_name LIKE ? OR company LIKE ? OR host_name LIKE ? ORDER BY expected_at DESC", ["%$q%", "%$q%", "%$q%"]);
    }

    /** Active employees who can host: [employee_id => "Name · Department"]. */
    public function hosts(): array
    {
        return array_column(hr_all("SELECT employee_id, CONCAT(first_name, ' ', last_name, ' · ', COALESCE(d.name, '')) AS label FROM employees e
                                    LEFT JOIN departments d ON d.department_id = e.department_id WHERE e.status IN (1, 2) ORDER BY first_name, last_name"), 'label', 'employee_id');
    }
}
