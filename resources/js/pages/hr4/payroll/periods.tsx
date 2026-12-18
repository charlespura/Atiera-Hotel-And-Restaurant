import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import {
    DataTable,
    Field,
    linkClass,
    Notice,
    Panel,
    Stat,
    Stats,
    StatusBadge,
    selectClass,
} from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { date, dateTime, money } from '@/lib/format';
import type { Amount } from '@/lib/format';

type Period = {
    period_id: string;
    name: string;
    run_type: string;
    status: string;
    start_date: string;
    end_date: string;
    pay_date: string;
    computed_by: string | null;
    computed_at: string | null;
    approved_at: string | null;
    released_at: string | null;
    computed_name: string;
    approved_name: string;
    released_name: string;
    year: number;
};
type ListRow = {
    period_id: string;
    name: string;
    run_type: string;
    status: string;
    start_date: string;
    end_date: string;
    pay_date: string;
    slips: number | string;
    net: Amount;
};
type Payslip = {
    payslip_id: string;
    name: string;
    employee_code: string | null;
    department_name: string | null;
    notes: string | null;
    timesheet_count: number | string;
    ot_shown: string;
    nd_shown: string;
    unpaid_shown: string;
    late_minutes: number | string;
    unpaid_leave_days: Amount;
    basic_pay: Amount;
    overtime_pay: Amount;
    night_diff_pay: Amount;
    holiday_pay: Amount;
    service_charge: Amount;
    late_undertime_deduction: Amount;
    unpaid_leave_deduction: Amount;
    gross_pay: Amount;
    total_deductions: Amount;
    net_pay: Amount;
};
type Totals = {
    employees: number;
    gross: number;
    statutory: number;
    employer_share: number;
    net: number;
};
type Props = {
    period: Period | null;
    periods: ListRow[];
    payslips: Payslip[];
    totals: Totals | null;
    pendingTimesheets: number;
    cutoff: { tone: string; text: string; closed: boolean };
    pool: {
        available: Amount;
        distributed: Amount;
        covered_count: number | string;
        per_day: Amount;
        carried: Amount;
    } | null;
    hr3Missing: string[];
    voucher: { voucher_id: string; voucher_no: string } | null;
    thirteenthTaxExempt: number | null;
    suggested: { start: string; end: string; pay: string };
    years: number[];
    thirteenthPayDate: string;
    me: string;
    can: { run: boolean; approve: boolean; release: boolean };
};
type Flash = Partial<Record<'success' | 'info' | 'warning' | 'danger', string>>;

const base = '/hr4/payroll/periods';
/** Every flash message, so a compute shows its result and its warnings together. */
function Flashes() {
    const flash = usePage<{ flash?: Flash }>().props.flash ?? {};
    const tones = (['danger', 'success', 'info', 'warning'] as const).filter(
        (tone) => flash[tone],
    );
    return (
        <>
            {tones.map((tone) => (
                <div key={tone} role={tone === 'danger' ? 'alert' : 'status'}>
                    <Notice tone={tone}>{flash[tone]}</Notice>
                </div>
            ))}
        </>
    );
}

function Step({
    label,
    at,
    name,
}: {
    label: string;
    at: string | null;
    name: string;
}) {
    return (
        <li>
            {label}{' '}
            <span className="text-muted-foreground">
                {at ? `${name} · ${dateTime(at)}` : translate("not yet")}
            </span>
        </li>
    );
}

