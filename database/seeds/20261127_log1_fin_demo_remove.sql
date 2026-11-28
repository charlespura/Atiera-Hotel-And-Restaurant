-- Removes the LOG1 / FIN demo data, including anything created while testing with demo records
-- (purchase orders on demo requests, receipts, bills, vouchers and their journal entries).
-- Run before 20261120_full_hr_demo_remove.sql, which removes the demo people and accounts.
SET NAMES utf8mb4;
USE hr3_employeedbhr3;

-- Purchase orders made from demo requests or with demo suppliers, and everything after them.
CREATE TEMPORARY TABLE demo_pos AS SELECT po_id FROM purchase_orders WHERE pr_id LIKE 'demo-%' OR supplier_id LIKE 'demo-%';
CREATE TEMPORARY TABLE demo_rrs AS SELECT rr_id FROM receiving_reports WHERE po_id IN (SELECT po_id FROM demo_pos);
CREATE TEMPORARY TABLE demo_bills AS SELECT bill_id FROM fin_bills WHERE supplier_id LIKE 'demo-%';
CREATE TEMPORARY TABLE demo_vouchers AS SELECT voucher_id FROM fin_vouchers WHERE source_type = 'fin_bills' AND source_id IN (SELECT bill_id FROM demo_bills);

-- Journal entries: the seeded ones, everything the demo accounts posted, and system entries for demo records.
DELETE FROM fin_journal WHERE entry_id LIKE 'demo-%' OR created_by LIKE 'demo-user-%'
   OR (source = 'Receiving' AND source_id IN (SELECT rr_id FROM demo_rrs))
   OR (source = 'Supplier bill' AND source_id IN (SELECT bill_id FROM demo_bills))
   OR (source = 'Payment' AND source_id IN (SELECT voucher_id FROM demo_vouchers))
   OR (source = 'Sales invoice' AND source_id IN (SELECT invoice_id FROM fin_invoices WHERE customer_id LIKE 'demo-%'))
   OR (source = 'Collection' AND source_id IN (SELECT collection_id FROM fin_collections WHERE customer_id LIKE 'demo-%'))
   OR (source IN ('Stock issue', 'Maintenance parts', 'Stock count', 'Stock write-off', 'Opening stock') AND entry_id IN (
        SELECT l.entry_id FROM fin_journal_lines l WHERE l.department_id LIKE 'demo-%'));
DELETE j FROM fin_journal j WHERE j.source = 'Reversal' AND NOT EXISTS (SELECT 1 FROM (SELECT entry_id FROM fin_journal) x WHERE x.entry_id = j.source_id);

DELETE FROM fin_vouchers WHERE voucher_id IN (SELECT voucher_id FROM demo_vouchers) OR department_id LIKE 'demo-%';
-- Vouchers whose HR record is gone (for example after 20261120_full_hr_demo_remove.sql ran first).
DELETE v FROM fin_vouchers v WHERE v.status <> 'Released' AND (
     (v.source_type = 'payroll_periods' AND NOT EXISTS (SELECT 1 FROM payroll_periods p WHERE p.period_id = v.source_id))
  OR (v.source_type = 'separations' AND NOT EXISTS (SELECT 1 FROM separations s WHERE s.separation_id = v.source_id))
  OR (v.source_type = 'claims' AND NOT EXISTS (SELECT 1 FROM hr3_maindbhr3.claims c WHERE c.claim_id = v.source_id)));
DELETE FROM fin_bills WHERE bill_id IN (SELECT bill_id FROM demo_bills);
DELETE FROM receiving_reports WHERE rr_id IN (SELECT rr_id FROM demo_rrs);
DELETE FROM purchase_orders WHERE po_id IN (SELECT po_id FROM demo_pos);
DELETE FROM fin_budget_usage WHERE usage_id LIKE 'demo-%' OR department_id LIKE 'demo-%';
DELETE FROM fin_budget_overrides WHERE department_id LIKE 'demo-%';
DELETE FROM fin_budgets WHERE budget_id LIKE 'demo-%';
DELETE FROM purchase_requests WHERE pr_id LIKE 'demo-%' OR department_id LIKE 'demo-%';

DELETE FROM fin_collections WHERE customer_id LIKE 'demo-%';
DELETE FROM fin_invoices WHERE customer_id LIKE 'demo-%';
DELETE FROM fin_customers WHERE customer_id LIKE 'demo-%';

DELETE FROM log_attachments WHERE uploaded_by LIKE 'demo-%';
DELETE FROM maintenance_orders WHERE wo_id LIKE 'demo-%' OR employee_id LIKE 'demo-emp-%';
DELETE FROM assets WHERE asset_id LIKE 'demo-%';
DELETE FROM stock_requests WHERE request_id LIKE 'demo-%' OR department_id LIKE 'demo-%';
DELETE FROM stock_movements WHERE item_id LIKE 'demo-item-%';
DELETE FROM inventory_stock WHERE item_id LIKE 'demo-item-%';
DELETE FROM inventory_items WHERE item_id LIKE 'demo-item-%';
UPDATE legal_matters SET supplier_id = NULL WHERE supplier_id LIKE 'demo-%';
DELETE FROM supplier_quotes WHERE supplier_id LIKE 'demo-%';
DELETE FROM suppliers WHERE supplier_id LIKE 'demo-%';
-- The demo people, accounts, positions and the Logistics (Demo) department are removed by
-- 20261120_full_hr_demo_remove.sql (it deletes every demo-emp-, demo-user-, demo-pos- and demo-dept- row).
