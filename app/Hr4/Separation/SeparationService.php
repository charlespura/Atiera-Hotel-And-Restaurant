<?php

namespace Atiera\Hr4\Separation;

use Atiera\Exceptions\ValidationException;

/**
 * HR4 Separation: record and approve a separation, sign each clearance area (HR3 and Logistics check for open
 * items first), the exit interview, final pay deductions, and completing it (final pay becomes a FIN payment
 * voucher; the account is deactivated). Needs app/Support/hr4/hr4.php and app/Support/log1/log1.php, which the
 * controller loads.
 */
final class SeparationService
{
    public const AREAS = ['Department', 'HR3', 'IT', 'Logistics', 'Payroll', 'Finance'];

    /**
     * Who signs which clearance item, by permission: whoever approves separations signs any line; the department line
     * is the employee's department head (clearance at department scope); HR3, Payroll and Finance each have their own
     * separation.clearance.* permission (RBAC → Matrix).
     */
    public static function canSign(string $area, array $employee): bool
    {
        if (!hr_can('separation.clearance.sign', hr_target($employee))) {
            return false;
        }
        if (hr_can('separation.approve')) {
            return true;
        }
        return match ($area) {
            'Department' => hr_scope('separation.clearance.sign') === 'department'
                && hr_can('separation.clearance.sign', ['department_id' => $employee['department_id'], 'employee_id' => null]),
            'HR3' => hr_can('separation.clearance.hr3'),
            'Payroll' => hr_can('separation.clearance.payroll'),
            'Finance' => hr_can('separation.clearance.finance'),
            'Logistics' => hr_can('asset.manage'), // LOG1: every issued asset returned
            default => false,
        };
    }

    /** Names of the active separation types. */
    public function types(): array
    {
        return array_column(hr_all('SELECT name FROM hr_separation_types WHERE is_active = 1 ORDER BY name'), 'name');
    }

    /** The name of the active Resignation type ('' when none). */
    public function resignationType(): string
    {
        return (string) hr_val("SELECT name FROM hr_separation_types WHERE system_key = 'resignation' AND is_active = 1");
    }

    public function find(string $separationId): ?array
    {
        return hr_one('SELECT * FROM separations WHERE separation_id = ?', [$separationId]);
    }

    /** Records a separation (pending approval) and returns its id. */
    public function create(string $employeeId, string $type, ?string $lastDay, string $reason, array $types, string $userId): string
    {
        $target = hr_employee($employeeId);
        if (!$target || !in_array($type, $types, true) || !$lastDay || $reason === '') {
            throw new ValidationException('Choose the employee, type, last day and reason.');
        }
        if (hr_val("SELECT 1 FROM separations WHERE employee_id = ? AND status IN ('Pending','Clearance')", [$target['employee_id']])) {
            throw new ValidationException('This employee already has a separation in progress.');
        }
        $id = hr_uuid();
        hr_exec(
            'INSERT INTO separations (separation_id, employee_id, type, reason, last_day, filed_by) VALUES (?, ?, ?, ?, ?, ?)',
            [$id, $target['employee_id'], $type, $reason, $lastDay, $userId]
        );
        return $id;
    }

    /** Approves a pending separation: clearance items are created for each area and the signers are told. */
    public function approve(array $separation, array $employee, string $userId): void
    {
        if ($separation['status'] !== 'Pending') {
            throw new ValidationException('Only a pending separation can be approved.');
        }
        hr_tx(function () use ($separation, $userId) {
            hr_exec("UPDATE separations SET status = 'Clearance', approved_by = ?, approved_at = NOW() WHERE separation_id = ?", [$userId, $separation['separation_id']]);
            foreach (self::AREAS as $area) {
                hr_exec('INSERT IGNORE INTO clearance_items (separation_id, area) VALUES (?, ?)', [$separation['separation_id'], $area]);
            }
        });
        hr_notify_permission(
            'separation.clearance.sign',
            $employee['department_id'],
            'separations',
            $separation['separation_id'],
            'Clearance to sign',
            $employee['full_name'] . ' is leaving on ' . hr_date($separation['last_day']) . '. Sign your area on the Separation page.'
        );
    }

    public function reject(string $separationId): void
    {
        hr_exec("UPDATE separations SET status = 'Rejected' WHERE separation_id = ? AND status = 'Pending'", [$separationId]);
    }