function Actions({ props }: { props: Props }) {
    const { period, can, me, cutoff, hr3Missing, voucher } = props;
    const form = useForm({
        id: period?.period_id ?? '',
        action: '',
        confirm_unscheduled: '',
    });
    if (!period) {
        return null;
    }
    const post =
        (url: string, action = '') =>
        (event: FormEvent) => {
            event.preventDefault();
            form.transform((data) => ({ ...data, action }));
            form.post(url, { preserveScroll: true });
        };
    const open = ['Open', 'Computed'].includes(period.status);
    const computedByMe = period.computed_by === me;
    const approveBlocked = computedByMe
        ? 'You computed it'
        : !cutoff.closed
          ? 'HR3 must close the cut-off first'
          : undefined;
    return (
        <div className="flex flex-wrap items-center gap-3">
            {open && can.run && (
                <form onSubmit={post(base, 'compute')}>
                    <Button type="submit" disabled={form.processing}>
                        {period.status === 'Open'
                            ? period.run_type === '13th Month'
                                ? translate("Compute 13th-month pay")
                                : translate("Compute payroll from HR3")
                            : translate("Recompute")}
                    </Button>
                </form>
            )}
            {period.status === 'Computed' && can.approve && (
                <form
                    onSubmit={post(`${base}/approve`)}
                    className="flex flex-wrap items-center gap-3"
                >
                    {hr3Missing.length > 0 && (
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                name="confirm_unscheduled"
                                value="1"
                                checked={form.data.confirm_unscheduled === '1'}
                                onChange={(e) =>
                                    form.setData(
                                        'confirm_unscheduled',
                                        e.target.checked ? '1' : '',
                                    )
                                }
                            />
                            {translate("I checked the")} {hr3Missing.length}  {translate("employee(s) without HR3 records")}</label>
                    )}
                    <Button
                        type="submit"
                        disabled={form.processing || !!approveBlocked}
                        title={approveBlocked}
                    >
                        {translate("Approve")}</Button>
                </form>
            )}
            {period.status === 'Approved' && can.approve && (
                <form onSubmit={post(`${base}/reopen`)}>
                    <Button
                        type="submit"
                        variant="secondary"
                        disabled={form.processing}
                    >
                        {translate("Send back")}</Button>
                </form>
            )}
            {period.status === 'Approved' &&
                (can.release ? (
                    <Button asChild>
                        <Link
                            href={
                                '/fin/financials/payables' +
                                (voucher
                                    ? `?voucher=${encodeURIComponent(voucher.voucher_id)}`
                                    : '')
                            }
                        >
                            {translate("Release in FIN → Payments")}</Link>
                    </Button>
                ) : (
                    <span className="text-sm text-muted-foreground">
                        {translate("Waiting for Finance to release it in FIN")}{voucher ? ` (${voucher.voucher_no})` : ''}.
                    </span>
                ))}
        </div>
    );
}

