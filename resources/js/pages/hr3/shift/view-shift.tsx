import { PageTitle } from '@/components/shell/page-title';
import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

const base = '/hr3/shift/view-shift';

type Filters = {
    date: string;
    employee: string;
    shift: string;
    status: string;
    notes: string;
};
type Row = {
    date: string;
    employee: string;
    department: string | null;
    shiftCode: string | null;
    shiftName: string | null;
    startTime: string | null;
    endTime: string | null;
    status: string;
    notes: string | null;
    isToday: boolean;
};
type Props = {
    filters: Filters;
    pagination: {
        currentPage: number;
        lastPage: number;
        perPage: number;
        total: number;
    };
    rows: Row[];
    scope: 'department' | 'all';
    stats: {
        total: number;
        today: number;
        week: number;
        rest: number;
        people: number;
    };
    today: string;
};

function dateLabel(date: string) {
    return new Intl.DateTimeFormat('en', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    }).format(new Date(`${date}T12:00:00`));
}

function timeLabel(value: string | null) {
    if (!value) {
        return '—';
    }
    const [hour = '0', minute = '00'] = value.split(':');
    const date = new Date();
    date.setHours(Number(hour), Number(minute), 0, 0);
    return new Intl.DateTimeFormat('en', {
        hour: 'numeric',
        minute: '2-digit',
    }).format(date);
}

function pageHref(page: number, perPage: number, filters: Filters): string {
    const query = new URLSearchParams();
    Object.entries(filters).forEach(([key, value]) => {
        if (value) {
            query.set(key, value);
        }
    });
    query.set('page', String(page));
    query.set('per_page', String(perPage));
    return `${base}?${query.toString()}`;
}

function statusLabel(status: string) {
    return status
        .split('_')
        .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
        .join(' ');
}

