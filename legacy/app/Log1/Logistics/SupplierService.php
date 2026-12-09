<?php

namespace Atiera\Log1\Logistics;

use RuntimeException;

/**
 * LOG1 Suppliers: adding and editing them, accreditation (needs a TIN), blacklisting (needs a reason),
 * and what the supplier page lists (purchase orders, bills, contracts).
 */
final class SupplierService
{
    public const STATUSES = ['Pending', 'Accredited', 'Blacklisted', 'Inactive'];
    public const EWT = ['0.0100' => '1% (goods)', '0.0200' => '2% (services)', '0.0000' => 'None'];

    /** Adds ($id '') or updates a supplier from the form; returns [supplier id, true when added]. */
    public function save(string $id, array $in, string $userId): array
    {
        $name = mb_substr($in['name'], 0, 160);
        $email = $in['email'];
        $category = $in['category'];
        $existing = $id !== '' ? hr_one('SELECT supplier_id, category FROM suppliers WHERE supplier_id = ?', [$id]) : null;
        $tin = preg_replace('/[^0-9-]/', '', $in['tin']);
        if ($name === '') {
            throw new RuntimeException('Enter the supplier name.');
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email address.');
        } elseif (hr_val('SELECT 1 FROM suppliers WHERE name = ? AND supplier_id <> ?', [$name, $id])) {
            throw new RuntimeException('A supplier with that name already exists.');
        } elseif (!hr_configurable_type_is_active('supplier_category', $category) && (!$existing || $category !== $existing['category'])) {
            throw new RuntimeException('Choose an active supplier category.');
        }
        $values = [$name, $category,
            mb_substr($in['contact_person'], 0, 128) ?: null, mb_substr($in['phone'], 0, 40) ?: null, $email ?: null,
            mb_substr($in['address'], 0, 255) ?: null, $tin ?: null, $in['vat_registered'] === '0' ? 0 : 1,
            isset(self::EWT[$in['ewt_rate']]) ? (float) $in['ewt_rate'] : 0.01, max(0, min(180, (int) $in['payment_terms_days']))];
        if ($existing) {
            hr_exec('UPDATE suppliers SET name = ?, category = ?, contact_person = ?, phone = ?, email = ?, address = ?, tin = ?, vat_registered = ?, ewt_rate = ?, payment_terms_days = ?
                      WHERE supplier_id = ?', [...$values, $id]);
            hr_audit('log1.supplier.update', ['supplier_id' => $id, 'name' => $name]);
            return [$id, false];
        }
        $id = hr_uuid();
        hr_exec('INSERT INTO suppliers (name, category, contact_person, phone, email, address, tin, vat_registered, ewt_rate, payment_terms_days, supplier_id, code, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $id, erp_next_no('SUP'), $userId]);
        hr_audit('log1.supplier.create', ['supplier_id' => $id, 'name' => $name]);
        return [$id, true];
    }

    /** Sets a supplier's status; returns [supplier name, number of its open purchase orders]. */
    public function review(string $id, string $status, string $note, string $userId): array
    {
        $supplier = hr_one('SELECT * FROM suppliers WHERE supplier_id = ?', [$id]);
        $status = in_array($status, self::STATUSES, true) ? $status : null;
        $note = mb_substr($note, 0, 500);
        if (!$supplier || !$status) {
            throw new RuntimeException('Choose a status.');
        } elseif ($status === 'Accredited' && !$supplier['tin']) {
            throw new RuntimeException('Add the supplier\'s TIN (from their BIR 2303) before accrediting.');
        } elseif ($status === 'Blacklisted' && $note === '') {
            throw new RuntimeException('Write why the supplier is blacklisted.');
        }
        hr_exec('UPDATE suppliers SET status = ?, status_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE supplier_id = ?', [$status, $note ?: null, $userId, $id]);
        hr_audit('log1.supplier.' . strtolower($status), ['supplier_id' => $id, 'name' => $supplier['name'], 'note' => $note]);
        $open = (int) hr_val("SELECT COUNT(*) FROM purchase_orders WHERE supplier_id = ? AND status IN ('Pending approval', 'Issued', 'Partially received')", [$id]);
        return [$supplier['name'], $open];
    }

    public function find(string $id): ?array
    {
        return hr_one('SELECT * FROM suppliers WHERE supplier_id = ?', [$id]);
    }

    /** The supplier with the name of who reviewed it. */
    public function view(string $id): ?array
    {
        return hr_one('SELECT s.*, u.username AS reviewer FROM suppliers s LEFT JOIN users u ON u.user_id = s.reviewed_by WHERE s.supplier_id = ?', [$id]);
    }

    /** The supplier's recent purchase orders, bills, contracts and open bill total. */
    public function history(array $supplier): array
    {
        return [
            'orders' => hr_all('SELECT po_no, po_id, order_date, total, status FROM purchase_orders WHERE supplier_id = ? ORDER BY order_date DESC, po_no DESC LIMIT 20', [$supplier['supplier_id']]),
            'bills' => hr_all('SELECT bill_id, bill_no, supplier_invoice_no, invoice_date, due_date, gross_amount, status FROM fin_bills WHERE supplier_id = ? ORDER BY invoice_date DESC LIMIT 20', [$supplier['supplier_id']]),
            'contracts' => hr_all("SELECT matter_id, type, title, reference_no, end_date, status FROM legal_matters
                          WHERE supplier_id = ? OR (supplier_id IS NULL AND counterparty = ?) ORDER BY status = 'Open' DESC, end_date", [$supplier['supplier_id'], $supplier['name']]),
            'openBills' => (float) hr_val("SELECT COALESCE(SUM(gross_amount), 0) FROM fin_bills WHERE supplier_id = ? AND status = 'Open'", [$supplier['supplier_id']]),
        ];
    }

    /** Suppliers with their purchase order count and amount, filtered by status ('' all) and search text. */
    public function list(string $status, string $q): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($status !== '') {
            $where[] = 's.status = ?';
            $params[] = $status;
        }
        if ($q !== '') {
            $where[] = '(s.name LIKE ? OR s.code LIKE ? OR s.contact_person LIKE ? OR s.tin LIKE ?)';
            array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
        }
        return hr_all('SELECT s.*, (SELECT COUNT(*) FROM purchase_orders po WHERE po.supplier_id = s.supplier_id AND po.status NOT IN ("Cancelled")) AS po_count,
                            (SELECT COALESCE(SUM(po.total), 0) FROM purchase_orders po WHERE po.supplier_id = s.supplier_id AND po.status NOT IN ("Cancelled", "Pending approval")) AS purchased
                       FROM suppliers s WHERE ' . implode(' AND ', $where) . ' ORDER BY FIELD(s.status, "Accredited", "Pending", "Inactive", "Blacklisted"), s.name', $params);
    }

    /** Number of suppliers per status. */
    public function counts(): array
    {
        return array_column(hr_all('SELECT status, COUNT(*) n FROM suppliers GROUP BY status'), 'n', 'status');
    }
}