function Detail({ props }: { props: Props }) {
    const { period, payslips, totals, pool, cutoff, pendingTimesheets } = props;
    if (!period) {
        return null;
    }
    const open = ['Open', 'Computed'].includes(period.status);
    const thirteenth = period.run_type === '13th Month';
    const cutoffTone = (
        ['success', 'warning', 'info', 'danger'].includes(cutoff.tone)
            ? cutoff.tone
            : 'warning'
    ) as 'success' | 'warning' | 'info' | 'danger';
    return (
        <>
            <p>
                <Link className={linkClass} href={base}>
                    {translate("← All periods")}</Link>
            </p>
            <Panel
                title={
                    <span className="flex flex-wrap items-center gap-2">
                        {period.name} <StatusBadge status={period.status} />
                    </span>
                }
            >
                <p className="text-sm text-muted-foreground">
                    {date(period.start_date)} – {date(period.end_date)}  {translate("· pay date")} {date(period.pay_date)}
                </p>
                <ol className="flex flex-wrap gap-6 text-sm">
                    <Step
                        label={translate("Computed")}
                        at={period.computed_at}
                        name={period.computed_name}
                    />
                    <Step
                        label={translate("Approved")}
                        at={period.approved_at}
                        name={period.approved_name}
                    />
                    <Step
                        label={translate("Released")}
                        at={period.released_at}
                        name={period.released_name}
                    />
                </ol>
                {thirteenth && (
                    <Notice tone="info">
                        {translate("13th-month pay for")} {period.year}{translate(": 1/12 of each employee's basic pay earned in the year, from released payslips plus the monthly salary for half-months with no released payroll. No SSS, PhilHealth or Pag-IBIG; tax-exempt up to")} {money(props.thirteenthTaxExempt)}{translate(". By law, pay it on or before December 24.")}</Notice>
                )}
                {pool && Number(pool.available) > 0 && (
                    <Notice tone="info">
                        {translate("Service charge (RA 11360):")} {money(pool.distributed)}{' '}
                        {translate("shared among")} {Number(pool.covered_count)}  {translate("covered employee(s) by days worked (")}{money(pool.per_day)}  {translate("a day)")}{Number(pool.carried) > 0
                            ? translate("; :value1 waits for the next payroll", { value1: money(pool.carried) })
                            : ''}
                        .{' '}
                        <Link
                            className={linkClass}
                            href={`/hr4/payroll/service-charge?period=${encodeURIComponent(period.period_id)}`}
                        >
                            {translate("Details")}</Link>
                    </Notice>
                )}
                {!thirteenth && open && (
                    <Notice tone={cutoffTone}>
                        {cutoff.text}{' '}
                        <Link
                            className={linkClass}
                            href={`/hr3/timesheet/cutoff?start=${encodeURIComponent(period.start_date)}`}
                        >
                            {translate("Cut-off checklist")}</Link>
                    </Notice>
                )}
                {!thirteenth && open && pendingTimesheets > 0 && (
                    <Notice>
                        {pendingTimesheets}  {translate("HR3 timesheet(s) in this period are still Pending and will not be paid. Approve them in")}{' '}
                        <Link
                            className={linkClass}
                            href="/hr3/timesheet/timesheet"
                        >
                            {translate("Timesheet")}</Link>
                        {translate(", then compute again.")}</Notice>
                )}
                <Actions props={props} />
            </Panel>
            {payslips.length > 0 && totals && (
                <Stats>
                    <Stat label={translate("Employees")} value={totals.employees} />
                    <Stat label={translate("Gross pay")} value={money(totals.gross)} />
                    <Stat
                        label={translate("Statutory + tax")}
                        value={money(totals.statutory)}
                        detail={translate("Employer share on top: :value1", { value1: money(totals.employer_share) })}
                    />
                    <Stat label={translate("Net pay")} value={money(totals.net)} />
                </Stats>
            )}
            <Panel title={translate("Payslips")}>
                <p className="text-sm text-muted-foreground">
                    {translate("From approved HR3 timesheets, attendance, unpaid leave and HR4 benefits")}</p>
                <DataTable
                    label={translate("Payslips")}
                    rows={payslips}
                    rowKey={(p) => p.payslip_id}
                    empty={
                        period.status === 'Open'
                            ? translate("Not computed yet.")
                            : translate("No employees with a salary in this period.")
                    }
                    columns={[
                        {
                            label: translate("Employee"),
                            cell: (p) => (
                                <>
                                    {p.name}
                                    <br />
                                    <small className="text-muted-foreground">
                                        {p.employee_code}  {translate("·")} {p.department_name}
                                    </small>
                                </>
                            ),
                        },
                        {
                            label: translate("HR3 data"),
                            cell: (p) => (
                                <small>
                                    {thirteenth
                                        ? p.notes
                                        : translate(":value1 timesheet(s) · OT :value2h · ND :value3h · late :value4m:value5", { value1: Number(p.timesheet_count), value2: p.ot_shown, value3: p.nd_shown, value4: Number(p.late_minutes), value5: Number(p.unpaid_leave_days) > 0 ? ` · unpaid ${p.unpaid_shown}d` : '' })}
                                </small>
                            ),
                        },
                        {
                            label: translate("Basic"),
                            numeric: true,
                            cell: (p) => money(p.basic_pay),
                        },
                        {
                            label: translate("OT / ND / holiday"),
                            numeric: true,
                            cell: (p) => (
                                <>
                                    {money(
                                        Number(p.overtime_pay) +
                                            Number(p.night_diff_pay) +
                                            Number(p.holiday_pay),
                                    )}
                                    {Number(p.service_charge) > 0 && (
                                        <>
                                            <br />
                                            <small className="text-muted-foreground">
                                                {translate("+ SC")} {money(p.service_charge)}
                                            </small>
                                        </>
                                    )}
                                </>
                            ),
                        },
                        {
                            label: translate("Late, UT, unpaid"),
                            numeric: true,
                            cell: (p) =>
                                money(
                                    Number(p.late_undertime_deduction) +
                                        Number(p.unpaid_leave_deduction),
                                ),
                        },
                        {
                            label: translate("Gross"),
                            numeric: true,
                            cell: (p) => money(p.gross_pay),
                        },
                        {
                            label: translate("Deductions"),
                            numeric: true,
                            cell: (p) => money(p.total_deductions),
                        },
                        {
                            label: translate("Net"),
                            numeric: true,
                            cell: (p) => <strong>{money(p.net_pay)}</strong>,
                        },
                        {
                            label: '',
                            cell: (p) => (
                                <a
                                    className={linkClass}
                                    href={`/hr2/ess/payslips?id=${encodeURIComponent(p.payslip_id)}`}
                                >
                                    {translate("Payslip")}</a>
                            ),
                        },
                    ]}
                />
            </Panel>
        </>
    );
}

