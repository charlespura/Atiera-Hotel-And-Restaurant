import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link } from '@inertiajs/react';
import {
    Building2,
    MapPin,
    Printer,
    Table,
} from 'lucide-react';
import type { ReactNode } from 'react';
import {
    DataTable,
    ExportLinks,
    Field,
    Notice,
    Panel,
    Select,
    Stat,
    Stats,
    StatusBadge,
    query,
} from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { money } from '@/lib/format';

type Summary = {
    label: string;
    requests: number;
    done: number;
    billed: number;
};
type Ledger = {
    request_id: string;
    ref_no: string;
    patient_name: string;
    cost_center: string;
    branch_name: string;
    schedule_date: string;
    actual_checkup_date: string | null;
    status: string;
    soa_ref: string | null;
    soa_date: string | null;
    soa_amount: number | null;
    soa_due_date: string | null;
};
type Option = { value: string; label: string };
type Props = {
    filters: {
        from: string;
        to: string;
        branch: string;
        department: string;
        status: string;
    };
    dateError: boolean;
    filterLabels: Record<string, string>;
    totals: { total: number; done: number; unbilled: number; billed: number };
    byCostCenter: Summary[];
    byBranch: Summary[];
    ledger: Ledger[];
    branches: Option[];
    departments: Option[];
    statuses: string[];
    exportQuery: string;
};

const BASE = '/hr4/diagnostics/reports';
const number = (amount: number) =>
    amount.toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

function Utilization({
    title,
    column,
    icon,
    rows,
}: {
    title: string;
    column: string;
    icon: ReactNode;
    rows: Summary[];
}) {
    return (
        <Panel
            title={
                <span className="flex items-center gap-2">
                    {icon} {title}
                </span>
            }
        >
            <DataTable<Summary>
                label={title}
                rows={rows}
                rowKey={(row) => row.label}
                empty={translate("No requests for these filters.")}
                columns={[
                    { label: column, cell: (row) => row.label },
                    {
                        label: translate("Requests"),
                        numeric: true,
                        cell: (row) => row.requests,
                    },
                    {
                        label: translate("Completed"),
                        numeric: true,
                        cell: (row) => row.done,
                    },
                    {
                        label: translate("Billed total (PHP)"),
                        numeric: true,
                        cell: (row) => number(row.billed),
                    },
                ]}
            />
        </Panel>
    );
}

