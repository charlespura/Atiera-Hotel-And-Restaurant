import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import {
    DataTable,
    Details,
    Field,
    FlashMessage,
    Notice,
    Panel,
    Tabs,
    query,
} from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { date, money } from '@/lib/format';
import type { Amount } from '@/lib/format';

type Row = {
    employee_id: string;
    employee_code: string | null;
    first_name: string;
    last_name: string;
    middle_initial: string;
    sss_no: string;
    philhealth_no: string;
    pagibig_no: string;
    tin: string;
    [key: string]: Amount | string | null | undefined;
};

type Props = {
    tabs: Record<string, string>;
    tab: string;
    isFin: boolean;
    isYear: boolean;
    month: string;
    year: number;
    period: string;
    rows: Row[];
    lines: [string, string, number][];
    unreleased: { name: string; status: string; run_type: string }[];
    employer: Record<string, string>;
    employerFields: Record<string, string>;
    due: string;
    showFullIds: boolean;
    canEdit: boolean;
};

type Column = {
    label: string;
    numeric?: boolean;
    cell: (row: Row) => ReactNode;
    total?: string;
};

const base = '/hr4/payroll/remittances';

const name = (r: Row) =>
    `${r.last_name}, ${r.first_name} ${r.middle_initial}`.trim();

function Missing({ value }: { value: string | null | undefined }) {
    return value ? (
        <>{value}</>
    ) : (
        <span className="text-muted-foreground">{translate("missing")}</span>
    );
}

const amount = (key: string, label: string, strong = false): Column => ({
    label,
    numeric: true,
    total: key,
    cell: (r) => (strong ? <strong>{money(r[key])}</strong> : money(r[key])),
});

/** The columns of each report, in the agency's layout; `total` marks the columns summed in the footer. */
function columns(tab: string): Column[] {
    const names = [
        { label: translate("Last name"), cell: (r: Row) => r.last_name },
        { label: translate("First name"), cell: (r: Row) => r.first_name },
        { label: translate("M.I."), cell: (r: Row) => r.middle_initial },
    ];
    switch (tab) {
        case 'sss':
            return [
                {
                    label: translate("SS number"),
                    cell: (r) => <Missing value={r.sss_no} />,
                },
                { label: translate("Employee name"), cell: name },
                { label: translate("MSC"), numeric: true, cell: (r) => money(r.msc) },
                amount('ss_ee', 'SS EE'),
                amount('ss_er', 'SS ER'),
                amount('ec', 'EC ER'),
                amount('mpf_ee', 'MPF EE'),
                amount('mpf_er', 'MPF ER'),
                amount('total', 'Total', true),
            ];
        case 'philhealth':
            return [
                {
                    label: translate("PhilHealth no. (PIN)"),
                    cell: (r) => <Missing value={r.philhealth_no} />,
                },
                ...names,
                {
                    label: translate("Monthly basic salary"),
                    numeric: true,
                    cell: (r) => money(r.monthly_salary),
                },
                amount('ee', 'Personal share'),
                amount('er', 'Employer share'),
                amount('total', 'Total', true),
            ];
        case 'pagibig':
            return [
                {
                    label: translate("Pag-IBIG MID no."),
                    cell: (r) => <Missing value={r.pagibig_no} />,
                },
                ...names,
                {
                    label: translate("Monthly compensation"),
                    numeric: true,
                    cell: (r) => money(r.compensation),
                },
                amount('ee', 'Employee share'),
                amount('er', 'Employer share'),
                amount('total', 'Total', true),
            ];
        case 'sss_loans':
        case 'pagibig_loans':
        case 'other_loans':
            return [
                {
                    label:
                        tab === 'sss_loans'
                            ? 'SS number'
                            : tab === 'pagibig_loans'
                              ? 'Pag-IBIG MID no.'
                              : 'Employee code',
                    cell: (r) => (
                        <Missing
                            value={
                                tab === 'sss_loans'
                                    ? r.sss_no
                                    : tab === 'pagibig_loans'
                                      ? r.pagibig_no
                                      : r.employee_code
                            }
                        />
                    ),
                },
                { label: translate("Employee name"), cell: name },
                { label: translate("Loan type"), cell: (r) => r.loan_type },
                ...(tab === 'other_loans'
                    ? [{ label: translate("Agency"), cell: (r: Row) => r.agency }]
                    : []),
                {
                    label: translate("Loan number"),
                    cell: (r) => r.reference_no || r.loan_no,
                },
                amount('amount', 'Amount deducted', true),
            ];
        case 'bir':
            return [
                { label: 'TIN', cell: (r) => <Missing value={r.tin} /> },
                { label: translate("Employee name"), cell: name },
                amount('gross', 'Compensation'),
                amount('thirteenth_exempt', '13th month (exempt)'),
                amount('statutory', 'SSS/PHIC/HDMF'),
                amount('taxable', 'Taxable'),
                amount('tax', 'Tax withheld'),
                amount('adjustment', 'Adjustment'),
            ];
        default:
            return [
                { label: 'TIN', cell: (r) => <Missing value={r.tin} /> },
                { label: translate("Employee name"), cell: name },
                {
                    label: translate("Employed"),
                    cell: (r) => (
                        <small>
                            {date(String(r.from))} – {date(String(r.to))}
                        </small>
                    ),
                },
                amount('gross', 'Gross compensation'),
                amount('nontaxable_13th', '13th month (exempt)'),
                amount('statutory', 'SSS/PHIC/HDMF'),
                amount('taxable', 'Taxable'),
                amount('tax_due', 'Tax due'),
                amount('withheld', 'Withheld'),
                amount('adjustment', 'Year-end adj.'),
                {
                    label: translate("Difference"),
                    numeric: true,
                    total: 'difference',
                    cell: (r) =>
                        Math.abs(Number(r.difference)) < 0.01 ? (
                            money(0)
                        ) : (
                            <strong>{money(r.difference)}</strong>
                        ),
                },
            ];
    }
}

