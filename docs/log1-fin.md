# LOG1 Logistics 1 and FIN Financials

Built on 2026-11-27. Both departments live in this system, like HR1–HR4 and ADM: their own sidebar sections, roles and permissions, and the same login, employee list, audit trail, notifications, global search, exports and dashboard. They connect to HR and ADM through the shared database and two helper files, not through APIs:

- [app/Fin/fin.php](../app/Fin/fin.php): `fin_post()` writes every journal entry, `fin_budget_*()` checks and records budget use, `fin_sync_hr_vouchers()` turns approved HR payments into payment vouchers, and `fin_release_voucher()` pays them.
- [app/Log1/log1.php](../app/Log1/log1.php): `log_stock_move()` is the only place stock changes (weighted average cost); `log_post_issue()` posts stock taken out; `log_po_commit()` keeps a PO's budget commitment right.

Tables, roles, permissions, the chart of accounts and the settings are in [20261127_logistics1_financials.sql](../database/migrations/20261127_logistics1_financials.sql).

## 1. Purchasing: from request to payment

```mermaid
flowchart LR
  A[Purchase request<br>department] --> B[Department head<br>approves]
  B --> C[Finance<br>budget check]
  C -->|over budget| D[Finance Manager<br>override + reason]
  C --> E[Quotations<br>Procurement]
  D --> E
  E --> F[Purchase order<br>FM from ₱50,000]
  F --> G[Receiving report<br>storeroom]
  G --> H[Supplier bill<br>3-way match]
  H --> I[Voucher approved<br>Finance Manager]
  I --> J[Payment released<br>cashier]
```

| Step | Page | Rule |
| --- | --- | --- |
| Request | [log1/logistics/requests.php](../public/log1/logistics/requests.php) | Stock items are charged to their category's account; services and equipment to the account chosen. Can be prefilled from the low-stock list. |
| Department head | same | Department scope. Nobody approves their own request. |
| Budget check | same | Per expense account: budget − committed − spent. Within budget: approved and the estimate is committed. Over budget: blocked; only `budget.override` (Finance Manager) approves, with a written reason (audit trail and FIN → Budgets). |
| Quotations | [log1/logistics/orders.php](../public/log1/logistics/orders.php) | At least one; three when the estimate is ₱50,000 or more (`three_quotes_from`). Choosing a supplier that is not the cheapest needs a reason. |
| Purchase order | same | Accredited suppliers only. VAT is added for VAT-registered suppliers. The PO is re-checked against the budget left. From ₱50,000 before VAT (`po_approval_from`) it waits for the Finance Manager; below, it is issued at once. The PR's commitment is replaced by the PO's. |
| Receiving | same | Partial deliveries allowed, never more than ordered. Stock items go into the chosen storeroom at the PO price. The delivery is rated (quality 1–5, on time) for the supplier's rating. |
| Supplier bill | [fin/financials/payables.php](../public/fin/financials/payables.php) | 3-way match: the invoice (before VAT) must equal the value of the unbilled deliveries at PO prices, within ₱1 (`invoice_tolerance`). Otherwise it is refused with the difference. A small difference is posted to 5900. |
| Approve and release | same | The person who prepared a voucher cannot approve it. The cashier releases it by bank transfer, check (reference required) or cash; the supplier's EWT (1% goods, 2% services) is withheld. A fully received and paid PO closes and frees its budget. |

Direct bills without a PO (electricity, water, services) are checked against the department's budget for the chosen account in the same way.

## 2. What each step posts in the ledger