    /** Signs one clearance area; HR3 needs no open leave, timesheets or claims, Logistics no issued assets. */
    public function sign(string $separationId, string $area, array $employee, string $remarks, string $userId): void
    {
        if ($area === 'HR3' && ($issues = hr4_hr3_clearance_issues($employee))) {
            throw new ValidationException('HR3 cannot clear yet: ' . implode(', ', $issues) . '.');
        }
        if ($area === 'Logistics' && ($assets = log_employee_open_assets($employee['employee_id']))) {
            throw new ValidationException('Logistics cannot clear yet: still issued ' . implode(', ', array_map(static fn ($a) => $a['asset_tag'] . ' ' . $a['name'], $assets))
                . '. Record the return in LOG1 → Assets (or mark it lost and add a deduction).');
        }
        hr_exec(
            "UPDATE clearance_items SET status = 'Cleared', remarks = ?, signed_by = ?, signed_at = NOW() WHERE separation_id = ? AND area = ?",
            [$remarks ?: null, $userId, $separationId, $area]
        );
    }

    /** Saves the exit interview ($in: main_reason, rating_job, rating_manager, rating_pay, comments); ratings are kept within 1–5. */
    public function saveExitInterview(string $separationId, array $in, bool $wouldReturn): void
    {
        hr_exec(
            'INSERT INTO exit_interviews (separation_id, main_reason, rating_job, rating_manager, rating_pay, would_return, comments) VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE main_reason = VALUES(main_reason), rating_job = VALUES(rating_job), rating_manager = VALUES(rating_manager),
                                         rating_pay = VALUES(rating_pay), would_return = VALUES(would_return), comments = VALUES(comments)',
            [$separationId, $in['main_reason'] ?: 'Other', max(1, min(5, (int) $in['rating_job'])), max(1, min(5, (int) $in['rating_manager'])),
             max(1, min(5, (int) $in['rating_pay'])), $wouldReturn ? 1 : 0, $in['comments'] ?: null]
        );
    }

    public function setDeductions(string $separationId, float $amount): void
    {
        hr_exec('UPDATE separations SET other_deductions = ? WHERE separation_id = ?', [max(0, $amount), $separationId]);
    }

    /**
     * Completes a separation once every clearance item is signed: final pay is computed and becomes a FIN payment
     * voucher, the employee is separated and their account deactivated. Returns the final pay total.
     */
    public function complete(array $separation, array $employee): float
    {
        if ($separation['status'] !== 'Clearance') {
            throw new ValidationException('Approve the separation and finish clearance first.');
        }
        if ((int) hr_val("SELECT COUNT(*) FROM clearance_items WHERE separation_id = ? AND status <> 'Cleared'", [$separation['separation_id']]) > 0) {
            throw new ValidationException('Every clearance item must be signed first.');
        }
        $finalPay = hr4_final_pay($separation, $employee);
        hr4_complete_separation($separation, $employee, $finalPay);
        if ($finalPay['total'] > 0) {
            fin_sync_hr_vouchers(); // final pay becomes a FIN payment voucher
            hr_notify_permission(
                'disbursement.release',
                null,
                'fin_vouchers',
                (string) hr_val("SELECT voucher_id FROM fin_vouchers WHERE source_type = 'separations' AND source_id = ?", [$separation['separation_id']]),
                'Final pay to release',
                $employee['full_name'] . ': ' . hr_money($finalPay['total']) . '. Release it in FIN → Payments.'
            );
        }
        return $finalPay['total'];
    }

    /** The separation's clearance items by area, with who signed them. */
    public function items(string $separationId): array
    {
        return array_column(hr_all("SELECT c.*, u.username FROM clearance_items c LEFT JOIN users u ON u.user_id = c.signed_by WHERE c.separation_id = ?", [$separationId]), null, 'area');
    }

    public function exitInterview(string $separationId): ?array
    {
        return hr_one('SELECT * FROM exit_interviews WHERE separation_id = ?', [$separationId]);
    }

    /** Final pay: computed while the separation is open, as recorded once it is completed. */
    public function finalPay(array $separation, ?array $employee): ?array
    {
        return $separation['status'] !== 'Completed' ? hr4_final_pay($separation, $employee) : json_decode((string) $separation['final_pay_breakdown'], true);
    }

    /** The FIN voucher of a completed separation's final pay. */
    public function finalPayVoucher(string $separationId): ?array
    {
        return hr_one("SELECT voucher_no, status, released_at FROM fin_vouchers WHERE source_type = 'separations' AND source_id = ?", [$separationId]);
    }

    /** Separations the viewer may see (all for company-wide approvers, else their clearance scope), open ones first. */
    public function list(bool $all): array
    {
        [$scopeSql, $scopeParams] = $all ? ['1 = 1', []] : hr_scope_filter('separation.clearance.sign');
        return hr_all(
            "SELECT s.*, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name,
                    (SELECT COUNT(*) FROM clearance_items c WHERE c.separation_id = s.separation_id AND c.status = 'Cleared') AS cleared
               FROM separations s JOIN employees e ON e.employee_id = s.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
              WHERE $scopeSql AND s.status <> 'Cancelled'
              ORDER BY FIELD(s.status, 'Pending', 'Clearance', 'Completed', 'Rejected'), s.last_day",
            $scopeParams
        );
    }
}