function Footer({ cols, rows }: { cols: Column[]; rows: Row[] }) {
    const first = cols.findIndex((c) => c.total);
    const sum = (key: string) =>
        rows.reduce((total, r) => total + Number(r[key] ?? 0), 0);
    return (
        <tr>
            <th colSpan={first} scope="row">
                {translate("Total")}</th>
            {cols.slice(first).map((c) => (
                <th
                    key={c.label}
                    data-label={c.total ? c.label : undefined}
                    className="text-right tabular-nums"
                >
                    {c.total ? money(sum(c.total)) : ''}
                </th>
            ))}
        </tr>
    );
}

function PeriodPicker({
    tab,
    isFin,
    isYear,
    month,
    year,
}: Pick<Props, 'tab' | 'isFin' | 'isYear' | 'month' | 'year'>) {
    const [value, setValue] = useState(isYear ? String(year) : month);
    function show(event: FormEvent) {
        event.preventDefault();
        router.get(
            base +
                query({
                    module: isFin ? 'fin' : null,
                    tab,
                    [isYear ? 'year' : 'month']: value,
                }),
        );
    }
    return (
        <form onSubmit={show} className="flex items-center gap-2">
            <Input
                type={isYear ? 'number' : 'month'}
                min={isYear ? 2020 : undefined}
                max={isYear ? 2100 : undefined}
                aria-label={isYear ? translate("Year") : translate("Month")}
                className={isYear ? 'w-28' : 'w-44'}
                value={value}
                onChange={(e) => setValue(e.target.value)}
            />
            <Button type="submit" variant="outline">
                {translate("Show")}</Button>
        </form>
    );
}

