<?php

namespace Atiera\Log1\Logistics;

use RuntimeException;

/**
 * LOG1 Assets and maintenance: the asset register, issuing assets to employees and taking them back (an asset
 * still issued blocks the employee's HR4 clearance), work orders (repair or preventive), parts used on them
 * (FIN: Dr 5300 Repairs and maintenance, Cr inventory), and closing them.
 */
final class AssetService
{
    public const STATUSES = ['In use', 'In storage', 'Under repair', 'Disposed'];
    public const PRIORITIES = ['Low', 'Medium', 'High', 'Urgent'];

    public function find(?string $id): ?array
    {
        return $id ? hr_one("SELECT a.*, d.name AS department_name, CONCAT(e.first_name, ' ', e.last_name) AS holder, s.name AS supplier, po.po_no
                               FROM assets a LEFT JOIN departments d ON d.department_id = a.department_id LEFT JOIN employees e ON e.employee_id = a.employee_id
                               LEFT JOIN suppliers s ON s.supplier_id = a.supplier_id LEFT JOIN purchase_orders po ON po.po_id = a.po_id WHERE a.asset_id = ?", [$id]) : null;
    }

    public function workOrder(?string $id): ?array
    {
        return $id ? hr_one("SELECT w.*, a.asset_tag, a.name AS asset_name, d.name AS department_name, CONCAT(r.first_name, ' ', r.last_name) AS reporter, r.user_id AS reporter_user_id,
                                    CONCAT(t.first_name, ' ', t.last_name) AS technician
                               FROM maintenance_orders w LEFT JOIN assets a ON a.asset_id = w.asset_id LEFT JOIN departments d ON d.department_id = w.department_id
                               LEFT JOIN employees r ON r.employee_id = w.employee_id LEFT JOIN employees t ON t.employee_id = w.assigned_to WHERE w.wo_id = ?", [$id]) : null;
    }

    /**
     * Registers ($id '') or updates an asset from the form; returns its id. $in holds the form's strings, with
     * purchase_date and next_maintenance as dates (or null) and cost as a number.
     */
    public function save(string $id, array $in): string
    {
        $name = mb_substr($in['name'], 0, 160);
        if ($name === '') {
            throw new RuntimeException('Enter the asset name.');
        }
        $old = $id !== '' ? $this->find($id) : null;
        $category = $in['category'];
        if (!hr_configurable_type_is_active('asset_category', $category) && (!$old || $category !== $old['category'])) {
            throw new RuntimeException('Choose an active asset category.');
        }
        $every = $in['maintenance_every_days'] !== '' ? max(1, (int) $in['maintenance_every_days']) : null;
        $next = $in['next_maintenance'] ?: ($every ? date('Y-m-d', strtotime("+$every days")) : null);
        $values = [$name, $category, mb_substr($in['serial_no'], 0, 64) ?: null,
            mb_substr($in['location'], 0, 128) ?: null, $in['department_id'] ?: null, $in['supplier_id'] ?: null, $in['po_id'] ?: null,
            $in['purchase_date'], max(0, $in['cost']), $in['useful_life_months'] !== '' ? max(1, (int) $in['useful_life_months']) : null,
            in_array($in['item_condition'], ['Good', 'Fair', 'Poor'], true) ? $in['item_condition'] : 'Good', $every, $next, mb_substr($in['notes'], 0, 500) ?: null];
        if ($old) {
            $status = in_array($in['status'], self::STATUSES, true) ? $in['status'] : $old['status'];
            if ($status === 'Disposed' && $old['employee_id']) {
                throw new RuntimeException('Take the asset back from ' . $old['holder'] . ' before disposing of it.');
            }
            hr_exec('UPDATE assets SET name = ?, category = ?, serial_no = ?, location = ?, department_id = ?, supplier_id = ?, po_id = ?, purchase_date = ?, cost = ?,
                            useful_life_months = ?, item_condition = ?, maintenance_every_days = ?, next_maintenance = ?, notes = ?, status = ? WHERE asset_id = ?', [...$values, $status, $id]);
            hr_audit('log1.asset.update', ['asset_tag' => $old['asset_tag'], 'status' => $status]);
            return $id;
        }
        $id = hr_uuid();
        hr_exec('INSERT INTO assets (name, category, serial_no, location, department_id, supplier_id, po_id, purchase_date, cost, useful_life_months, item_condition,
                                     maintenance_every_days, next_maintenance, notes, asset_id, asset_tag) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $id, erp_next_no('AST')]);
        hr_audit('log1.asset.create', ['asset_id' => $id, 'name' => $name]);
        return $id;
    }

    /** An asset that is not disposed of. */
    public function active(string $id): array
    {
        $asset = $this->find($id);
        if (!$asset || $asset['status'] === 'Disposed') {
            throw new RuntimeException('Asset not found.');
        }
        return $asset;
    }

    /** Issues the asset to an active employee and tells them; returns the employee's name. */
    public function issue(array $asset, string $employeeId, string $note, array $me): string
    {
        $employee = hr_employee($employeeId);
        if (!$employee || !in_array((int) $employee['status'], [1, 2], true)) {
            throw new RuntimeException('Choose an active employee.');
        }
        if ($asset['employee_id']) {
            throw new RuntimeException('It is still issued to ' . $asset['holder'] . '. Take it back first.');
        }
        erp_tx(static function () use ($asset, $employee, $me, $note) {
            hr_exec("UPDATE assets SET employee_id = ?, department_id = COALESCE(department_id, ?), status = 'In use' WHERE asset_id = ?", [$employee['employee_id'], $employee['department_id'], $asset['asset_id']]);
            hr_exec(
                'INSERT INTO asset_assignments (assignment_id, asset_id, employee_id, issued_by, note) VALUES (?, ?, ?, ?, ?)',
                [hr_uuid(), $asset['asset_id'], $employee['employee_id'], $me['user_id'], mb_substr($note, 0, 255) ?: null]
            );
        });
        hr_audit('log1.asset.issue', ['asset_tag' => $asset['asset_tag'], 'employee_id' => $employee['employee_id']], $employee['user_id']);
        if ($employee['user_id']) {
            hr_notify('employee', $employee['user_id'], null, 'assets', $asset['asset_id'], 'Asset issued to you', $asset['asset_tag'] . ' ' . $asset['name'] . ' is now under your name. Return it when you leave.');
        }
        return $employee['full_name'];
    }

    /** Takes the asset back in the given condition ('Lost' disposes of it); returns the condition recorded. */
    public function takeBack(array $asset, string $condition, string $note, array $me): string
    {
        if (!$asset['employee_id']) {
            throw new RuntimeException('This asset is not issued to anyone.');
        }
        $condition = in_array($condition, ['Good', 'Fair', 'Poor', 'Lost'], true) ? $condition : 'Good';
        erp_tx(static function () use ($asset, $condition, $me, $note) {
            hr_exec(
                'UPDATE asset_assignments SET returned_at = NOW(), returned_by = ?, return_condition = ?, note = CONCAT_WS(" · ", note, ?) WHERE asset_id = ? AND returned_at IS NULL',
                [$me['user_id'], $condition, mb_substr($note, 0, 255) ?: null, $asset['asset_id']]
            );
            hr_exec(
                'UPDATE assets SET employee_id = NULL, status = ?, item_condition = ? WHERE asset_id = ?',
                [$condition === 'Lost' ? 'Disposed' : 'In storage', $condition === 'Lost' ? $asset['item_condition'] : $condition, $asset['asset_id']]
            );
        });
        hr_audit('log1.asset.return', ['asset_tag' => $asset['asset_tag'], 'employee_id' => $asset['employee_id'], 'condition' => $condition]);
        return $condition;
    }

    /**
     * Reports a problem with an asset or at a location; a repair puts the asset under repair. Only maintenance
     * ($canMaintain) can raise a preventive one. Returns [work order id, number].
     */
    public function createWorkOrder(string $assetId, string $issue, string $location, string $type, string $priority, bool $canMaintain, ?string $sessionDepartmentId, array $me): array
    {
        $asset = $assetId !== '' ? $this->find($assetId) : null;
        $issue = mb_substr($issue, 0, 500);
        $location = mb_substr($location, 0, 128) ?: ($asset['location'] ?? null);
        if (!$me['employee_id']) {
            throw new RuntimeException('Your account is not linked to an employee record.');
        }
        if ($issue === '' || (!$asset && !$location)) {
            throw new RuntimeException('Describe the problem and choose the asset or write the location (room number, outlet).');
        }
        $preventive = $type === 'Preventive' && $canMaintain;
        $id = hr_uuid();
        $no = erp_tx(static function () use ($id, $asset, $location, $me, $issue, $preventive, $priority, $sessionDepartmentId) {
            $no = erp_next_no('WO');
            hr_exec(
                'INSERT INTO maintenance_orders (wo_id, wo_no, asset_id, location, department_id, employee_id, type, priority, issue) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $no, $asset['asset_id'] ?? null, $location, $asset['department_id'] ?? $sessionDepartmentId, $me['employee_id'],
                 $preventive ? 'Preventive' : 'Repair', in_array($priority, self::PRIORITIES, true) ? $priority : 'Medium', $issue]
            );
            if ($asset && !$preventive) {
                hr_exec("UPDATE assets SET status = 'Under repair' WHERE asset_id = ? AND status <> 'Disposed'", [$asset['asset_id']]);
            }
            return $no;
        });
        hr_notify_permission(
            'maintenance.manage',
            null,
            'maintenance_orders',
            $id,
            ($preventive ? 'Preventive maintenance' : 'Repair request') . ' ' . $no,
            ($asset ? $asset['asset_tag'] . ' ' . $asset['name'] : $location) . ': ' . $issue
        );
        return [$id, $no];
    }

