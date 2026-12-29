<?php

namespace App\Log1\Logistics;

use App\Support\Db;
use App\Support\ListPage;

/**
 * The lists the inventory, assets, maintenance and purchasing pages read. A $where with $params comes from
 * Access::scopeWhere() or a filter the controller built; the SQL around it lives here.
 *
 * @phpstan-import-type Listed from ListPage
 */
final class LogisticsQueries
{
    /** @return array<int, array<string, mixed>> active stock items for a picker */
    public function stockItemOptions(): array
    {
        return Db::all('SELECT item_id, sku, name, unit FROM inventory_items WHERE is_active = 1 ORDER BY name');
    }

    /** @return array<int, array<string, mixed>> quantity on hand per item and storeroom */
    public function stockLevels(): array
    {
        return Db::all('SELECT item_id, storeroom_id, qty FROM inventory_stock');
    }

    /**
     * @param  array<int, mixed>  $params
     * @return array<int, array<string, mixed>> stock items on alias i matching $where
     */
    public function items(string $where, array $params): array
    {
        return Db::all('SELECT * FROM inventory_items i WHERE '.$where.' ORDER BY i.category, i.name', $params);
    }

    /** @return array<int, array<string, mixed>> every stock item, active first */
    public function allItems(): array
    {
        return Db::all('SELECT * FROM inventory_items ORDER BY is_active DESC, category, name');
    }

    /** @return array<string, mixed>|null */
    public function item(string $itemId): ?array
    {
        return Db::one('SELECT * FROM inventory_items WHERE item_id = ?', [$itemId]);
    }

    /** @return array<string, mixed>|null the help desk ticket a stock request came from */
    public function helpdeskTicket(string $ticketId): ?array
    {
        return Db::one('SELECT ticket_id, department_id, requester_user_id, assigned_employee_id FROM helpdesk_tickets WHERE ticket_id = ?', [$ticketId]);
    }