| Event | Debit | Credit |
| --- | --- | --- |
| Delivery received (stock item) | 1200–1230 inventory by item category | 2010 Goods received not invoiced |
| Delivery received (service or equipment) | The PO line's account, by department | 2010 |
| Supplier bill for a PO | 2010 (received value), 5900 (small difference), 1300 Input VAT | 2000 Accounts payable |
| Direct bill | Chosen expense, by department; 1300 Input VAT | 2000 |
| Supplier payment | 2000 | Cash/bank (net), 2150 EWT payable |
| Stock issued to a department | 5000/5010/5200/5210/5310/5500 by category, by department | Inventory |
| Parts used on a work order | 5300 Repairs and maintenance, by department | Inventory |
| Count difference, spoilage | 5910 Inventory losses and adjustments | Inventory (or the reverse) |
| Opening stock | Inventory | 3000 Owner's capital |
| HR4 payroll released | 5100 (or 5105 for 13th month) gross pay without the service charge share, 5110 employer contributions (SSS with EC, PhilHealth, Pag-IBIG employer share), by department, and 2170 for the service charge shared | 2110 SSS, 2120 PhilHealth, 2130 Pag-IBIG (employee and employer shares), 2140 withholding tax, 2160 other deductions, cash/bank (net pay) |
| HR3 claim paid | 5140 Employee reimbursements, by department | Cash/bank |
| HR4 final pay | 5100, by department | Cash/bank |
| Sales invoice | 1110 Accounts receivable | Revenue lines by department, 2200 Output VAT |
| Collection | Cash/bank | 1110 (for an invoice) or 2300 Guest deposits (advance) |
| Void (invoice or bill) | A reversing entry | |

System entries are written once per event (`fin_journal.source` + `source_id` is unique), so a retry never doubles the books. Manual entries are saved as a Draft and posted by a second person.

### Month closing and bank matching

*FIN → Month Closing* ([ClosingController.php](../app/Http/Controllers/Fin/Financials/ClosingController.php),
[MonthClosing.php](../app/Fin/Financials/MonthClosing.php), [BankMatching.php](../app/Fin/Financials/BankMatching.php);
tables `fin_month_closings`, `fin_bank_statements`, `fin_bank_lines`, `fin_bank_matches`).

1. **Match the bank** (`ledger.post`). Add the bank's CSV file, or paste its rows, with the opening and closing balance. The
   first row names the columns: Date, Description, and either Amount, or Withdrawal and Deposit (Reference is optional).
   Lines with one certain entry match by themselves. The others are matched by hand: tick the entries that make up the
   amount (a whole day of card sales has one button), or prepare a draft entry for something only the bank knew, such as a
   fee. An entry and its reversal can be ticked as cancelling each other.
2. **Finish** works only when every bank line is matched and the bank and the books agree. The next statement starts where
   the last one ended.
3. **Close the month** (`ledger.approve`, asks for the password). Draft entries and room nights not charged yet stop it. A bank
   account not matched to the end of the month and unpaid restaurant orders are only warnings. Older open months close
   with it.
