# Payroll: employer shares, loans and service charge

These features extend HR4 payroll ([app/Support/hr4.php](../app/Support/hr4.php)). Payroll still runs **compute → approve → release in FIN**. Each feature below adds to that flow; none adds a new place where money is paid.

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

Migration: `database/migrations/20261210_loans_cash_advances.sql` · Rules: [app/Support/loans.php](../app/Support/loans.php)

| Who | Page | What they do |
| --- | --- | --- |
| Every employee (`loan.request`) | Self-Service → **My loans** ([loans/myLoans.php](../public/loans/myLoans.php)) | Asks for a cash advance or salary loan, sees balances and the payrolls still to come, cancels a pending request |
| HR head (`loan.approve`, Admin) | HR4 → **Loans & Advances** ([loans/requests.php](../public/loans/requests.php)) | Approves or rejects (a note is required to reject), cancels an approved loan before it is paid out. Nobody approves their own loan. |
| Payroll officer (`loan.manage`) | same page | Enters SSS and Pag-IBIG loans from the agency's billing, sees every loan, stops deductions with a note |
| Finance (`disbursement.release`) | FIN → Payments | Pays out the approved loan like any voucher (payee type *Employee loan*) |

### Company loans

The rules:

- **No interest.**
- At most **one month's salary** (`loan_max_salary_months`), repaid over at most **12 payrolls** (`loan_max_installments`).
- Only one cash advance or salary loan open at a time.

The process:

1. The employee asks in Self-Service. Approvers get a bell notification.
2. HR approves. That creates a FIN payment voucher, and the cashiers are notified.
3. Finance releases the voucher. This posts Dr **1120 Advances to employees** / Cr cash. The loan becomes *Active*, and the employee is told what each payroll will deduct.
4. Every payroll ending from that day on deducts one installment (the last one is smaller), until the loan is *Paid*.

### Government loans

The payroll officer enters:

- the SSS or Pag-IBIG loan number,
- the **monthly amortization**,
- the months still to pay, and
- the first payroll date.

Each semi-monthly payroll deducts half of the amortization. FIN credits it to **2115 SSS loans payable** or **2135 Pag-IBIG loans payable** until it is remitted.

### How payroll deducts

- Government loans come first, then company loans.
- The total never exceeds the pay left after SSS, PhilHealth, Pag-IBIG, tax and benefits. What does not fit waits for the next payroll.
- Recomputing a payroll replaces its deductions; it never doubles them.
- Two payroll periods that are open at the same time never take the same installment.
- A deduction counts as paid only when its payroll is released in FIN. That is also when a fully paid loan closes and the employee is notified.

The payslip lists each loan with its number. The FIN payroll entry credits 1120, 2115 and 2135 instead of "other deductions".

### Final pay

When someone leaves, the company loans still owed come off the final pay (as far as it covers them). The separation page shows the line "Less loans and cash advances". When the separation is completed:

- the loans are settled, or marked *Stopped* with the amount still owed;
- government loans are stopped (their balance is settled with the agency);
- requests not yet paid out are cancelled.

FIN posts the final pay as Dr 5100 (pay earned) / Cr 1120 (loans settled) / Cr cash.

## Service charge (RA 11360)

Migration: `database/migrations/20261211_service_charge.sql` · Rules: [app/Support/service_charge.php](../app/Support/service_charge.php) · Page: **Payroll → Service charge** ([payroll/serviceCharge.php](../public/payroll/serviceCharge.php))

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