    /** @return array<int, array<string, mixed>> a stock request's lines with what the storeroom has on hand */
    public function stockRequestLines(string $storeroomId, string $requestId): array
    {
        return Db::all('SELECT l.line_id, l.qty_requested, l.qty_issued, i.name, i.unit, COALESCE(st.qty, 0) AS on_hand FROM stock_request_lines l JOIN inventory_items i ON i.item_id = l.item_id
                         LEFT JOIN inventory_stock st ON st.item_id = l.item_id AND st.storeroom_id = ? WHERE l.request_id = ?', [$storeroomId, $requestId]);
    }

    /**
     * One page of the stock requests on alias r, open ones first.
     *
     * @param  array<int, mixed>  $params
     * @return Listed
     */
    public function stockRequests(string $where, array $params, ListPage $list): array
    {
        $requester = "CONCAT(e.first_name, ' ', e.last_name)";

        return $list->read(
            "r.request_id, r.request_no, r.created_at, r.purpose, r.status, d.name AS department_name, s.name AS storeroom, $requester AS requester",
            'stock_requests r JOIN storerooms s ON s.storeroom_id = r.storeroom_id LEFT JOIN departments d ON d.department_id = r.department_id
             LEFT JOIN employees e ON e.employee_id = r.employee_id',
            $where, $params, "FIELD(r.status, 'Pending', 'Partially issued') DESC, r.created_at DESC, r.request_no DESC",
            ['r.request_no', 'd.name', $requester, 's.name', 'r.purpose', 'r.status'],
        );
    }

    public function movementCount(string $itemId): int
    {
        return (int) ($itemId !== ''
            ? Db::val('SELECT COUNT(*) FROM stock_movements m WHERE m.item_id = ?', [$itemId])
            : Db::val('SELECT COUNT(*) FROM stock_movements m'));
    }

    /** @return array<int, array<string, mixed>> stock movements, newest first, for one item or all ('') */
    public function movements(string $itemId, int $limit, int $offset): array
    {
        $where = $itemId !== '' ? 'WHERE m.item_id = ?' : '';

        return Db::all("SELECT m.movement_id, m.created_at, m.type, m.qty, m.total_cost, m.ref_no, m.note, i.name, i.unit, s.name AS storeroom, d.name AS department_name, u.username
                          FROM stock_movements m JOIN inventory_items i ON i.item_id = m.item_id JOIN storerooms s ON s.storeroom_id = m.storeroom_id
                          LEFT JOIN departments d ON d.department_id = m.department_id LEFT JOIN users u ON u.user_id = m.created_by
                          $where ORDER BY m.created_at DESC LIMIT ".$limit.' OFFSET '.$offset, $itemId !== '' ? [$itemId] : []);
    }

    /** @return array<int, array<string, mixed>> suppliers that are not blacklisted */
    public function suppliers(): array
    {
        return Db::all("SELECT supplier_id, name, category FROM suppliers WHERE status <> 'Blacklisted' ORDER BY name");
    }

    /** @return array<int, array<string, mixed>> active storerooms */
    public function storerooms(): array
    {
        return Db::all('SELECT storeroom_id, name FROM storerooms WHERE is_active = 1 ORDER BY name');
    }

    /** @return array<int, array<string, mixed>> who held an asset, newest first */
    public function assetHistory(string $assetId): array
    {
        return Db::all("SELECT h.assignment_id, h.issued_at, h.returned_at, h.return_condition, CONCAT(e.first_name, ' ', e.last_name) AS name
                          FROM asset_assignments h JOIN employees e ON e.employee_id = h.employee_id WHERE h.asset_id = ? ORDER BY h.issued_at DESC", [$assetId]);
    }

    /** @return array<int, array<string, mixed>> an asset's last 20 work orders */
    public function assetWorkOrders(string $assetId): array
    {
        return Db::all('SELECT wo_id, wo_no, type, issue, status, parts_cost, created_at FROM maintenance_orders WHERE asset_id = ? ORDER BY created_at DESC LIMIT 20', [$assetId]);
    }

    /**
     * @param  array<int, mixed>  $params
     * @return array<int, array<string, mixed>> assets on alias a, disposed last
     */
    public function assets(string $where, array $params): array
    {
        return Db::all("SELECT a.asset_id, a.asset_tag, a.name, a.category, a.location, a.status, a.next_maintenance, d.name AS department_name, CONCAT(e.first_name, ' ', e.last_name) AS holder
                          FROM assets a LEFT JOIN departments d ON d.department_id = a.department_id LEFT JOIN employees e ON e.employee_id = a.employee_id
                         WHERE $where ORDER BY a.status = 'Disposed', a.asset_tag", $params);
    }

    /** @return array<string, string> active and on-leave employees' names by id */
    public function employeeNames(): array
    {
        return array_column(Db::all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE status IN (1, 2) ORDER BY name"), 'name', 'employee_id');
    }

    /** @return array<int, array<string, mixed>> stock used on a work order */
    public function partsUsed(string $workOrderId): array
    {
        return Db::all("SELECT m.movement_id, m.qty, m.total_cost, i.name, i.unit FROM stock_movements m JOIN inventory_items i ON i.item_id = m.item_id
                         WHERE m.ref_type = 'maintenance_orders' AND m.ref_id = ? ORDER BY m.created_at", [$workOrderId]);
    }

    /**
     * One page of the work orders on alias w, open and urgent first.
     *
     * @param  array<int, mixed>  $params
     * @return Listed
     */
    public function workOrders(string $where, array $params, ListPage $list): array
    {
        $technician = "CONCAT(t.first_name, ' ', t.last_name)";

        return $list->read(
            "w.wo_id, w.wo_no, w.type, w.location, w.issue, w.status, w.priority, w.created_at, a.asset_tag, a.name AS asset_name, $technician AS technician",
            'maintenance_orders w LEFT JOIN assets a ON a.asset_id = w.asset_id LEFT JOIN employees t ON t.employee_id = w.assigned_to',
            $where, $params,
            "FIELD(w.status, 'Open', 'In progress') DESC, FIELD(w.priority, 'Urgent', 'High', 'Medium', 'Low'), w.created_at DESC, w.wo_no DESC",
            ['w.wo_no', 'w.issue', 'w.location', 'a.asset_tag', 'a.name', $technician, 'w.type', 'w.priority', 'w.status'],
        );
    }

    /** @return array<int, array<string, mixed>> assets with maintenance due within seven days, and their open preventive orders */
    public function assetsDueSoon(): array
    {
        return Db::all("SELECT a.asset_id, a.asset_tag, a.name, a.location, a.next_maintenance, d.name AS department_name,
                               (SELECT COUNT(*) FROM maintenance_orders w WHERE w.asset_id = a.asset_id AND w.type = 'Preventive' AND w.status IN ('Open', 'In progress')) AS open_pm
                          FROM assets a LEFT JOIN departments d ON d.department_id = a.department_id
                         WHERE a.status <> 'Disposed' AND a.next_maintenance IS NOT NULL AND a.next_maintenance <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) ORDER BY a.next_maintenance");
    }

    /** @return array<int, array<string, mixed>> a purchase order's receiving reports with their bills */
    public function receipts(string $poId): array
    {
        return Db::all('SELECT rr.rr_id, rr.rr_no, rr.received_date, rr.delivery_receipt_no, rr.quality_rating, rr.on_time, rr.total_value, rr.bill_id, s.name AS storeroom, u.username,
                               b.bill_no, b.supplier_invoice_no, b.status AS bill_status
                          FROM receiving_reports rr JOIN storerooms s ON s.storeroom_id = rr.storeroom_id LEFT JOIN users u ON u.user_id = rr.received_by
                          LEFT JOIN fin_bills b ON b.bill_id = rr.bill_id WHERE rr.po_id = ? ORDER BY rr.created_at', [$poId]);
    }

    /** @return array<int, array<string, mixed>> */
    public function purchaseRequestLines(string $prId): array
    {
        return Db::all('SELECT line_id, description, unit, qty, est_unit_cost FROM purchase_request_lines WHERE pr_id = ? ORDER BY line_id', [$prId]);
    }
}
