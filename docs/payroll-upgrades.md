# Payroll: employer shares, loans, service charge, remittances and year-end tax

These features extend HR4 payroll ([app/Support/hr4/hr4.php](../app/Support/hr4/hr4.php)). Payroll still runs **compute → approve → release in FIN**. Each feature below adds to that flow; none adds a new place where money is paid.

## Employer shares

Migration: `database/migrations/20261209_payroll_employer_shares.sql`

Each regular payslip records what ATIERA pays **on top of** the salary. These amounts are never deducted from the employee:

| | Rate (setting) | Per semi-monthly payslip |
| --- | --- | --- |
| SSS employer share | 10% of the monthly salary credit (`sss_employer_rate`) | half |
| SSS EC | ₱10 below a ₱15,000 credit, ₱30 from ₱15,000 (`sss_ec_low`, `sss_ec_high`, `sss_ec_threshold`) | half |
| PhilHealth employer share | 2.5% (`philhealth_employer_rate`) | half |
| Pag-IBIG employer share | 2% of up to ₱10,000 (`pagibig_employer_rate`) | half |

The payslip shows them under "Paid by ATIERA for you". When FIN releases the payroll it debits **5110 Employer contributions** (by department) and credits the employer share to 2110 / 2120 / 2130 together with the employee share. Rates are on **Payroll → Rates and tax table**; check them against the latest circulars.

## Loans and cash advances

Migrations: `database/migrations/20261210_loans_cash_advances.sql` and `database/migrations/20261226_configurable_hr_types.sql` · Rules: [app/Support/hr4/loans.php](../app/Support/hr4/loans.php)

| Who | Page | What they do |
| --- | --- | --- |
| Every employee (`loan.request`) | Self-Service → **My loans** ([hr4/loans/my-loans.php](../public/hr4/loans/my-loans.php)) | Asks for an active company loan type, sees balances and the payrolls still to come, cancels a pending request |
| HR head (`loan.approve`, Admin) | HR4 → **Loans & Advances** ([hr4/loans/requests.php](../public/hr4/loans/requests.php)) | Approves or rejects (a note is required to reject), cancels an approved loan before it is paid out. Nobody approves their own loan. |
| Payroll officer (`loan.manage`) | same page | Enters government loans from the agency's billing, sees every loan, stops deductions with a note; configures types under Loans → Configure → Loan types |
| Finance (`disbursement.release`) | FIN → Payments | Pays out the approved loan like any voucher (payee type *Employee loan*) |

### Company loans

The rules:

- **No interest.**
- At most **one month's salary** (`loan_max_salary_months`), repaid over at most **12 payrolls** (`loan_max_installments`).
- Only one company loan open at a time.
- Each company loan type has a configured non-cash Asset receivable account. HR locks its name, workflow and account mapping once a loan uses it.

The process:

1. The employee asks in Self-Service. Approvers get a bell notification.
2. HR approves. That creates a FIN payment voucher, and the cashiers are notified.
3. Finance releases the voucher. This posts to the loan type's configured receivable account / Cr cash. The loan becomes *Active*, and the employee is told what each payroll will deduct.
4. Every payroll ending from that day on deducts one installment (the last one is smaller), until the loan is *Paid*.

### Government loans

The payroll officer configures the type's agency and Liability account, then enters:

- the agency loan number,
- the **monthly amortization**,
- the months still to pay, and
- the first payroll date.

Each semi-monthly payroll deducts half of the amortization. FIN credits the configured Liability account. SSS and Pag-IBIG deductions appear on their agency reports; other agency deductions appear in **Other loans**, with the configured agency name shown.

### How payroll deducts

- Government loans come first, then company loans.
- The total never exceeds the pay left after SSS, PhilHealth, Pag-IBIG, tax and benefits. What does not fit waits for the next payroll.
- Recomputing a payroll replaces its deductions; it never doubles them.
- Two payroll periods that are open at the same time never take the same installment.
- A deduction counts as paid only when its payroll is released in FIN. That is also when a fully paid loan closes and the employee is notified.

The payslip lists each loan with its number. The FIN payroll entry credits the account configured for each loan type instead of "other deductions".

### Final pay

When someone leaves, the company loans still owed come off the final pay (as far as it covers them). The separation page shows the line "Less loans and cash advances". When the separation is completed:

- the loans are settled, or marked *Stopped* with the amount still owed;
- government loans are stopped (their balance is settled with the agency);
- requests not yet paid out are cancelled.

FIN posts final pay as Dr 5100 (pay earned) / Cr the configured company-loan receivable accounts / Cr cash.

### Configuring HR types

Loan, benefit and separation types each have a Configure page in their own module. Types used by records can be deactivated but keep their label and history. Loan setup also chooses whether a type is a company or government workflow, the agency name and its accounting account. Existing Leave types and Claims expense types already have Configure pages.