    /** A work order that is still open or in progress. */
    public function openWorkOrder(string $id): array
    {
        $wo = $this->workOrder($id);
        if (!$wo || in_array($wo['status'], ['Done', 'Cancelled'], true)) {
            throw new RuntimeException('This work order is closed.');
        }
        return $wo;
    }

    /**
     * Assigns a technician (checked against their leave and shifts for the next 4 hours) and the priority, and
     * starts the work; returns a warning about the technician's availability, if any.
     */
    public function assign(array $wo, string $technicianId, string $priority): ?string
    {
        $tech = $technicianId !== '' ? hr_employee($technicianId) : null;
        $availability = $tech ? wf_check($tech['employee_id'], date('Y-m-d H:i:s'), date('Y-m-d H:i:s', strtotime('+4 hours')), $tech['full_name']) : ['block' => null, 'warn' => null];
        if ($availability['block']) {
            throw new RuntimeException($availability['block'] . ' Assign another technician.');
        }
        hr_exec(
            "UPDATE maintenance_orders SET assigned_to = ?, priority = ?, status = 'In progress' WHERE wo_id = ?",
            [$tech['employee_id'] ?? null, in_array($priority, self::PRIORITIES, true) ? $priority : $wo['priority'], $wo['wo_id']]
        );
        if ($tech && $tech['user_id']) {
            hr_notify('employee', $tech['user_id'], null, 'maintenance_orders', $wo['wo_id'], 'Work order assigned: ' . $wo['wo_no'], ($wo['asset_name'] ?? $wo['location']) . ': ' . $wo['issue']);
        }
        return $availability['warn'] ?: null;
    }