function NewPeriod({ suggested }: Pick<Props, 'suggested'>) {
    const form = useForm({
        action: 'create',
        name: '',
        start_date: suggested.start,
        end_date: suggested.end,
        pay_date: suggested.pay,
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base);
    }
    return (
        <form onSubmit={submit} className="space-y-3">
            <Field label={translate("Name (optional)")} error={form.errors.name}>
                <Input
                    name="name"
                    maxLength={64}
                    placeholder={translate("Nov 1–15, 2026")}
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
            </Field>
            <div className="grid grid-cols-2 gap-3">
                <Field label={translate("Start")} error={form.errors.start_date}>
                    <Input
                        type="date"
                        name="start_date"
                        required
                        value={form.data.start_date}
                        onChange={(e) =>
                            form.setData('start_date', e.target.value)
                        }
                    />
                </Field>
                <Field label={translate("End")} error={form.errors.end_date}>
                    <Input
                        type="date"
                        name="end_date"
                        required
                        value={form.data.end_date}
                        onChange={(e) =>
                            form.setData('end_date', e.target.value)
                        }
                    />
                </Field>
            </div>
            <Field label={translate("Pay date")} error={form.errors.pay_date}>
                <Input
                    type="date"
                    name="pay_date"
                    required
                    value={form.data.pay_date}
                    onChange={(e) => form.setData('pay_date', e.target.value)}
                />
            </Field>
            <Button type="submit" disabled={form.processing}>
                {translate("Create period")}</Button>
        </form>
    );
}

function NewThirteenth({
    years,
    thirteenthPayDate,
}: Pick<Props, 'years' | 'thirteenthPayDate'>) {
    const form = useForm({
        action: 'create',
        run_type: '13th Month',
        year: String(years[years.length - 1]),
        pay_date: thirteenthPayDate,
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base);
    }
    return (
        <form onSubmit={submit} className="space-y-3">
            <h3 className="text-sm font-semibold">{translate("13th-month pay")}</h3>
            <div className="grid grid-cols-2 gap-3">
                <Field label={translate("Year")} error={form.errors.year}>
                    <select
                        className={selectClass}
                        name="year"
                        value={form.data.year}
                        onChange={(e) => form.setData('year', e.target.value)}
                    >
                        {years.map((year) => (
                            <option key={year} value={year}>
                                {year}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label={translate("Pay date")} error={form.errors.pay_date}>
                    <Input
                        type="date"
                        name="pay_date"
                        required
                        value={form.data.pay_date}
                        onChange={(e) =>
                            form.setData('pay_date', e.target.value)
                        }
                    />
                    <small className="font-normal text-muted-foreground">
                        {translate("On or before December 24.")}</small>
                </Field>
            </div>
            <Button
                type="submit"
                variant="secondary"
                disabled={form.processing}
            >
                {translate("Create 13th-month run")}</Button>
        </form>
    );
}

function List({ props }: { props: Props }) {
    return (
        <div className="grid gap-4 xl:grid-cols-[1fr_340px]">
            <Panel title={translate("Payroll periods")}>
                <p className="text-sm text-muted-foreground">
                    {translate("Semi-monthly, matching HR3's 15-day timesheets")}</p>
                <DataTable
                    label={translate("Payroll periods")}
                    rows={props.periods}
                    rowKey={(p) => p.period_id}
                    empty={translate("No payroll periods yet.")}
                    columns={[
                        {
                            label: translate("Period"),
                            cell: (p) => (
                                <>
                                    <Link
                                        className={linkClass}
                                        href={`${base}?id=${encodeURIComponent(p.period_id)}`}
                                    >
                                        {p.name}
                                    </Link>
                                    {p.run_type === '13th Month' && (
                                        <>
                                            {' '}
                                            <StatusBadge status="13th month" />
                                        </>
                                    )}
                                </>
                            ),
                        },
                        {
                            label: translate("Dates"),
                            cell: (p) =>
                                `${date(p.start_date)} – ${date(p.end_date)}`,
                        },
                        { label: translate("Pay date"), cell: (p) => date(p.pay_date) },
                        {
                            label: translate("Payslips"),
                            numeric: true,
                            cell: (p) => Number(p.slips),
                        },
                        {
                            label: translate("Net pay"),
                            numeric: true,
                            cell: (p) => money(p.net),
                        },
                        {
                            label: translate("Status"),
                            cell: (p) => <StatusBadge status={p.status} />,
                        },
                    ]}
                />
            </Panel>
            {props.can.run && (
                <Panel title={translate("New period")}>
                    <NewPeriod suggested={props.suggested} />
                    <NewThirteenth
                        years={props.years}
                        thirteenthPayDate={props.thirteenthPayDate}
                    />
                </Panel>
            )}
        </div>
    );
}

export default function PayrollPeriods(props: Props) {
    const title = props.period
        ? `Payroll ${props.period.name}`
        : 'Payroll periods';
    return (
        <>
            <Head title={title} />
            <div className="space-y-4">
                {props.period ? <h2 className="hr-card-title" style={{ margin: 0 }}>{title}</h2> : <PageTitle title={title} fallback />}
                <Flashes />
                {props.period ? (
                    <Detail props={props} />
                ) : (
                    <List props={props} />
                )}
            </div>
        </>
    );
}

PayrollPeriods.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
