<?php

namespace App\Log1\Logistics;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Lookups;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Str;

/**
 * LOG1 Suppliers: adding and editing them, accreditation (needs a TIN), blacklisting (needs a reason),
 * and what the supplier page lists (purchase orders, bills, contracts).
 */
final class SupplierService
{
    public const STATUSES = ['Pending', 'Accredited', 'Blacklisted', 'Inactive'];

    public const EWT = ['0.0100' => '1% (goods)', '0.0200' => '2% (services)', '0.0000' => 'None'];

    public const FIELDS = ['name', 'email', 'category', 'tin', 'contact_person', 'phone', 'address', 'vat_registered', 'ewt_rate', 'payment_terms_days'];

    public function __construct(private BudgetGuard $budgets, private AuditTrail $audit, private Notifier $notifier) {}

    /**
     * Adds ($id '') or updates a supplier from the form; returns [supplier id, true when added].
     *
     * @param array<string, mixed> $in
     * @return array{string, bool}
     */
    public function save(string $id, array $in, string $userId): array
    {
        $in = array_map(static fn ($value): string => trim((string) $value), array_replace(array_fill_keys(self::FIELDS, ''), ['payment_terms_days' => '30'], array_filter($in, static fn ($v) => $v !== null)));
        $name = mb_substr($in['name'], 0, 160);
        $email = $in['email'];
        $category = $in['category'];
        $existing = $id !== '' ? Db::one('SELECT supplier_id, category FROM suppliers WHERE supplier_id = ?', [$id]) : null;
        $tin = preg_replace('/[^0-9-]/', '', $in['tin']);
        if ($name === '') {
            throw new RuleViolation(__('Enter the supplier name.'));
        } elseif ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuleViolation(__('Enter a valid email address.'));
        } elseif (Db::val('SELECT 1 FROM suppliers WHERE name = ? AND supplier_id <> ?', [$name, $id])) {
            throw new RuleViolation(__('A supplier with that name already exists.'));
        } elseif (! Lookups::typeIsActive('supplier_category', $category) && (! $existing || $category !== $existing['category'])) {
            throw new RuleViolation(__('Choose an active supplier category.'));
        }
        $values = [$name, $category,
            mb_substr($in['contact_person'], 0, 128) ?: null, mb_substr($in['phone'], 0, 40) ?: null, $email ?: null,
            mb_substr($in['address'], 0, 255) ?: null, $tin ?: null, $in['vat_registered'] === '0' ? 0 : 1,
            isset(self::EWT[$in['ewt_rate']]) ? (float) $in['ewt_rate'] : 0.01, max(0, min(180, (int) $in['payment_terms_days']))];
        if ($existing) {
            Db::exec('UPDATE suppliers SET name = ?, category = ?, contact_person = ?, phone = ?, email = ?, address = ?, tin = ?, vat_registered = ?, ewt_rate = ?, payment_terms_days = ?
                       WHERE supplier_id = ?', [...$values, $id]);
            $this->audit->log('log1.supplier.update', ['supplier_id' => $id, 'name' => $name]);

            return [$id, false];
        }
        $id = (string) Str::uuid();
        Db::exec('INSERT INTO suppliers (name, category, contact_person, phone, email, address, tin, vat_registered, ewt_rate, payment_terms_days, supplier_id, code, created_by)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $id, $this->budgets->nextNumber('SUP'), $userId]);
        $this->audit->log('log1.supplier.create', ['supplier_id' => $id, 'name' => $name]);
        $this->notifier->permission('supplier.manage', null, 'suppliers', $id, 'Supplier to review: '.$name,
            $name.' was added as a supplier. Check its TIN and accredit it before purchase orders are sent to it.');

        return [$id, true];
    }

    /**
     * Sets a supplier's status; returns [supplier name, number of its open purchase orders].
     *
     * @return array{mixed, int}
     */
    public function review(string $id, string $status, string $note, string $userId): array
    {
        $supplier = Db::one('SELECT * FROM suppliers WHERE supplier_id = ?', [$id]);
        $status = in_array($status, self::STATUSES, true) ? $status : null;
        $note = mb_substr($note, 0, 500);
        if (! $supplier || ! $status) {
            throw new RuleViolation(__('Choose a status.'));
        } elseif ($status === 'Accredited' && ! $supplier['tin']) {
            throw new RuleViolation(__('Add the supplier\'s TIN (from their BIR 2303) before accrediting.'));
        } elseif ($status === 'Blacklisted' && $note === '') {
            throw new RuleViolation(__('Write why the supplier is blacklisted.'));
        }
        Db::exec('UPDATE suppliers SET status = ?, status_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE supplier_id = ?', [$status, $note ?: null, $userId, $id]);
        $this->audit->log('log1.supplier.'.strtolower($status), ['supplier_id' => $id, 'name' => $supplier['name'], 'note' => $note]);
        $open = (int) Db::val("SELECT COUNT(*) FROM purchase_orders WHERE supplier_id = ? AND status IN ('Pending approval', 'Issued', 'Partially received')", [$id]);
        if ($status !== $supplier['status']) {
            $this->notifyReviewed($supplier, $status, $note, $open, $userId);
        }

        return [$supplier['name'], $open];
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return Db::one('SELECT * FROM suppliers WHERE supplier_id = ?', [$id]);
    }

    /**
     * Who added the supplier hears the review; when it can no longer be used and purchase orders are still open,
     * the people who send purchase orders hear too.
     *
     * @param array<string, mixed> $supplier
     */
    private function notifyReviewed(array $supplier, string $status, string $note, int $open, string $userId): void
    {
        $name = (string) $supplier['name'];
        $title = 'Supplier '.strtolower($status).': '.$name;
        $message = $name.' is now '.strtolower($status).'.'.($note !== '' ? ' Note: '.$note : '');
        $creator = (string) ($supplier['created_by'] ?? '');
        if ($creator !== '' && $creator !== $userId) {
            $this->notifier->user('employee', $creator, null, 'suppliers', (string) $supplier['supplier_id'], $title, $message);
        }
        if ($open > 0 && $status !== 'Accredited') {
            $this->notifier->permission('purchase.order', null, 'suppliers', (string) $supplier['supplier_id'], $title,
                $message.' '.$open.' open purchase order(s) with this supplier are not affected: cancel them in Purchase orders if needed.');
        }
    }

    /**
     * The supplier with the name of who reviewed it.
     *
     * @return array<string, mixed>|null
     */
    public function view(string $id): ?array
    {
        return Db::one('SELECT s.*, u.username AS reviewer FROM suppliers s LEFT JOIN users u ON u.user_id = s.reviewed_by WHERE s.supplier_id = ?', [$id]);
    }

    /**
     * The supplier's recent purchase orders, bills, contracts and open bill total.
     *
     * @param array<string, mixed> $supplier
     * @return array<string, mixed>
     */
    public function history(array $supplier): array
    {
        return [
            'orders' => Db::all('SELECT po_no, po_id, order_date, total, status FROM purchase_orders WHERE supplier_id = ? ORDER BY order_date DESC, po_no DESC LIMIT 20', [$supplier['supplier_id']]),
            'bills' => Db::all('SELECT bill_id, bill_no, supplier_invoice_no, invoice_date, due_date, gross_amount, status FROM fin_bills WHERE supplier_id = ? ORDER BY invoice_date DESC LIMIT 20', [$supplier['supplier_id']]),
            'contracts' => Db::all("SELECT matter_id, type, title, reference_no, end_date, status FROM legal_matters
                          WHERE supplier_id = ? OR (supplier_id IS NULL AND counterparty = ?) ORDER BY status = 'Open' DESC, end_date", [$supplier['supplier_id'], $supplier['name']]),
            'openBills' => (float) Db::val("SELECT COALESCE(SUM(gross_amount), 0) FROM fin_bills WHERE supplier_id = ? AND status = 'Open'", [$supplier['supplier_id']]),
        ];
    }

    /**
     * Suppliers with their purchase order count and amount, filtered by status ('' all) and search text.
     *
     * @return list<array<string, mixed>>
     */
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

        return Db::all("SELECT s.*, (SELECT COUNT(*) FROM purchase_orders po WHERE po.supplier_id = s.supplier_id AND po.status NOT IN ('Cancelled')) AS po_count,
                            (SELECT COALESCE(SUM(po.total), 0) FROM purchase_orders po WHERE po.supplier_id = s.supplier_id AND po.status NOT IN ('Cancelled', 'Pending approval')) AS purchased
                       FROM suppliers s WHERE ".implode(' AND ', $where)." ORDER BY FIELD(s.status, 'Accredited', 'Pending', 'Inactive', 'Blacklisted'), s.name", $params);
    }

    /**
     * Number of suppliers per status.
     *
     * @return array<array-key, int>
     */
    public function counts(): array
    {
        return array_map('intval', array_column(Db::all('SELECT status, COUNT(*) n FROM suppliers GROUP BY status'), 'n', 'status'));
    }

    /**
     * log_supplier_ratings(): deliveries, % on time and average quality per supplier, from receiving reports.
     *
     * @return array<array-key, array<string, mixed>>
     */
    public static function ratings(): array
    {
        return array_column(Db::all('SELECT po.supplier_id, COUNT(*) AS deliveries, AVG(rr.on_time) * 100 AS on_time, AVG(rr.quality_rating) AS quality
                                       FROM receiving_reports rr JOIN purchase_orders po ON po.po_id = rr.po_id GROUP BY po.supplier_id'), null, 'supplier_id');
    }
}
