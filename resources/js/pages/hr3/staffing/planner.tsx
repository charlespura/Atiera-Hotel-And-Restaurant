import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

const base = '/hr3/staffing/planner';

type Area = {
    key: string;
    label: string;
    setting: string;
    description: string;
    departmentId: string;
};
type DayArea = {
    label: string;
    departmentId: string;
    scheduled: number;
    need: number;
    gap: number;
};
type Day = {
    date: string;
    inHouse: number;
    toClean: number;
    arrivals: number;
    departures: number;
    banquets: number;
    banquetGuests: number;
    areas: Record<string, DayArea>;
};
type Props = {
    all: boolean;
    areas: Record<string, Area>;
    csrfToken: string;
    days: Day[];
    departments: { id: string; name: string }[];
    freeEmployees: { id: string; name: string; position: string | null }[];
    mayPlan: Record<string, boolean>;
    missing: string[];
    pickArea: string | null;
    pickDate: string;
    selectedDay: Day | null;
    settings: Record<string, string>;
    shifts: { id: string; label: string }[];
    start: string;
    today: string;
};

function dateLabel(date: string, options: Intl.DateTimeFormatOptions) {
    return new Intl.DateTimeFormat('en', options).format(
        new Date(`${date}T12:00:00`),
    );
}

function fillHref(start: string, date: string, area: string) {
    const query = new URLSearchParams({ start, date, area });
    return `${base}?${query.toString()}`;
}

