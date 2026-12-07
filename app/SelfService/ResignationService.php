<?php

namespace Atiera\SelfService;

use RuntimeException;

/**
 * Self-Service resignation: the employee files it (last working day and reason) and may withdraw it while
 * it is pending; HR approves it and the department head signs the clearance (HR4 Separation).
 */
final class ResignationService
{
    /** The employee's separation in progress (pending or in clearance). */
    public function open(string $employeeId): ?array
    {
        return hr_one("SELECT * FROM separations WHERE employee_id = ? AND status IN ('Pending','Clearance') ORDER BY created_at DESC LIMIT 1", [$employeeId]);
    }

    /** The active separation type for resignations ('' when none is set up). */
    public function resignationType(): string
    {
        return (string) hr_val("SELECT name FROM hr_separation_types WHERE system_key = 'resignation' AND is_active = 1");
    }

    /** May the employee withdraw this separation (their own, still pending)? */
    public static function canWithdraw(?array $open, array $me): bool
    {
        return $open && $open['status'] === 'Pending' && $open['filed_by'] === $me['user_id'];
    }

    public function withdraw(array $open): void
    {
        hr_exec("UPDATE separations SET status = 'Cancelled' WHERE separation_id = ?", [$open['separation_id']]);
    }

    /** Files the resignation and tells HR and the department head. */
    public function file(string $type, ?string $lastDay, string $reason, array $me): void
    {
        if ($type === '') {
            throw new RuntimeException('The resignation type is not configured. Please contact HR.');
        }
        if (!$lastDay || $lastDay < date('Y-m-d')) {
            throw new RuntimeException('Choose your intended last working day.');
        }
        if (strlen($reason) < 10) {
            throw new RuntimeException('Please explain your reason briefly (10+ characters).');
        }
        $id = hr_uuid();
        hr_exec(
            'INSERT INTO separations (separation_id, employee_id, type, reason, last_day, filed_by) VALUES (?, ?, ?, ?, ?, ?)',
            [$id, $me['employee_id'], $type, $reason, $lastDay, $me['user_id']]
        );
        // HR approves the resignation; the department head (who signs the department clearance) is told too.
        $text = $me['name'] . ' filed a resignation. Last day ' . hr_date($lastDay) . '.';
        hr_notify_permission('separation.approve', $me['department_id'], 'separations', $id, 'Resignation filed', $text);
        hr_notify_permission('separation.clearance.sign', $me['department_id'], 'separations', $id, 'Resignation filed', $text, ['scope' => 'department']);
    }

    public function history(string $employeeId): array
    {
        return hr_all('SELECT * FROM separations WHERE employee_id = ? ORDER BY created_at DESC', [$employeeId]);
    }
}