function EmployerForm({
    employer,
    fields,
    canEdit,
    action,
}: {
    employer: Record<string, string>;
    fields: Record<string, string>;
    canEdit: boolean;
    action: string;
}) {
    const form = useForm({ action: 'employer', ...employer });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(action, { preserveScroll: true });
    }
    return (
        <Panel title={translate("Employer details")}>
            <form onSubmit={submit} className="space-y-3">
                {Object.entries(fields).map(([key, label]) => (
                    <Field key={key} label={label}>
                        <Input
                            name={key}
                            maxLength={255}
                            readOnly={!canEdit}
                            value={
                                (form.data as Record<string, string>)[key] ?? ''
                            }
                            onChange={(e) =>
                                form.setData(
                                    key as keyof typeof form.data,
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                ))}
                {canEdit ? (
                    <Button type="submit" disabled={form.processing}>
                        {translate("Save")}</Button>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {translate("Only the HR head (payroll approver) changes these.")}</p>
                )}
            </form>
        </Panel>
    );
}

export default function Remittances(props: Props) {
    const {
        tabs,
        tab,
        isFin,
        isYear,
        month,
        year,
        period,
        rows,
        lines,
        unreleased,
        employer,
        employerFields,
        due,
        showFullIds,
        canEdit,
    } = props;
    const title = isFin
        ? `Government Remittances | ${tabs[tab]}`
        : 'Remittance reports';
    const keep = isYear ? { year } : { month };
    const cols = columns(tab);
    const self =
        base +
        query({
            module: isFin ? 'fin' : null,
            tab,
            ...keep,
        });
    const ids: [ReactNode, ReactNode][] = [];
    if (['sss', 'sss_loans'].includes(tab)) {
        ids.push([
            'SSS employer no.',
            <Missing key="sss" value={employer.employer_sss_no} />,
        ]);
    }
    if (tab === 'philhealth') {
        ids.push([
            'PhilHealth employer no.',
            <Missing key="ph" value={employer.employer_philhealth_no} />,
        ]);
    }
    if (['pagibig', 'pagibig_loans'].includes(tab)) {
        ids.push([
            'Pag-IBIG employer ID',
            <Missing key="hdmf" value={employer.employer_pagibig_no} />,
        ]);
    }
    if (['bir', 'alphalist'].includes(tab)) {
        ids.push([
            'TIN · RDO',
            <span key="tin">
                <Missing value={employer.employer_tin} />  {translate("·")}{' '}
                <Missing value={employer.employer_rdo} />
            </span>,
        ]);
    }
    return (
        <>
            <Head title={title} />
            <div className="space-y-4">
                <PageTitle title={isFin ? title : translate("Payroll remittances")} fallback />
                <FlashMessage />
                {/* In FIN the report tabs are main's module tabs above the page (components/shell). */}
                {!isFin && <Tabs
                    label={translate("Reports")}
                    tabs={tabs}
                    current={tab}
                    href={(key) =>
                        base +
                        query({
                            module: isFin ? 'fin' : null,
                            tab: key,
                            ...(key === 'alphalist' ? { year } : { month }),
                        })
                    }
                />}
                <div className="hr-split hr-split-form">
                    <div className="min-w-0 space-y-4">
                        <Panel
                            title={`${tabs[tab]} · ${period}`}
                            actions={
                                <PeriodPicker
                                    key={`${tab}-${month}-${year}`}
                                    tab={tab}
                                    isFin={isFin}
                                    isYear={isYear}
                                    month={month}
                                    year={year}
                                />
                            }
                        >
                            <Details
                                items={[
                                    [
                                        'Employer',
                                        `${employer.employer_name}${employer.employer_address ? ` · ${employer.employer_address}` : ''}`,
                                    ],
                                    ...ids,
                                    ['Filing', due],
                                ]}
                            />
                            {unreleased.length > 0 && (
                                <Notice>
                                    {translate("Not included because they are not released yet:")}{' '}
                                    {unreleased
                                        .map((p) => `${p.name} (${p.status})`)
                                        .join(', ')}
                                    .
                                </Notice>
                            )}
                            {!showFullIds && (
                                <p className="text-sm text-muted-foreground">
                                    {translate("Government ID numbers are masked: only people allowed to see them get the full numbers.")}</p>
                            )}
                        </Panel>

                        {tab === 'bir' && (
                            <Panel
                                title={
                                    <>
                                        {translate("BIR Form 1601-C ·")} {period}{' '}
                                        <small className="font-normal text-muted-foreground">
                                            {translate("Monthly remittance return of income taxes withheld on compensation")}</small>
                                    </>
                                }
                            >
                                <DataTable
                                    label={translate("BIR 1601-C :value1", { value1: period })}
                                    rows={lines}
                                    rowKey={([line]) => line}
                                    empty={translate("No lines.")}
                                    columns={[
                                        {
                                            label: translate("Line"),
                                            cell: ([line]) => line,
                                        },
                                        {
                                            label: translate("Item"),
                                            cell: ([, item]) => item,
                                        },
                                        {
                                            label: translate("Amount"),
                                            numeric: true,
                                            cell: ([line, , value]) =>
                                                ['22', '27'].includes(line) ? (
                                                    <strong>
                                                        {money(value)}
                                                    </strong>
                                                ) : (
                                                    money(value)
                                                ),
                                        },
                                    ]}
                                />
                            </Panel>
                        )}

                        <Panel
                            title={
                                <>
                                    {tab === 'bir'
                                        ? translate("Schedule per employee")
                                        : isYear
                                          ? translate("Alphalist of employees")
                                          : translate("List")}{' '}
                                    <small className="font-normal text-muted-foreground">
                                        {rows.length}  {translate("employee(s)")}</small>
                                </>
                            }
                        >
                            <DataTable
                                label={`${tabs[tab]} ${period}`}
                                rows={rows}
                                rowKey={(r) =>
                                    `${r.employee_id}-${r.loan_no ?? ''}`
                                }
                                columns={cols}
                                empty={translate("Nothing for :value1: no released payroll in that :value2.", { value1: period, value2: isYear ? 'year' : 'month' })}
                                footer={
                                    rows.length > 0 && (
                                        <Footer cols={cols} rows={rows} />
                                    )
                                }
                            />
                            {tab === 'alphalist' && (
                                <p className="text-sm text-muted-foreground">
                                    {translate("Difference = tax due − withheld − year-end adjustment. It is zero for everyone the last December payroll adjusted; employees who left during the year are settled in their final pay.")}</p>
                            )}
                        </Panel>
                    </div>
                    <aside>
                        <EmployerForm
                            employer={employer}
                            fields={employerFields}
                            canEdit={canEdit}
                            action={self}
                        />
                    </aside>
                </div>
            </div>
        </>
    );
}

Remittances.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