export default function DiagnosticReports(props: Props) {
    const { totals, filters, ledger } = props;
    const exportUrl = (format: string) =>
        BASE +
        '?' +
        [props.exportQuery, 'export=' + format].filter(Boolean).join('&');
    const labels = Object.entries(props.filterLabels);

    return (
        <>
            <Head title={translate("Diagnostic reports & billing")} />
            <div className="space-y-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <PageTitle title={translate("Diagnostic scheduling & SOA billing report")} fallback />
                        <p className="text-sm text-muted-foreground">
                            {translate("Employee check-up utilization, pending HR billing, and SOA summaries")}</p>
                    </div>
                    <div className="flex flex-wrap gap-2 print:hidden">
                        <ExportLinks report="diagnostics" links={[['Excel', exportUrl('xlsx')], ['CSV', exportUrl('csv')]]} />
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => window.print()}
                        >
                            <Printer className="size-4" />  {translate("Print report")}</Button>
                    </div>
                </div>

                <Stats>
                    <Stat
                        label={translate("Total requests (filtered)")}
                        value={totals.total}
                    />
                    <Stat
                        label={translate("Completed / billed check-ups")}
                        value={totals.done}
                    />
                    <Stat
                        label={translate("Unbilled (pending HR SOA)")}
                        value={totals.unbilled}
                        detail={
                            totals.unbilled > 0 && (
                                <Link
                                    className="underline"
                                    href={
                                        '/hr4/diagnostics/requests' +
                                        query({ status: 'Completed' })
                                    }
                                >
                                    {translate("Encode SOAs →")}</Link>
                            )
                        }
                    />
                    <Stat
                        label={translate("Total billed SOA amount")}
                        value={money(totals.billed)}
                    />
                </Stats>

                <Panel className="print:hidden">
                    <form
                        method="get"
                        className="flex flex-wrap items-end gap-3"
                        aria-label={translate("Report filters")}
                    >
                        <Field label={translate("Date from")}>
                            <Input
                                type="date"
                                name="from"
                                defaultValue={filters.from}
                            />
                        </Field>
                        <Field label={translate("Date to")}>
                            <Input
                                type="date"
                                name="to"
                                defaultValue={filters.to}
                                min={filters.from || undefined}
                            />
                        </Field>
                        <Field label={translate("Diagnostic branch")}>
                            <Select
                                name="branch"
                                defaultValue={filters.branch}
                                blank={translate("All branches")}
                                options={props.branches}
                            />
                        </Field>
                        <Field label={translate("Cost center / BU")}>
                            <Select
                                name="department"
                                defaultValue={filters.department}
                                blank={translate("All cost centers")}
                                options={props.departments}
                            />
                        </Field>
                        <Field label={translate("Status")}>
                            <Select
                                name="status"
                                defaultValue={filters.status}
                                blank={translate("All statuses")}
                                options={props.statuses}
                            />
                        </Field>
                        <Button type="submit">{translate("Apply")}</Button>
                        {(labels.length > 0 || props.dateError) && (
                            <Button asChild variant="outline">
                                <Link href={BASE}>{translate("Clear")}</Link>
                            </Button>
                        )}
                    </form>
                    {props.dateError && (
                        <Notice tone="warning">
                            {translate("\"Date to\" cannot be earlier than \"Date from\", so it was ignored.")}</Notice>
                    )}
                </Panel>
                {labels.length > 0 && (
                    <p className="hidden text-sm text-muted-foreground print:block">
                        {translate("Filters:")}{' '}
                        {labels
                            .map(([key, value]) => `${key}: ${value}`)
                            .join(' · ')}
                    </p>
                )}

                <div className="grid gap-4 xl:grid-cols-2">
                    <Utilization
                        title={translate("Utilization & cost by cost center")}
                        column="Cost center"
                        icon={<Building2 className="size-4" />}
                        rows={props.byCostCenter}
                    />
                    <Utilization
                        title={translate("Utilization & cost by diagnostic branch")}
                        column="Diagnostic branch"
                        icon={<MapPin className="size-4" />}
                        rows={props.byBranch}
                    />
                </div>

                <Panel
                    title={
                        <span className="flex items-center gap-2">
                            <Table className="size-4" />  {translate("Detailed diagnostic & SOA ledger")}<small className="font-normal text-muted-foreground">
                                {ledger.length}  {translate("request")}{ledger.length === 1 ? '' : 's'}
                                {ledger.length === 1000
                                    ? translate(" (first 1,000; narrow the filters)")
                                    : ''}
                            </small>
                        </span>
                    }
                >
                    <DataTable<Ledger>
                        label={translate("Diagnostic and SOA ledger")}
                        rows={ledger}
                        rowKey={(row) => row.request_id}
                        empty={translate("No requests for these filters.")}
                        footer={
                            ledger.length > 0 && (
                                <tr>
                                    <th colSpan={9} className="text-right">
                                        {translate("Grand total billed:")}</th>
                                    <th className="text-right tabular-nums">
                                        {money(totals.billed)}
                                    </th>
                                    <th />
                                </tr>
                            )
                        }
                        columns={[
                            {
                                label: translate("Ref #"),
                                cell: (r) => (
                                    <Link
                                        className="underline"
                                        href={
                                            '/hr4/diagnostics/requests' +
                                            query({ id: r.request_id })
                                        }
                                    >
                                        {r.ref_no}
                                    </Link>
                                ),
                            },
                            {
                                label: translate("Patient name"),
                                cell: (r) => r.patient_name,
                            },
                            {
                                label: translate("Cost center"),
                                cell: (r) => r.cost_center,
                            },
                            {
                                label: translate("Diagnostic branch"),
                                cell: (r) => r.branch_name,
                            },
                            {
                                label: translate("Sched date"),
                                cell: (r) => (
                                    <span className="whitespace-nowrap">
                                        {r.schedule_date}
                                    </span>
                                ),
                            },
                            {
                                label: translate("Actual check-up"),
                                cell: (r) => (
                                    <span className="whitespace-nowrap">
                                        {r.actual_checkup_date ?? '-'}
                                    </span>
                                ),
                            },
                            {
                                label: translate("Status"),
                                cell: (r) => <StatusBadge status={r.status} />,
                            },
                            {
                                label: translate("SOA ref #"),
                                cell: (r) => r.soa_ref ?? '-',
                            },
                            {
                                label: translate("SOA date"),
                                cell: (r) => (
                                    <span className="whitespace-nowrap">
                                        {r.soa_date ?? '-'}
                                    </span>
                                ),
                            },
                            {
                                label: translate("Amount (PHP)"),
                                numeric: true,
                                cell: (r) =>
                                    r.status === 'Billed / Closed'
                                        ? number(r.soa_amount ?? 0)
                                        : '-',
                            },
                            {
                                label: translate("Due date"),
                                cell: (r) => (
                                    <span className="whitespace-nowrap">
                                        {r.soa_due_date ?? '-'}
                                    </span>
                                ),
                            },
                        ]}
                    />
                </Panel>
            </div>
        </>
    );
}

DiagnosticReports.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
