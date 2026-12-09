-- Removes the LOG1 / FIN sample data, including anything created while testing with sample records
-- (purchase orders on seeded requests, receipts, bills, vouchers and their journal entries).
-- Run before 20261120_full_hr_seed_remove.sql, which removes the seeded people and accounts.
SET NAMES utf8mb4;

-- Purchase orders made from seeded requests or suppliers, and everything after them.
CREATE TEMPORARY TABLE cleanup_pos AS SELECT po_id FROM purchase_orders WHERE pr_id LIKE 'pr-%' OR supplier_id LIKE 'sup-%';
CREATE TEMPORARY TABLE cleanup_receiving_reports AS SELECT rr_id FROM receiving_reports WHERE po_id IN (SELECT po_id FROM cleanup_pos);
CREATE TEMPORARY TABLE cleanup_bills AS SELECT bill_id FROM fin_bills WHERE supplier_id LIKE 'sup-%';
CREATE TEMPORARY TABLE cleanup_vouchers AS SELECT voucher_id FROM fin_vouchers WHERE source_type = 'fin_bills' AND source_id IN (SELECT bill_id FROM cleanup_bills);

-- Journal entries: the seeded ones, everything the listed accounts posted, and system entries for seeded records.
DELETE FROM fin_journal WHERE entry_id LIKE 'je-%' OR created_by LIKE 'user-%'
   OR (source = 'Receiving' AND source_id IN (SELECT rr_id FROM cleanup_receiving_reports))
   OR (source = 'Supplier bill' AND source_id IN (SELECT bill_id FROM cleanup_bills))
   OR (source = 'Payment' AND source_id IN (SELECT voucher_id FROM cleanup_vouchers))
   OR (source = 'Sales invoice' AND source_id IN (SELECT invoice_id FROM fin_invoices WHERE customer_id LIKE 'cust-%'))
   OR (source = 'Collection' AND source_id IN (SELECT collection_id FROM fin_collections WHERE customer_id LIKE 'cust-%'))
   OR (source IN ('Stock issue', 'Maintenance parts', 'Stock count', 'Stock write-off', 'Opening stock') AND entry_id IN (
        SELECT l.entry_id FROM fin_journal_lines l WHERE l.department_id LIKE 'dept-%'));

DELETE FROM fin_vouchers WHERE voucher_id IN (SELECT voucher_id FROM cleanup_vouchers) OR department_id LIKE 'dept-%';
DELETE FROM fin_bills WHERE bill_id IN (SELECT bill_id FROM cleanup_bills);
DELETE FROM receiving_reports WHERE rr_id IN (SELECT rr_id FROM cleanup_receiving_reports);
DELETE FROM purchase_orders WHERE po_id IN (SELECT po_id FROM cleanup_pos);
DELETE FROM fin_budget_usage WHERE usage_id LIKE 'use-%' OR department_id LIKE 'dept-%';
DELETE FROM fin_budget_overrides WHERE department_id LIKE 'dept-%';
DELETE FROM fin_budgets WHERE budget_id LIKE 'bud-%';
DELETE FROM purchase_requests WHERE pr_id LIKE 'pr-%' OR department_id LIKE 'dept-%';

DELETE FROM fin_collections WHERE customer_id LIKE 'cust-%';
DELETE FROM fin_invoices WHERE customer_id LIKE 'cust-%';
DELETE FROM fin_customers WHERE customer_id LIKE 'cust-%';

DELETE FROM log_attachments WHERE uploaded_by LIKE 'user-%';
DELETE FROM maintenance_orders WHERE wo_id LIKE 'wo-%' OR employee_id LIKE 'emp-%';
DELETE FROM assets WHERE asset_id LIKE 'asset-%';
DELETE FROM stock_requests WHERE request_id LIKE 'sr-%' OR department_id LIKE 'dept-%';
DELETE FROM stock_movements WHERE item_id LIKE 'item-%';
DELETE FROM inventory_stock WHERE item_id LIKE 'item-%';
DELETE FROM inventory_items WHERE item_id LIKE 'item-%';
UPDATE legal_matters SET supplier_id = NULL WHERE supplier_id LIKE 'sup-%';
DELETE FROM supplier_quotes WHERE supplier_id LIKE 'sup-%';
DELETE FROM suppliers WHERE supplier_id LIKE 'sup-%';
-- The seeded people, accounts, positions and the Logistics department are removed by
-- 20261120_full_hr_seed_remove.sql (it deletes every emp-, user-, pos- and dept- row).
