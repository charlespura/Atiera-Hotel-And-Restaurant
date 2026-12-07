# Logistics 1 and Financials guide (LOG1, FIN): purchasing, storerooms, assets, payments, budgets
Source: /log1/logistics/requests.php

This guide explains how the Logistics 1 and Financials pages work. It describes the system's workflow only and does not set company policy. Current requests, stock, budgets and payments come from live system data. Each page shows only what the signed-in person's role allows.

## Who uses LOG1 and FIN

Every employee can report a broken item and see assets issued to them. Department heads request purchases and storeroom items for their department, approve their department's purchase requests and see their budget. Procurement handles suppliers, quotations and purchase orders. The storekeeper receives deliveries, issues items, counts stock and handles assets and repairs. The accountant checks budgets and records supplier bills and invoices. The Finance Manager approves payments, large purchase orders and spending over budget. The cashier releases payments and records collections.

## Requesting a purchase / bumili, purchase request, PR

1. Open LOG1 → Purchase Requests (/log1/logistics/requests.php) and choose New purchase request.
2. Add each item: pick a stock item, or describe a service or equipment, with the quantity and an estimated unit cost.
3. Send it. The department head approves it, then Finance checks the department's budget.
4. Within budget, the request is approved and Procurement orders it. Over budget, it is blocked; only a Finance Manager can approve it over budget, with a written reason.
5. Nobody can approve their own request. You can cancel your request until it is ordered.

From the Inventory page, "Request purchase of low-stock items" fills a purchase request with the items at or below their reorder level.

## Quotations and purchase orders / quotation, canvass, PO

Procurement records the suppliers' quotations: one is enough below ₱50,000; from ₱50,000 three are needed. Choosing a supplier that is not the cheapest needs a reason. Only accredited suppliers can receive a purchase order. A purchase order of ₱50,000 or more before VAT waits for the Finance Manager before it is sent.

## Receiving a delivery / delivery, receiving report, dumating na ang order

The storekeeper opens the purchase order (LOG1 → Purchase Orders → To receive) and records what arrived, the storeroom, the delivery receipt number and the quality. Partial deliveries are allowed. Stock goes up at the purchase order price, and Finance is told to record the supplier's invoice.

## Requesting items from the storeroom / kumuha ng supplies, amenities, issue slip

1. Open LOG1 → Inventory → Requests (/log1/logistics/inventory.php).
2. Choose the storeroom, the purpose and the items with quantities, then send.
3. The storekeeper issues what is available. The value is charged to your department's budget.

## Reporting a broken item / sira, repair, aircon, maintenance, work order

1. Open LOG1 → Assets & Maintenance (/log1/logistics/assets.php).
2. Under Report a problem, choose the asset if you know it, or write the location (for example the room number), describe the problem and choose the priority.
3. Maintenance assigns a technician, may use spare parts from the storeroom, and marks the work order done. You are notified when it is fixed.

Assets such as uniforms and tools can be issued to an employee. They must be returned before the Logistics clearance can be signed when the employee leaves.

## Payments / bayad, voucher, release payroll, claim payment

Supplier bills are recorded in FIN → Payables (/fin/financials/payables.php) only when the invoice matches the purchase order and the delivery (3-way match). The Finance Manager approves the payment voucher and the cashier releases it; withholding tax (EWT) is deducted. Approved payroll from HR4, approved claims from HR3 and the final pay of employees who left come to the same payment list already approved; the cashier releases them. Employees see their payslips after payroll is released, and a claim shows Paid after it is paid.

## Budgets / budget, over budget, may budget pa ba

FIN → Budgets (/fin/financials/budgets.php) shows each department's yearly budget per account, what is committed (approved requests and open purchase orders), what is spent (bills, payroll, claims) and what is left. Department heads see their own department. Manpower requests in HR1 are also checked against the salaries budget.

## Receivables and reports / invoice, official receipt, financial statements

Finance records invoices to corporate customers and travel agencies, and payments or deposits with an official receipt number (FIN → Receivables). FIN → Reports shows the trial balance, income statement, balance sheet, aging of receivables and payables, VAT, and the expanded withholding tax per supplier for the BIR 2307.
