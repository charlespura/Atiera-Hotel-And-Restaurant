import { t as translate } from '@/lib/i18n';
import { DataTable } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';

type Row = { payslip_id: string; name: string; pay_date: string; gross_pay: number; total_deductions: number; net_pay: number };
export type Payslip = Row & { employee_id: string; department_id: string | null; period_id: string; period_name: string; run_type: string; period_status: string; start_date: string; end_date: string; employee_name: string; employee_code: string; department_name: string | null; position_title: string | null; basic_pay: number; overtime_pay: number; overtime_hours: number; night_diff_pay: number; night_diff_hours: number; holiday_pay: number; holiday_hours: number; rest_day_pay: number; rest_day_hours: number; leave_conversion_pay: number; leave_conversion_days: number; service_charge: number; service_charge_days: number; late_undertime_deduction: number; late_minutes: number; undertime_hours: number; unpaid_leave_deduction: number; unpaid_leave_days: number; absence_deduction: number; absent_days: number; sss: number; philhealth: number; pagibig: number; withholding_tax: number; tax_adjustment: number; benefit_deductions: number; monthly_salary: number; timesheet_count: number; sss_er: number; sss_ec: number; philhealth_er: number; pagibig_er: number; notes: string | null; loan_lines: Array<{ amount: number; loan_no: string; loan_type: string; reference_no: string | null }> };
type Props = { me: { employee_id: string | null }; payslip: Payslip | null; list: Row[] };
const money = (value: number) => '\u20b1' + Number(value || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const date = (value: string | null) => value ? new Date(value + 'T12:00:00').toLocaleDateString() : '\u2014';

export function PayslipDetail({ p }: { p: Payslip }) {
    const earnings: Array<[string, number, string?]> = p.run_type === '13th Month'
        ? [['13th-month pay', p.gross_pay]]
        : [['Basic pay', p.basic_pay, 'semi-monthly']];
    if (p.run_type !== '13th Month') {
        if (p.overtime_pay > 0) earnings.push(['Overtime', p.overtime_pay, p.overtime_hours + ' h']);
        if (p.night_diff_pay > 0) earnings.push(['Night differential', p.night_diff_pay, p.night_diff_hours + ' h']);
        if (p.holiday_pay > 0) earnings.push(['Holiday premium', p.holiday_pay, p.holiday_hours + ' h']);
        if (p.rest_day_pay > 0) earnings.push(['Rest-day premium', p.rest_day_pay, p.rest_day_hours + ' h']);
        if (p.leave_conversion_pay > 0) earnings.push(['Unused SIL converted to cash', p.leave_conversion_pay, p.leave_conversion_days + ' day(s), not taxed']);
        if (p.service_charge > 0) earnings.push(['Service charge share', p.service_charge, p.service_charge_days + ' day(s) worked']);
        if (p.late_undertime_deduction > 0) earnings.push(['Less: late / undertime', -p.late_undertime_deduction, p.late_minutes + ' min late, ' + p.undertime_hours + ' h undertime']);
        if (p.unpaid_leave_deduction > 0) earnings.push(['Less: unpaid leave', -p.unpaid_leave_deduction, p.unpaid_leave_days + ' day(s)']);
        if (p.absence_deduction > 0) earnings.push(['Less: unexcused absences', -p.absence_deduction, p.absent_days + ' day(s)']);
    }
    const deductions: Array<[string, number, string?]> = [['SSS', p.sss], ['PhilHealth', p.philhealth], ['Pag-IBIG', p.pagibig], ['Withholding tax', p.withholding_tax]];
    if (p.tax_adjustment) deductions.push([p.tax_adjustment > 0 ? 'Year-end tax adjustment' : 'Year-end tax refund', p.tax_adjustment, 'annual tax settled']);
    if (p.benefit_deductions > 0) deductions.push(['HMO / benefits', p.benefit_deductions]);
    for (const loan of p.loan_lines || []) deductions.push([loan.loan_type, loan.amount, loan.loan_no + (loan.reference_no ? '  -  ' + loan.reference_no : '')]);
    const employer = Number(p.sss_er || 0) + Number(p.sss_ec || 0) + Number(p.philhealth_er || 0) + Number(p.pagibig_er || 0);
    return <article className="hr-card mx-auto max-w-4xl space-y-5 print:border-0 print:p-0">
        <header className="flex flex-wrap justify-between gap-4 border-b pb-4"><div><h2 className="text-xl font-semibold">ATIERA Hotel &amp; Restaurant</h2><p>{p.run_type === '13th Month' ? translate("13th-month pay") : translate("Payslip")}  -  {p.period_name}</p></div><div className="text-right text-sm">{translate("Pay date:")} {date(p.pay_date)}{p.run_type !== '13th Month' && <p>{date(p.start_date)}  -  {date(p.end_date)}</p>}</div></header>
        <section><strong>{p.employee_name}</strong><p className="text-sm text-muted-foreground">{p.employee_code}  -  {p.position_title || ''}  -  {p.department_name || ''}</p>{p.run_type !== '13th Month' && <p className="text-sm text-muted-foreground">{translate("Monthly salary")} {money(p.monthly_salary)}  -  {p.timesheet_count}  {translate("approved HR3 timesheet(s)")}</p>}</section>
        <table className="ui-table w-full text-sm"><thead><tr className="border-b text-left"><th className="py-2">{translate("Earnings")}</th><th className="py-2 text-right">{translate("Amount")}</th></tr></thead><tbody>{earnings.map(([label, value, note]) => <tr key={label} className="border-b"><td className="py-2">{label} {note && <small className="text-muted-foreground">{note}</small>}</td><td className="py-2 text-right">{money(value)}</td></tr>)}<tr className="font-semibold"><td className="py-2">{translate("Gross pay")}</td><td className="py-2 text-right">{money(p.gross_pay)}</td></tr></tbody></table>
        {p.run_type !== '13th Month' && <table className="ui-table w-full text-sm"><thead><tr className="border-b text-left"><th className="py-2">{translate("Deductions")}</th><th className="py-2 text-right">{translate("Amount")}</th></tr></thead><tbody>{deductions.map(([label, value, note]) => <tr key={label} className="border-b"><td className="py-2">{label} {note && <small className="text-muted-foreground">{note}</small>}</td><td className="py-2 text-right">{money(value)}</td></tr>)}<tr className="font-semibold"><td className="py-2">{translate("Total deductions")}</td><td className="py-2 text-right">{money(p.total_deductions)}</td></tr></tbody></table>}
        <p className="text-right text-xl font-semibold">{translate("Net pay")} {money(p.net_pay)}</p>
        {p.run_type !== '13th Month' && employer > 0 && <p className="text-sm text-muted-foreground">{translate("Paid by ATIERA for you, not deducted: SSS")} {money(Number(p.sss_er) + Number(p.sss_ec))}  {translate("(incl. EC")} {money(p.sss_ec)}{translate("), PhilHealth")} {money(p.philhealth_er)}{translate(", Pag-IBIG")} {money(p.pagibig_er)}   {translate("- total")} {money(employer)}.</p>}
        {p.notes && <p className="text-sm text-muted-foreground">{p.notes}</p>}
    </article>;
}

export default function Payslips({ me, payslip, list }: Props) {
    return <><Head title={payslip ? 'Payslip ' + payslip.period_name : translate("My payslips")} /><div className="space-y-5">
        {payslip ? <><div className="flex items-center gap-3 print:hidden"><a className="text-sm underline" href={payslip.employee_id === me.employee_id ? '/hr2/ess/payslips' : '/hr4/payroll/periods?id=' + encodeURIComponent(payslip.period_id)}>  {translate("- Back")}</a><button type="button" className="ui-button ui-button-secondary" onClick={() => window.print()}>{translate("Print / save as PDF")}</button>{payslip.period_status !== 'Released' && <span className="text-sm text-muted-foreground">{translate("Draft preview: not released to the employee yet")}</span>}</div><PayslipDetail p={payslip} /></> : <section className="overflow-hidden rounded-lg border bg-card"><header className="border-b p-4"><PageTitle title={translate("My payslips")} fallback /><p className="text-sm text-muted-foreground">{translate("Released by Finance after HR approval")}</p></header><DataTable label={translate("Records")} rows={list} rowKey={(row) => String(row.payslip_id)} empty={translate("No payslips released yet.")} columns={[
    { label: translate("Period"), cell: (row) => row.name },
    { label: translate("Pay date"), cell: (row) => date(row.pay_date) },
    { label: translate("Gross"), numeric: true, cell: (row) => money(row.gross_pay) },
    { label: translate("Deductions"), numeric: true, cell: (row) => money(row.total_deductions) },
    { label: translate("Net pay"), numeric: true, cell: (row) => money(row.net_pay) },
    { label: translate("Actions"), cell: (row) => <><a className="underline" href={'/hr2/ess/payslips?id=' + encodeURIComponent(row.payslip_id)}>{translate("View")}</a></> },
]} /></section>}
    </div></>;
}
Payslips.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;