    /** Takes parts out of a storeroom for the work order, charged to the department's repairs; returns [item, value]. */
    public function useParts(array $wo, string $itemId, string $storeroomId, float $qty, ?string $sessionDepartmentId): array
    {
        $item = hr_one('SELECT * FROM inventory_items WHERE item_id = ? AND is_active = 1', [$itemId]);
        $room = hr_one('SELECT * FROM storerooms WHERE storeroom_id = ? AND is_active = 1', [$storeroomId]);
        if (!$item || !$room || $qty <= 0) {
            throw new RuntimeException('Choose the part, the storeroom and the quantity used.');
        }
        $departmentId = $wo['department_id'] ?: $sessionDepartmentId;
        if (!$departmentId) {
            throw new RuntimeException('Set the asset\'s department first, so the parts are charged to it.');
        }
        $value = erp_tx(static function () use ($item, $room, $qty, $wo, $departmentId) {
            $value = log_stock_move(
                $item['item_id'],
                $room['storeroom_id'],
                -$qty,
                null,
                ['type' => 'Issue', 'ref_type' => 'maintenance_orders', 'ref_id' => $wo['wo_id'], 'ref_no' => $wo['wo_no'], 'department_id' => $departmentId, 'note' => 'Parts for ' . $wo['wo_no']]
            );
            log_post_issue('Maintenance parts', hr_uuid(), $departmentId, 'Parts used on ' . $wo['wo_no'], [[$item['category'], $value]], '5300');
            hr_exec("UPDATE maintenance_orders SET parts_cost = parts_cost + ?, status = IF(status = 'Open', 'In progress', status) WHERE wo_id = ?", [$value, $wo['wo_id']]);
            return $value;
        });
        return [$item, $value];
    }

