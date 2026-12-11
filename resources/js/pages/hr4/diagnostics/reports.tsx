import { Head, Link } from '@inertiajs/react';
import {
    Building2,
    FileSpreadsheet,
    MapPin,
    Printer,
    Table,
} from 'lucide-react';
import type { ReactNode } from 'react';
import {
    DataTable,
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
                empty="No requests for these filters."
                columns={[
                    { label: column, cell: (row) => row.label },
                    {
                        label: 'Requests',
                        numeric: true,
                        cell: (row) => row.requests,
                    },
                    {
                        label: 'Completed',
                        numeric: true,
                        cell: (row) => row.done,
                    },
                    {
                        label: 'Billed total (PHP)',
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
            <Head title="Diagnostic reports & billing" />
            <div className="space-y-4 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Diagnostic scheduling &amp; SOA billing report
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Employee check-up utilization, pending HR billing,
                            and SOA summaries
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2 print:hidden">
                        <Button asChild>
                            <a href={exportUrl('csv')}>
                                <FileSpreadsheet className="size-4" /> Export
                                CSV
                            </a>
                        </Button>
                        <Button asChild variant="outline">
                            <a href={exportUrl('xlsx')}>Excel</a>
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => window.print()}
                        >
                            <Printer className="size-4" /> Print report
                        </Button>
                    </div>
                </div>

                <Stats>
                    <Stat
                        label="Total requests (filtered)"
                        value={totals.total}
                    />
                    <Stat
                        label="Completed / billed check-ups"
                        value={totals.done}
                    />
                    <Stat
                        label="Unbilled (pending HR SOA)"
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
                                    Encode SOAs →
                                </Link>
                            )
                        }
                    />
                    <Stat
                        label="Total billed SOA amount"
                        value={money(totals.billed)}
                    />
                </Stats>

                <Panel className="print:hidden">
                    <form
                        method="get"
                        className="flex flex-wrap items-end gap-3"
                        aria-label="Report filters"
                    >
                        <Field label="Date from">
                            <Input
                                type="date"
                                name="from"
                                defaultValue={filters.from}
                            />
                        </Field>
                        <Field label="Date to">
                            <Input
                                type="date"
                                name="to"
                                defaultValue={filters.to}
                                min={filters.from || undefined}
                            />
                        </Field>
                        <Field label="Diagnostic branch">
                            <Select
                                name="branch"
                                defaultValue={filters.branch}
                                blank="All branches"
                                options={props.branches}
                            />
                        </Field>
                        <Field label="Cost center / BU">
                            <Select
                                name="department"
                                defaultValue={filters.department}
                                blank="All cost centers"
                                options={props.departments}
                            />
                        </Field>
                        <Field label="Status">
                            <Select
                                name="status"
                                defaultValue={filters.status}
                                blank="All statuses"
                                options={props.statuses}
                            />
                        </Field>
                        <Button type="submit">Apply</Button>
                        {(labels.length > 0 || props.dateError) && (
                            <Button asChild variant="outline">
                                <Link href={BASE}>Clear</Link>
                            </Button>
                        )}
                    </form>
                    {props.dateError && (
                        <Notice tone="warning">
                            "Date to" cannot be earlier than "Date from", so it
                            was ignored.
                        </Notice>
                    )}
                </Panel>
                {labels.length > 0 && (
                    <p className="hidden text-sm text-muted-foreground print:block">
                        Filters:{' '}
                        {labels
                            .map(([key, value]) => `${key}: ${value}`)
                            .join(' · ')}
                    </p>
                )}

                <div className="grid gap-4 xl:grid-cols-2">
                    <Utilization
                        title="Utilization & cost by cost center"
                        column="Cost center"
                        icon={<Building2 className="size-4" />}
                        rows={props.byCostCenter}
                    />
                    <Utilization
                        title="Utilization & cost by diagnostic branch"
                        column="Diagnostic branch"
                        icon={<MapPin className="size-4" />}
                        rows={props.byBranch}
                    />
                </div>

                <Panel
                    title={
                        <span className="flex items-center gap-2">
                            <Table className="size-4" /> Detailed diagnostic
                            &amp; SOA ledger
                            <small className="font-normal text-muted-foreground">
                                {ledger.length} request
                                {ledger.length === 1 ? '' : 's'}
                                {ledger.length === 1000
                                    ? ' (first 1,000; narrow the filters)'
                                    : ''}
                            </small>
                        </span>
                    }
                >
                    <DataTable<Ledger>
                        label="Diagnostic and SOA ledger"
                        rows={ledger}
                        rowKey={(row) => row.request_id}
                        empty="No requests for these filters."
                        footer={
                            ledger.length > 0 && (
                                <tr>
                                    <th colSpan={9} className="text-right">
                                        Grand total billed:
                                    </th>
                                    <th className="text-right tabular-nums">
                                        {money(totals.billed)}
                                    </th>
                                    <th />
                                </tr>
                            )
                        }
                        columns={[
                            {
                                label: 'Ref #',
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
                                label: 'Patient name',
                                cell: (r) => r.patient_name,
                            },
                            {
                                label: 'Cost center',
                                cell: (r) => r.cost_center,
                            },
                            {
                                label: 'Diagnostic branch',
                                cell: (r) => r.branch_name,
                            },
                            {
                                label: 'Sched date',
                                cell: (r) => (
                                    <span className="whitespace-nowrap">
                                        {r.schedule_date}
                                    </span>
                                ),
                            },
                            {
                                label: 'Actual check-up',
                                cell: (r) => (
                                    <span className="whitespace-nowrap">
                                        {r.actual_checkup_date ?? '-'}
                                    </span>
                                ),
                            },
                            {
                                label: 'Status',
                                cell: (r) => <StatusBadge status={r.status} />,
                            },
                            {
                                label: 'SOA ref #',
                                cell: (r) => r.soa_ref ?? '-',
                            },
                            {
                                label: 'SOA date',
                                cell: (r) => (
                                    <span className="whitespace-nowrap">
                                        {r.soa_date ?? '-'}
                                    </span>
                                ),
                            },
                            {
                                label: 'Amount (PHP)',
                                numeric: true,
                                cell: (r) =>
                                    r.status === 'Billed / Closed'
                                        ? number(r.soa_amount ?? 0)
                                        : '-',
                            },
                            {
                                label: 'Due date',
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