## Service charge (RA 11360)

Migration: `database/migrations/20261211_service_charge.sql` · Rules: [app/Support/hr4/service-charge.php](../app/Support/hr4/service-charge.php) · Page: **Payroll → Service charge** ([hr4/payroll/service-charge.php](../public/hr4/payroll/service-charge.php))

The Service Charge Law gives 100% of the service charge collected to the covered employees, shared equally, at least twice a month. The system handles it in three places.

**1. CORE2 collects it.**

- Dine-in and room-service bills and banquets add **10%** (settings: rate, which order types, banquets on/off). Take-out has none.
- The service charge is VAT-able. The guest pays rate × bill, VAT included.
- FIN credits the part without VAT to **2170 Service charges payable** and the VAT to 2200. It is the staff's money, never revenue.
- The POS bill shows the service charge line. The sales report shows sales without it, with the service charge listed separately.

**2. HR4 payroll shares it.** Every regular payroll shares what is available. Available means everything collected up to the period's last day, minus what other payrolls already shared.

- **Covered:** employees in that payroll whose position is not managerial. Positions with "Manager" or "Director" in the title start as managerial. The HR head changes this on the Service charge page.
- **Days worked:** days with a completed clock-in in HR3 attendance.
- **Share:** available ÷ total days × the employee's days, rounded down to the centavo. The remainder (and everything, when nobody worked) waits for the next payroll.
- The share is a taxable earning on the payslip ("Service charge share, N days worked"). The period page and the Service charge page show who got what.

**3. FIN books it.** Releasing the payroll debits **2170** for the shares. Salary expense 5100 stays salary only. The 2170 balance is always the service charge still waiting to be shared.

## Remittance reports

Migration: `database/migrations/20261212_remittances_year_end.sql` · Rules: [app/Support/hr4/remittances.php](../app/Support/hr4/remittances.php) · Page: **Payroll → Remittances** ([hr4/payroll/remittances.php](../public/hr4/payroll/remittances.php)), also under FIN as *Government Remittances* for accountants.

Every report is built from **released** payslips only, and a payroll belongs to the month its period ends in. Payrolls of that month that are not released yet are named in a warning and left out.

| Tab | Agency layout | Columns |
| --- | --- | --- |
| SSS contributions (R3) | Contribution collection list | SS number, name, MSC, SS employee and employer share, EC, MPF employee and employer share (the part of the credit above ₱20,000), total |
| SSS loans | Loan collection list | SS number, name, loan type, loan number, amount deducted |
| PhilHealth RF-1 | Remittance report | PIN, last / first name, M.I., monthly basic salary, personal and employer share |
| Pag-IBIG MCRF | Membership contribution remittance | MID number, name, monthly compensation (up to ₱10,000), employee and employer share |
| Pag-IBIG loans | STLRF | MID number, name, loan type, loan number, amount |
| Other agency loans | Payroll review list | Employee code, name, loan type, agency, loan number, amount |
| BIR 1601-C | Monthly return | Lines 14 to 27 (total compensation, non-taxable 13th month and contributions, taxable compensation, tax withheld, year-end adjustment, tax to remit), with a per-employee schedule |
| Alphalist (year) | 1604-C schedule | TIN, name, employment dates, gross, non-taxable 13th month, contributions, taxable, tax due, withheld, year-end adjustment, difference |

- Every table has **PDF / Excel** buttons. These go through the protected exports (report *Government remittances*, identity confirmed) and carry the export ID and the name of whoever made the file.
- Use them to fill in the agencies' online forms. The system does not make the SSS R3 text file or the BIR alphalist DAT file.
- The HR head keeps the employer's registered name, address, TIN, RDO, and the SSS, PhilHealth and Pag-IBIG employer numbers in **Employer details**.
- Full government ID numbers show only to people with company-wide `employee.sensitive.view` (payroll officer, Admin). Everyone else sees them masked. A missing number is marked *missing*.

## Year-end tax adjustment

The **last regular payroll of December** (the period ending December 31) settles each employee's income tax for the year. Setting: `year_end_adjustment`.

**Taxable for the year:**

- every regular payroll of the year (gross minus the employee's SSS, PhilHealth and Pag-IBIG), plus
- 13th-month pay above the ₱90,000 ceiling.

**How the adjustment works:**

- **Tax due** comes from the annual TRAIN table (`annual_tax_brackets`, editable on Rates and tax table). Withheld means every other payroll of the year plus this one.
- The difference is withheld now, or refunded. The payslip shows "Year-end tax adjustment" or "Year-end tax refund" and a note with the figures. A refund is never more than was withheld.
- FIN credits 2140 with the tax plus the adjustment.
- After this payroll, the alphalist shows a difference of zero. Employees who left during the year are settled in their final pay instead.