    /**
     * Completes ($done) or cancels the work order with what was done or why: the asset is back in use (a
     * preventive job sets its next date), a vehicle is available again, and the reporter is told.
     */
    public function close(array $wo, bool $done, string $resolution): void
    {
        $resolution = mb_substr($resolution, 0, 500);
        if ($resolution === '') {
            throw new RuntimeException($done ? 'Write what was done.' : 'Write why it is cancelled.');
        }
        erp_tx(static function () use ($wo, $done, $resolution) {
            hr_exec('UPDATE maintenance_orders SET status = ?, resolution = ?, completed_at = NOW() WHERE wo_id = ?', [$done ? 'Done' : 'Cancelled', $resolution, $wo['wo_id']]);
            if ($wo['asset_id']) {
                hr_exec("UPDATE assets SET status = IF(status = 'Under repair', 'In use', status),
                                next_maintenance = IF(? AND maintenance_every_days IS NOT NULL, DATE_ADD(CURDATE(), INTERVAL maintenance_every_days DAY), next_maintenance)
                          WHERE asset_id = ?", [$done && $wo['type'] === 'Preventive' ? 1 : 0, $wo['asset_id']]);
            }
        });
        if ($wo['vehicle_id']) {
            // LOG2: a repaired vehicle goes back on the dispatch list.
            hr_exec("UPDATE fleet_vehicles SET status = 'Available' WHERE vehicle_id = ? AND status = 'Under maintenance'", [$wo['vehicle_id']]);
        }
        hr_audit('log1.work_order.' . ($done ? 'done' : 'cancel'), ['wo_no' => $wo['wo_no'], 'parts_cost' => $wo['parts_cost']]);
        if ($wo['reporter_user_id']) {
            hr_notify('employee', $wo['reporter_user_id'], null, 'maintenance_orders', $wo['wo_id'], $wo['wo_no'] . ($done ? ' fixed' : ' cancelled'), $resolution);
        }
    }

    public function openWorkOrderCount(): int
    {
        return (int) hr_val("SELECT COUNT(*) FROM maintenance_orders WHERE status IN ('Open', 'In progress')");
    }

    /** Assets due for maintenance within 7 days. */
    public function dueCount(): int
    {
        return (int) hr_val("SELECT COUNT(*) FROM assets WHERE status <> 'Disposed' AND next_maintenance IS NOT NULL AND next_maintenance <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)");
    }

    /** Supplier, department and order date of a PO, to fill a new asset from it. */
    public function orderDefaults(string $poId): ?array
    {
        return hr_one('SELECT supplier_id, department_id, order_date FROM purchase_orders WHERE po_id = ?', [$poId]);
    }

    /** Asset id => "tag · name · location" for assets not disposed of. */
    public function pickList(): array
    {
        $map = [];
        foreach (hr_all("SELECT asset_id, asset_tag, name, location FROM assets WHERE status <> 'Disposed' ORDER BY asset_tag") as $a) {
            $map[$a['asset_id']] = $a['asset_tag'] . ' · ' . $a['name'] . ($a['location'] ? ' · ' . $a['location'] : '');
        }
        return $map;
    }
}