export default function DepartmentSchedule({
    filters,
    pagination,
    rows,
    scope,
    stats,
    today,
}: Props) {
    const first = pagination.total
        ? (pagination.currentPage - 1) * pagination.perPage + 1
        : 0;
    const last = Math.min(
        pagination.currentPage * pagination.perPage,
        pagination.total,
    );

    return (
        <>
            <Head title="Department schedule" />
            <div className="space-y-6">
                <header>
                    <PageTitle title="Department schedule" fallback />
                    <p className="text-sm text-muted-foreground">
                        {scope === 'department'
                            ? 'Your department'
                            : 'All departments'}
                        {' · Today: '}
                        {dateLabel(today)}
                    </p>
                </header>

                <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {[
                        ['Shifts today', stats.today],
                        ['Next 7 days', stats.week],
                        ['Employees', stats.people],
                        ['Rest days', stats.rest],
                    ].map(([label, count]) => (
                        <Card key={String(label)}>
                            <CardHeader>
                                <CardTitle>{label}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="text-2xl font-semibold">
                                    {count}
                                </div>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {label === 'Rest days'
                                        ? `Of ${stats.total.toLocaleString()} schedule rows`
                                        : label === 'Next 7 days'
                                          ? 'Scheduled from today'
                                          : label === 'Employees'
                                            ? scope === 'department'
                                                ? 'In your department'
                                                : 'Across all departments'
                                            : dateLabel(today)}
                                </p>
                            </CardContent>
                        </Card>
                    ))}
                </section>

                <Card>
                    <CardHeader>
                        <CardTitle>
                            Employee shift schedule
                            <span className="ml-2 text-sm font-normal text-muted-foreground">
                                Today’s rows are highlighted
                            </span>
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form
                            method="get"
                            action={base}
                            className="mb-5 flex flex-wrap items-end gap-3"
                        >
                            <label className="space-y-1 text-sm">
                                <span>Date</span>
                                <Input
                                    type="date"
                                    name="date"
                                    defaultValue={filters.date}
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span>Employee</span>
                                <Input
                                    type="search"
                                    name="employee"
                                    placeholder="Name"
                                    defaultValue={filters.employee}
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span>Shift</span>
                                <Input
                                    type="search"
                                    name="shift"
                                    placeholder="Code or name"
                                    defaultValue={filters.shift}
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span>Status</span>
                                <select
                                    name="status"
                                    defaultValue={filters.status}
                                    className="block rounded border bg-background p-2"
                                >
                                    <option value="">All statuses</option>
                                    <option value="scheduled">Scheduled</option>
                                    <option value="rest_day">Rest day</option>
                                    <option value="completed">Completed</option>
                                    <option value="absent">Absent</option>
                                </select>
                            </label>
                            <label className="space-y-1 text-sm">
                                <span>Notes</span>
                                <Input
                                    type="search"
                                    name="notes"
                                    placeholder="Contains..."
                                    defaultValue={filters.notes}
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span>Rows</span>
                                <select
                                    name="per_page"
                                    defaultValue={pagination.perPage}
                                    className="block rounded border bg-background p-2"
                                >
                                    {[10, 25, 50, 100].map((size) => (
                                        <option key={size} value={size}>
                                            {size}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <div className="flex gap-2">
                                <Button type="submit">Filter</Button>
                                <Button asChild variant="outline">
                                    <Link href={base}>Reset</Link>
                                </Button>
                            </div>
                        </form>

                        <div className="ui-table-scroll overflow-x-auto">
                            <table className="ui-table w-full min-w-[850px] text-left text-sm">
                                <thead>
                                    <tr className="border-b">
                                        {[
                                            'Date',
                                            'Employee',
                                            'Shift',
                                            'Time',
                                            'Status',
                                            'Notes',
                                        ].map((heading) => (
                                            <th key={heading} className="p-2">
                                                {heading}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row) => (
                                        <tr
                                            key={`${row.date}-${row.employee}-${row.status}`}
                                            className={`border-b ${row.isToday ? 'bg-primary/5' : ''}`}
                                        >
                                            <td className="p-2 whitespace-nowrap">
                                                <strong>
                                                    {dateLabel(row.date)}
                                                </strong>
                                                <small className="block text-muted-foreground">
                                                    {new Intl.DateTimeFormat(
                                                        'en',
                                                        { weekday: 'long' },
                                                    ).format(
                                                        new Date(
                                                            `${row.date}T12:00:00`,
                                                        ),
                                                    )}
                                                </small>
                                            </td>
                                            <td className="p-2">
                                                <strong>{row.employee}</strong>
                                                {row.department && (
                                                    <small className="block text-muted-foreground">
                                                        {row.department}
                                                    </small>
                                                )}
                                            </td>
                                            <td className="p-2">
                                                {row.shiftCode ? (
                                                    <>
                                                        <strong>
                                                            {row.shiftCode}
                                                        </strong>{' '}
                                                        <span className="text-muted-foreground">
                                                            {row.shiftName}
                                                        </span>
                                                    </>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                            <td className="p-2 whitespace-nowrap tabular-nums">
                                                {row.startTime
                                                    ? `${timeLabel(row.startTime)} – ${timeLabel(row.endTime)}`
                                                    : '—'}
                                            </td>
                                            <td className="p-2">
                                                <span className="rounded-full border px-2 py-1 text-xs">
                                                    {statusLabel(row.status)}
                                                </span>
                                            </td>
                                            <td className="max-w-64 p-2 whitespace-normal text-muted-foreground">
                                                {row.notes || '—'}
                                            </td>
                                        </tr>
                                    ))}
                                    {rows.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan={6}
                                                className="p-5 text-muted-foreground"
                                            >
                                                No schedules match these
                                                filters.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <footer className="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm">
                            <span className="text-muted-foreground">
                                Showing {first}–{last} of{' '}
                                {pagination.total.toLocaleString()} schedules
                            </span>
                            <nav
                                aria-label="Schedule pages"
                                className="flex items-center gap-2"
                            >
                                <Button
                                    asChild
                                    size="sm"
                                    variant="outline"
                                    disabled={pagination.currentPage <= 1}
                                >
                                    <Link
                                        href={pageHref(
                                            pagination.currentPage - 1,
                                            pagination.perPage,
                                            filters,
                                        )}
                                        aria-disabled={
                                            pagination.currentPage <= 1
                                        }
                                    >
                                        Previous
                                    </Link>
                                </Button>
                                <span>
                                    Page {pagination.currentPage} of{' '}
                                    {pagination.lastPage}
                                </span>
                                <Button
                                    asChild
                                    size="sm"
                                    variant="outline"
                                    disabled={
                                        pagination.currentPage >=
                                        pagination.lastPage
                                    }
                                >
                                    <Link
                                        href={pageHref(
                                            pagination.currentPage + 1,
                                            pagination.perPage,
                                            filters,
                                        )}
                                        aria-disabled={
                                            pagination.currentPage >=
                                            pagination.lastPage
                                        }
                                    >
                                        Next
                                    </Link>
                                </Button>
                            </nav>
                        </footer>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

DepartmentSchedule.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