4. **After closing**, no entry can be dated in the month, whichever page it comes from. Things that already happened (a room
   night, a supplier's invoice that came late) are booked on the first open day, with the real date in the description.
   Only the last closed month can be opened again, with a reason; every closing and reopening is kept.

## 3. Connections to HR and ADM

| From → To | What happens | Where |
| --- | --- | --- |
| HR4 payroll → FIN | An approved payroll becomes a payment voucher. Releasing it in FIN posts the payroll entry, sets the period to Released and shows the payslips. *Release payroll* in HR4 now links to FIN. Sending the payroll back voids the voucher. | [hr4/payroll/periods.php](../public/hr4/payroll/periods.php), `fin_sync_hr_vouchers()` |
| HR3 claims → FIN | Approved claims in pesos become vouchers. Paying one marks the claim Paid (paid by, paid at) and notifies the employee. Claims marked paid in the mobile app since FIN went live are recorded automatically. Claims in other currencies or with ₱0 are not paid through FIN. | `fin_sync_hr_vouchers()` |
| HR4 final pay → FIN | Completing a separation creates the final-pay voucher; the separation page shows when FIN paid it. | [hr4/separation/requests.php](../public/hr4/separation/requests.php) |
| LOG1 assets → HR4 clearance | New clearance area **Logistics**, signed by `asset.manage` (Inventory Officer). It is refused while any asset or uniform is still issued to the employee. | same |
| HR2 training → FIN budget | A training session's estimated cost is committed against the paying department's 5800 budget (over budget needs `budget.override`). The trainer's bill recorded in Payables for the session replaces the commitment with the actual cost. | [hr2/training/sessions.php](../public/hr2/training/sessions.php), [fin/financials/payables.php](../public/fin/financials/payables.php) |
| HR1 requisitions → FIN budget | Approving a manpower request checks the department's 5100 budget for the rest of the year (salary × slots × months left × 13/12). Over budget needs `budget.override` and a reason; otherwise Finance raises the budget first. | [hr1/recruitment/requisitions.php](../public/hr1/recruitment/requisitions.php) |
| ADM Legal ↔ LOG1 suppliers | A contract or permit can be linked to a supplier; it shows on the supplier's page with its expiry. | [adm/administrative/legal.php](../public/adm/administrative/legal.php) |
| LOG1 documents → ADM Records | An attachment can also be filed in Documents and records (Department access, kept 10 years). | [log1/logistics/documents.php](../public/log1/logistics/documents.php) |
| Everyone → LOG1 | Every employee can report a broken item; department heads request purchases and storeroom items for their department. | |

## 4. Roles

| Role | Scope | What they do |
| --- | --- | --- |
| Employee | own | Report problems (work orders), see assets issued to them |
| Manager (department head) | department | Request and approve purchases, request storeroom items, see their budget, stock, assets and documents |
| Procurement Officer | all | Suppliers and accreditation, quotations, purchase orders |
| Inventory Officer | all | Receiving, storerooms, issue slips, counts, assets, work orders, Logistics clearance |
| Accountant | all | Budget check, supplier bills, receivables, manual journal drafts, reports |
| Finance Manager | all | Every FIN permission: approves vouchers, POs from ₱50,000, manual entries, over-budget spending; sets budgets |
| Finance (cashier) | all | Releases payments, records collections, views the ledger and reports (keeps `claims.pay` and `payroll.release`) |
| Admin, Super Admin | all | Everything in LOG1 and FIN |

The rules that need two different people (requester ≠ approver, PO creator ≠ PO approver, voucher preparer ≠ approver, journal preparer ≠ poster) are checked on every record, so even an Admin cannot do both steps alone.

## 5. Settings (`erp_settings`)

| Key | Default | Meaning |
| --- | --- | --- |
| `vat_rate` | 0.12 | VAT on purchases from VAT-registered suppliers and on sales |
| `po_approval_from` | 50000 | POs at or above this net amount wait for the Finance Manager |
| `three_quotes_from` | 50000 | Purchases at or above this estimate need three quotations |
| `invoice_tolerance` | 1.00 | Allowed difference between an invoice and the received value |
| `fin_closed_through` | blank | The last day of the last closed month. Set only by *Month Closing* |
| `fin_go_live` | import date | Claims paid outside FIN before this date are not copied into the ledger |

## 6. Try it with the demo accounts

Import `database/seeds/20261127_log1_fin_seed.sql` (after the HR and ADM demo seeds). Password for all: `Demo@12345`.

1. **demo.manager** (Kitchen head) → *LOG1 → Purchase Requests → To approve*: approve PR-DEMO-0001.
2. **demo.accountant** → *Budget check*: approve it. Open PR-DEMO-0002 too.
3. **demo.procurement** → *Purchase Orders → Ready to order*: add a quotation for PR-DEMO-0001 and create the PO.
4. **demo.inventory** → open the PO → *Receive delivery*. Receive only part of one line to see a partial delivery. Check *Inventory → Stock levels*.
5. **demo.accountant** → *FIN → Payables → Supplier bills*: record the invoice. Try a wrong amount first to see the 3-way match refuse it.
6. **demo.finmanager** → *Payments*: approve the voucher. **demo.finance** releases it.
7. **demo.finance** → *Reports*: trial balance, income statement, balance sheet, the BIR 2307 list, and the [senior citizen and PWD sales](senior-pwd-discount.md).
8. Over budget: as demo.manager request ₱90,000 of repairs (5300). demo.admin approves as department head; demo.accountant cannot pass the budget check; demo.finmanager approves over budget with a reason. See *FIN → Budgets*.
9. HR: approve a payroll in HR4 (demo.payroll computes, demo.admin approves), then release it as demo.finance in *FIN → Payments*. Approved HR3 claims appear there as well.
10. Clearance: start a separation for demo.employee. As demo.inventory, the Logistics clearance is refused until the chef uniform (AST-DEMO-0003) is returned in *Assets*.

## 7. Not built yet

- Depreciation is shown as book value on each asset but not posted monthly.
- Core 1, Core 2 and LOG2 were built on 2026-11-28 and post to FIN as described in [core1-core2-log2.md](core1-core2-log2.md).
