import { PageTitle } from '@/components/shell/page-title';
import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

const base = '/hr3/shift/publish';

type Department = { department_id: string; name: string };
type Publication = {
    published_by_name: string | null;
    published_at: string;
    people_notified: number;
} | null;
type Person = {
    employee_id: string;
    name: string;
    position: string | null;
    days: Record<string, string>;
};
type Week = {
    people: Person[];
    no_schedule: string[];
    shifts: number;
    rest_days: number;
    gaps: Record<string, [string, number, number][]>;
};
type Overview = {
    dates: string[];
    department: string;
    departmentId: string;
    monday: string;
    needsPublishing: boolean;
    publication: Publication;
    publishFrom: string;
    sunday: string;
    weekIsOver: boolean;
    upcoming: {
        monday: string;
        published: boolean;
        publication: Publication;
    }[];
    week: Week;
};
type Props = {
    allDepartments: boolean;
    csrfToken: string;
    departments: Department[];
    overview: Overview;
};

function dateLabel(
    date: string,
    options: Intl.DateTimeFormatOptions = { month: 'short', day: 'numeric' },
): string {
    return new Intl.DateTimeFormat('en', options).format(
        new Date(`${date}T12:00:00`),
    );
}

export default function PublishRoster({
    allDepartments,
    csrfToken,
    departments,
    overview,
}: Props) {
    const {
        dates,
        departmentId,
        monday,
        needsPublishing,
        publication,
        publishFrom,
        sunday,
        weekIsOver,
        upcoming,
        week,
    } = overview;
    const status = publication
        ? 'Published'
        : needsPublishing
          ? 'Draft'
          : 'Visible';

    return (
        <>
            <Head title="Publish roster" />
            <div className="space-y-6">
                <header>
                    <PageTitle title="Publish roster" fallback />
                    <p className="text-sm text-muted-foreground">
                        {overview.department} ·{' '}
                        {dateLabel(monday, {
                            month: 'long',
                            day: 'numeric',
                            year: 'numeric',
                        })}{' '}
                        –{' '}
                        {dateLabel(sunday, {
                            month: 'long',
                            day: 'numeric',
                            year: 'numeric',
                        })}
                    </p>
                </header>

                <Card>
                    <CardContent className="pt-6">
                        <form
                            method="get"
                            action={base}
                            className="flex flex-wrap items-end gap-3"
                        >
                            {allDepartments && (
                                <label className="space-y-1 text-sm">
                                    <span>Department</span>
                                    <select
                                        name="department"
                                        defaultValue={departmentId}
                                        className="block min-w-48 rounded border bg-background p-2"
                                    >
                                        {departments.map((department) => (
                                            <option
                                                key={department.department_id}
                                                value={department.department_id}
                                            >
                                                {department.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            )}
                            <label className="space-y-1 text-sm">
                                <span>Week of</span>
                                <Input
                                    type="date"
                                    name="week"
                                    required
                                    defaultValue={monday}
                                />
                            </label>
                            <Button type="submit">Show</Button>
                            <Button asChild variant="outline">
                                <Link href={base}>Next week</Link>
                            </Button>
                        </form>
                        <nav
                            aria-label="Upcoming roster weeks"
                            className="mt-4 flex flex-wrap gap-2"
                        >
                            {upcoming.map((item) => {
                                const query = new URLSearchParams({
                                    department: departmentId,
                                    week: item.monday,
                                });
                                const label = item.publication
                                    ? 'Published'
                                    : item.published
                                      ? 'Visible'
                                      : 'Draft';
                                return (
                                    <Link
                                        key={item.monday}
                                        href={`${base}?${query.toString()}`}
                                        className={`rounded border px-3 py-1.5 text-sm ${item.monday === monday ? 'border-primary bg-primary/10' : 'border-border'}`}
                                    >
                                        {dateLabel(item.monday)} · {label}
                                    </Link>
                                );
                            })}
                        </nav>
                    </CardContent>
                </Card>

                <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {[
                        [
                            'Week',
                            `${dateLabel(monday)} – ${dateLabel(sunday)}`,
                            `${week.people.length} ${week.people.length === 1 ? 'person' : 'people'} in the department`,
                        ],
                        [
                            'Status',
                            status,
                            publication
                                ? `By ${publication.published_by_name || 'a manager'} · ${publication.people_notified} told`
                                : needsPublishing
                                  ? 'Staff do not see this week yet'
                                  : `Visible from ${dateLabel(publishFrom)}`,
                        ],
                        [
                            'Shifts',
                            String(week.shifts),
                            `${week.rest_days} rest day(s) set`,
                        ],
                        [
                            'No schedule',
                            String(week.no_schedule.length),
                            'People with nothing that week',
                        ],
                    ].map(([label, value, note]) => (
                        <Card key={label}>
                            <CardHeader>
                                <CardTitle>{label}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="text-2xl font-semibold">
                                    {value}
                                </div>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {note}
                                </p>
                            </CardContent>
                        </Card>
                    ))}
                </section>

                {week.no_schedule.length > 0 && (
                    <p
                        role="status"
                        className="rounded border border-amber-500/50 bg-amber-500/10 p-3 text-sm"
                    >
                        {week.no_schedule.length} employee(s) have nothing
                        scheduled this week:{' '}
                        {week.no_schedule.slice(0, 8).join(', ')}
                        {week.no_schedule.length > 8 ? '…' : ''}.{' '}
                        <Link className="underline" href="/hr3/shift/no-shift">
                            Assign them
                        </Link>{' '}
                        or give rest days.
                    </p>
                )}
                {Object.keys(week.gaps).length > 0 && (
                    <p
                        role="status"
                        className="rounded border border-amber-500/50 bg-amber-500/10 p-3 text-sm"
                    >
                        The staffing planner needs more people on{' '}
                        {Object.entries(week.gaps)
                            .map(
                                ([date, gaps]) =>
                                    `${dateLabel(date, { weekday: 'short', month: 'short', day: 'numeric' })}: ${gaps.map(([area, need, scheduled]) => `${area} ${need - scheduled} of ${need}`).join(', ')}`,
                            )
                            .join('; ')}
                        .{' '}
                        <Link
                            className="underline"
                            href={`/hr3/staffing/planner.php?start=${monday}`}
                        >
                            Open the planner
                        </Link>
                    </p>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>
                            The week{' '}
                            <span className="ml-2 text-sm font-normal text-muted-foreground">
                                Shift codes, rest days and approved leave
                            </span>
                            <Link
                                className="float-right text-sm font-normal underline"
                                href="/hr3/shift/assign-shift"
                            >
                                Edit on the roster board
                            </Link>
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="ui-table-scroll overflow-x-auto">
                            <table className="ui-table w-full min-w-[760px] text-left text-sm">
                                <thead>
                                    <tr className="border-b">
                                        <th className="p-2">Employee</th>
                                        {dates.map((date) => (
                                            <th key={date} className="p-2">
                                                {dateLabel(date, {
                                                    weekday: 'short',
                                                    day: 'numeric',
                                                })}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {week.people.map((person) => (
                                        <tr
                                            key={person.employee_id}
                                            className="border-b"
                                        >
                                            <td className="p-2">
                                                <strong>{person.name}</strong>
                                                <small className="block text-muted-foreground">
                                                    {person.position || ''}
                                                </small>
                                            </td>
                                            {dates.map((date) => {
                                                const value =
                                                    person.days[date] || '';
                                                return (
                                                    <td
                                                        key={date}
                                                        className="p-2"
                                                    >
                                                        {value === 'Rest' ||
                                                        value === 'Leave' ? (
                                                            <span className="rounded-full border px-2 py-0.5 text-xs">
                                                                {value}
                                                            </span>
                                                        ) : (
                                                            value || (
                                                                <span className="text-muted-foreground">
                                                                    —
                                                                </span>
                                                            )
                                                        )}
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                    {week.people.length === 0 && (
                                        <tr>
                                            <td
                                                className="p-4 text-muted-foreground"
                                                colSpan={8}
                                            >
                                                No active employees in this
                                                department.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="pt-6">
                        {publication ? (
                            <p>
                                This week is published. Any change now sends the
                                employee their updated week at once; staff can
                                request changes with{' '}
                                <Link
                                    className="underline"
                                    href="/hr3/shift/req-shift"
                                >
                                    shift requests
                                </Link>
                                .
                            </p>
                        ) : !needsPublishing ? (
                            <p className="text-muted-foreground">
                                Staff already see this week: rosters are
                                published from the week of{' '}
                                {dateLabel(publishFrom)} (Attendance rules).
                            </p>
                        ) : weekIsOver ? (
                            <p className="text-muted-foreground">
                                This week is over.
                            </p>
                        ) : (
                            <form
                                method="post"
                                action={base}
                                className="flex flex-wrap items-center gap-3"
                                onSubmit={(event) => {
                                    if (
                                        !window.confirm(
                                            'Publish this week? Each employee gets their schedule now.',
                                        )
                                    ) {
                                        event.preventDefault();
                                    }
                                }}
                            >
                                <input
                                    type="hidden"
                                    name="_token"
                                    value={csrfToken}
                                />
                                <input
                                    type="hidden"
                                    name="action"
                                    value="publish"
                                />
                                <input
                                    type="hidden"
                                    name="department"
                                    value={departmentId}
                                />
                                <input
                                    type="hidden"
                                    name="week"
                                    value={monday}
                                />
                                <Button
                                    type="submit"
                                    disabled={week.shifts === 0}
                                >
                                    Publish the week
                                </Button>
                                <span className="text-sm text-muted-foreground">
                                    Staff see the week and each person gets one
                                    message with their shifts. Until then,
                                    changes send nothing.
                                </span>
                            </form>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

PublishRoster.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