export default function StaffingPlanner(props: Props) {
    const selectedArea =
        props.pickArea !== null ? props.areas[props.pickArea] : null;
    const selectedPlanArea =
        props.pickArea !== null
            ? props.selectedDay?.areas[props.pickArea]
            : null;
    const gap = selectedPlanArea?.gap ?? 0;

    return (
        <>
            <Head title={translate("Staffing planner")} />
            <div className="space-y-6">
                <header>
                    <PageTitle title={translate("Staffing planner")} fallback />
                    <p className="text-sm text-muted-foreground">
                        Staff needed vs scheduled · CORE1 occupancy and arrivals
                        · CORE2 banquets
                    </p>
                </header>

                {props.missing.length > 0 && (
                    <div className="rounded-md border border-amber-500/50 bg-amber-500/10 p-3 text-sm">
                        Choose the HR department for {props.missing.join(', ')}{' '}
                        in the settings so the planner can count and suggest
                        staff.
                    </div>
                )}

                <div className="hr-split hr-split-form">
                    <div className="space-y-6">
                        <Card>
                            <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
                                <CardTitle>
                                    Staff needed vs scheduled
                                    <span className="mt-1 block text-sm font-normal text-muted-foreground">
                                        From hotel occupancy, arrivals and
                                        confirmed banquets
                                    </span>
                                </CardTitle>
                                <form
                                    method="get"
                                    action={base}
                                    className="flex items-end gap-2"
                                >
                                    <label className="space-y-1 text-sm">
                                        <span>{translate("From")}</span>
                                        <Input
                                            type="date"
                                            name="start"
                                            defaultValue={props.start}
                                        />
                                    </label>
                                    <Button type="submit">{translate("Show")}</Button>
                                </form>
                            </CardHeader>
                            <CardContent>
                                <div className="ui-table-scroll overflow-x-auto">
                                    <table className="ui-table w-full min-w-[900px] text-left text-sm">
                                        <thead>
                                            <tr className="border-b">
                                                <th className="p-2">{translate("Day")}</th>
                                                <th className="p-2">{translate("Hotel")}</th>
                                                <th className="p-2">
                                                    Banquets
                                                </th>
                                                {Object.values(props.areas).map(
                                                    (area) => (
                                                        <th
                                                            key={area.key}
                                                            className="p-2"
                                                        >
                                                            {area.label}
                                                        </th>
                                                    ),
                                                )}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {props.days.map((day) => (
                                                <tr
                                                    key={day.date}
                                                    className="border-b"
                                                >
                                                    <td className="p-2 whitespace-nowrap">
                                                        <strong>
                                                            {dateLabel(
                                                                day.date,
                                                                {
                                                                    weekday:
                                                                        'short',
                                                                    month: 'short',
                                                                    day: 'numeric',
                                                                },
                                                            )}
                                                        </strong>
                                                    </td>
                                                    <td className="p-2">
                                                        {day.inHouse} in house ·{' '}
                                                        {day.toClean} to clean
                                                        <small className="block text-muted-foreground">
                                                            {day.arrivals}{' '}
                                                            arrivals ·{' '}
                                                            {day.departures}{' '}
                                                            departures
                                                        </small>
                                                    </td>
                                                    <td className="p-2">
                                                        {day.banquets > 0
                                                            ? `${day.banquets} · ${day.banquetGuests} guests`
                                                            : '—'}
                                                    </td>
                                                    {Object.values(
                                                        props.areas,
                                                    ).map((area) => {
                                                        const data =
                                                            day.areas[area.key];
                                                        return (
                                                            <td
                                                                key={area.key}
                                                                className="p-2"
                                                            >
                                                                {data.scheduled}{' '}
                                                                / {data.need}
                                                                {data.departmentId &&
                                                                    (data.gap >
                                                                    0 ? (
                                                                        <span className="ml-1 rounded-full border border-destructive/40 px-2 py-0.5 text-xs text-destructive">
                                                                            {
                                                                                data.gap
                                                                            }{' '}
                                                                            short
                                                                        </span>
                                                                    ) : (
                                                                        <span className="ml-1 rounded-full border px-2 py-0.5 text-xs">
                                                                            Ready
                                                                        </span>
                                                                    ))}
                                                                {data.gap > 0 &&
                                                                    props
                                                                        .mayPlan[
                                                                        area.key
                                                                    ] &&
                                                                    day.date >=
                                                                        props.today && (
                                                                        <Link
                                                                            className="mt-1 block text-primary underline"
                                                                            href={fillHref(
                                                                                props.start,
                                                                                day.date,
                                                                                area.key,
                                                                            )}
                                                                        >
                                                                            Fill
                                                                        </Link>
                                                                    )}
                                                            </td>
                                                        );
                                                    })}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                <p className="mt-3 text-sm text-muted-foreground">
                                    Scheduled / needed.{' '}
                                    {Object.values(props.areas)
                                        .map(
                                            (area) =>
                                                `${area.label}: ${area.description}`,
                                        )
                                        .join(' · ')}
                                    .
                                </p>
                            </CardContent>
                        </Card>

                        {selectedArea && props.pickDate && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        {selectedArea.label}  {translate("on")}{' '}
                                        {dateLabel(props.pickDate, {
                                            weekday: 'long',
                                            month: 'short',
                                            day: 'numeric',
                                        })}
                                    </CardTitle>
                                    <p className="text-sm text-muted-foreground">
                                        {selectedPlanArea
                                            ? `${selectedPlanArea.scheduled} scheduled of ${selectedPlanArea.need} needed`
                                            : ''}
                                    </p>
                                </CardHeader>
                                <CardContent>
                                    {props.freeEmployees.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">
                                            Nobody in this department is free
                                            that day (everyone is scheduled or
                                            on leave).
                                        </p>
                                    ) : (
                                        <form
                                            method="post"
                                            action={base}
                                            className="space-y-4"
                                        >
                                            <input
                                                type="hidden"
                                                name="_token"
                                                value={props.csrfToken}
                                            />
                                            <input
                                                type="hidden"
                                                name="action"
                                                value="assign"
                                            />
                                            <input
                                                type="hidden"
                                                name="start"
                                                value={props.start}
                                            />
                                            <input
                                                type="hidden"
                                                name="date"
                                                value={props.pickDate}
                                            />
                                            <input
                                                type="hidden"
                                                name="area"
                                                value={selectedArea.key}
                                            />
                                            <label className="block space-y-1 text-sm">
                                                <span>{translate("Shift")}</span>
                                                <select
                                                    name="shift_id"
                                                    required
                                                    className="block w-full rounded-md border bg-background p-2"
                                                    defaultValue=""
                                                >
                                                    <option value="" disabled>
                                                        Select shift…
                                                    </option>
                                                    {props.shifts.map(
                                                        (shift) => (
                                                            <option
                                                                key={shift.id}
                                                                value={shift.id}
                                                            >
                                                                {shift.label}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </label>
                                            <div>
                                                <p className="text-sm font-medium">
                                                    Free employees
                                                </p>
                                                <p className="mb-2 text-sm text-muted-foreground">
                                                    The first {gap} are
                                                    suggested to fill the gap.
                                                </p>
                                                <div className="space-y-2">
                                                    {props.freeEmployees.map(
                                                        (employee, index) => (
                                                            <label
                                                                key={
                                                                    employee.id
                                                                }
                                                                className="flex items-center gap-2 text-sm"
                                                            >
                                                                <input
                                                                    type="checkbox"
                                                                    name="employees[]"
                                                                    value={
                                                                        employee.id
                                                                    }
                                                                    defaultChecked={
                                                                        index <
                                                                        gap
                                                                    }
                                                                />
                                                                <span>
                                                                    {
                                                                        employee.name
                                                                    }
                                                                    {employee.position && (
                                                                        <small className="ml-2 text-muted-foreground">
                                                                            {
                                                                                employee.position
                                                                            }
                                                                        </small>
                                                                    )}
                                                                </span>
                                                            </label>
                                                        ),
                                                    )}
                                                </div>
                                            </div>
                                            <Button type="submit">
                                                Assign shifts
                                            </Button>
                                        </form>
                                    )}
                                </CardContent>
                            </Card>
                        )}
                    </div>

                    <Card className="h-fit">
                        <CardHeader>
                            <CardTitle>How it works</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <ol className="hr-timeline">
                                <li>
                                    Rooms to clean are rooms in house the night
                                    before (check-outs and stay-overs).
                                </li>
                                <li>
                                    Front desk needs grow with arrivals; Food
                                    &amp; Beverage with confirmed banquet
                                    guests.
                                </li>
                                <li>
                                    Scheduled means HR3 shifts of that
                                    department&apos;s employees on the day.
                                </li>
                                <li>
                                    Fill suggests people who are free and not on
                                    leave; you choose the shift and confirm.
                                </li>
                            </ol>
                            {props.all && (
                                <>
                                    <hr />
                                    <h2 className="font-semibold">{translate("Settings")}</h2>
                                    <form
                                        method="post"
                                        action={base}
                                        className="space-y-3"
                                    >
                                        <input
                                            type="hidden"
                                            name="_token"
                                            value={props.csrfToken}
                                        />
                                        <input
                                            type="hidden"
                                            name="action"
                                            value="settings"
                                        />
                                        <input
                                            type="hidden"
                                            name="start"
                                            value={props.start}
                                        />
                                        {Object.values(props.areas).map(
                                            (area) => (
                                                <label
                                                    key={area.key}
                                                    className="block space-y-1 text-sm"
                                                >
                                                    <span>
                                                        {area.label} department
                                                    </span>
                                                    <select
                                                        name={area.setting}
                                                        defaultValue={
                                                            props.settings[
                                                                area.setting
                                                            ]
                                                        }
                                                        className="block w-full rounded-md border bg-background p-2"
                                                    >
                                                        <option value="">
                                                            Choose department
                                                        </option>
                                                        {props.departments.map(
                                                            (department) => (
                                                                <option
                                                                    key={
                                                                        department.id
                                                                    }
                                                                    value={
                                                                        department.id
                                                                    }
                                                                >
                                                                    {
                                                                        department.name
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                </label>
                                            ),
                                        )}
                                        <div className="grid grid-cols-2 gap-3">
                                            <label className="space-y-1 text-sm">
                                                <span>Rooms per attendant</span>
                                                <Input
                                                    type="number"
                                                    name="staffing_rooms_per_attendant"
                                                    id="staffing_rooms_per_attendant"
                                                    min={1}
                                                    max={40}
                                                    defaultValue={
                                                        props.settings
                                                            .staffing_rooms_per_attendant
                                                    }
                                                />
                                            </label>
                                            <label className="space-y-1 text-sm">
                                                <span>
                                                    Front office per day
                                                </span>
                                                <Input
                                                    type="number"
                                                    name="staffing_frontoffice_base"
                                                    id="staffing_frontoffice_base"
                                                    min={0}
                                                    max={20}
                                                    defaultValue={
                                                        props.settings
                                                            .staffing_frontoffice_base
                                                    }
                                                />
                                            </label>
                                            <label className="space-y-1 text-sm">
                                                <span>
                                                    Arrivals per extra agent
                                                </span>
                                                <Input
                                                    type="number"
                                                    name="staffing_arrivals_per_agent"
                                                    id="staffing_arrivals_per_agent"
                                                    min={1}
                                                    max={200}
                                                    defaultValue={
                                                        props.settings
                                                            .staffing_arrivals_per_agent
                                                    }
                                                />
                                            </label>
                                            <label className="space-y-1 text-sm">
                                                <span>
                                                    Restaurant staff per day
                                                </span>
                                                <Input
                                                    type="number"
                                                    name="staffing_fnb_base"
                                                    id="staffing_fnb_base"
                                                    min={0}
                                                    max={50}
                                                    defaultValue={
                                                        props.settings
                                                            .staffing_fnb_base
                                                    }
                                                />
                                            </label>
                                        </div>
                                        <label className="block space-y-1 text-sm">
                                            <span>
                                                Banquet guests per server
                                            </span>
                                            <Input
                                                type="number"
                                                name="staffing_guests_per_server"
                                                id="staffing_guests_per_server"
                                                min={1}
                                                max={100}
                                                defaultValue={
                                                    props.settings
                                                        .staffing_guests_per_server
                                                }
                                            />
                                        </label>
                                        <Button type="submit">
                                            {translate("Save settings")}</Button>
                                    </form>
                                </>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

StaffingPlanner.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
