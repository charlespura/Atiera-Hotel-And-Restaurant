import { PageTitle } from '@/components/shell/page-title';
import { Head } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

const base = '/hr3/shift/shift-auto-balance';

type Department = { department_id: string; name: string };
type Position = { position_id: string; title: string };
type Person = { employee_id: string; name: string; restDay: string };
type Shift = {
    shift_id: string;
    shift_code: string;
    name: string;
    start_time: string;
    end_time: string;
};
type Props = {
    allDepartments: boolean;
    csrfToken: string;
    departmentId: string;
    departments: Department[];
    durationDays: number;
    minDate: string;
    people: Person[];
    positionId: string;
    positions: Position[];
    shifts: Shift[];
};

function time(value: string) {
    return value.slice(0, 5);
}

export default function ShiftAutoBalance({
    allDepartments,
    csrfToken,
    departmentId,
    departments,
    durationDays,
    minDate,
    people,
    positionId,
    positions,
    shifts,
}: Props) {
    function confirmBalance(event: FormEvent<HTMLFormElement>) {
        if (
            !window.confirm(
                `Auto-balance ${people.length} employee(s)? This writes schedules and notifies employees.`,
            )
        ) {
            event.preventDefault();
        }
    }

    return (
        <>
            <Head title="Shift auto-balance" />
            <div className="space-y-6">
                <header>
                    <PageTitle title="Shift auto-balance" fallback />
                    <p className="text-sm text-muted-foreground">
                        Stagger weekly rest days and rotate selected shifts by
                        week. Existing schedules, approved leave, attendance,
                        and payroll locks are respected.
                    </p>
                </header>

                <Card>
                    <CardHeader>
                        <CardTitle>Who will be balanced</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form
                            method="get"
                            action={base}
                            className="flex flex-wrap items-end gap-3"
                        >
                            {allDepartments && (
                                <label className="space-y-1 text-sm">
                                    <span>Department</span>
                                    <select
                                        name="department_id"
                                        defaultValue={departmentId}
                                        onChange={(event) => {
                                            // Positions come from the picked department: reload them.
                                            const form = event.currentTarget.form;
                                            const position = form?.elements.namedItem('position_id');
                                            if (position instanceof HTMLSelectElement) {
                                                position.value = '';
                                            }
                                            form?.requestSubmit();
                                        }}
                                        className="block min-w-48 rounded border bg-background p-2"
                                    >
                                        <option value="">
                                            Select department
                                        </option>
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
                                <span>Position</span>
                                <select
                                    name="position_id"
                                    defaultValue={positionId}
                                    className="block min-w-48 rounded border bg-background p-2"
                                >
                                    <option value="">Select position</option>
                                    {positions.map((position) => (
                                        <option
                                            key={position.position_id}
                                            value={position.position_id}
                                        >
                                            {position.title}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <Button type="submit">Show employees</Button>
                        </form>
                        <div className="ui-table-scroll mt-4 overflow-x-auto">
                            <table className="ui-table w-full min-w-[420px] text-left text-sm">
                                <thead>
                                    <tr className="border-b">
                                        <th className="p-2">#</th>
                                        <th className="p-2">Employee</th>
                                        <th className="p-2">Rest day</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {people.map((person, index) => (
                                        <tr
                                            key={person.employee_id}
                                            className="border-b"
                                        >
                                            <td className="p-2">{index + 1}</td>
                                            <td className="p-2">
                                                {person.name}
                                            </td>
                                            <td className="p-2">
                                                {person.restDay}
                                            </td>
                                        </tr>
                                    ))}
                                    {people.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan={3}
                                                className="p-4 text-muted-foreground"
                                            >
                                                Choose a department and position
                                                to see active employees.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Balance the shifts</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form
                            method="post"
                            action={base}
                            className="space-y-5"
                            onSubmit={confirmBalance}
                        >
                            <input
                                type="hidden"
                                name="_token"
                                value={csrfToken}
                            />
                            <input
                                type="hidden"
                                name="department_id"
                                value={departmentId}
                            />
                            <input
                                type="hidden"
                                name="position_id"
                                value={positionId}
                            />
                            <div className="flex flex-wrap items-end gap-3">
                                <label className="space-y-1 text-sm">
                                    <span>Start date</span>
                                    <Input
                                        type="date"
                                        name="start_date"
                                        min={minDate}
                                        required
                                        defaultValue={minDate}
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>Duration</span>
                                    <select
                                        name="duration_days"
                                        defaultValue={durationDays}
                                        className="block rounded border bg-background p-2"
                                    >
                                        <option value={7}>1 week</option>
                                        <option value={14}>2 weeks</option>
                                        <option value={21}>3 weeks</option>
                                        <option value={30}>1 month</option>
                                    </select>
                                </label>
                            </div>

                            <fieldset className="space-y-2">
                                <legend className="text-sm font-medium">
                                    Shifts to rotate through
                                </legend>
                                <div className="flex flex-wrap gap-x-5 gap-y-2">
                                    {shifts.map((shift) => (
                                        <label
                                            key={shift.shift_id}
                                            className="flex items-center gap-2 text-sm"
                                        >
                                            <input
                                                type="checkbox"
                                                name="shift_ids[]"
                                                value={shift.shift_id}
                                                defaultChecked
                                            />
                                            <span>
                                                {shift.shift_code} {shift.name}{' '}
                                                ({time(shift.start_time)}–
                                                {time(shift.end_time)})
                                            </span>
                                        </label>
                                    ))}
                                    {shifts.length === 0 && (
                                        <p className="text-sm text-muted-foreground">
                                            No active non-demo shifts are
                                            available.
                                        </p>
                                    )}
                                </div>
                            </fieldset>

                            <label className="flex items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    name="replace_existing"
                                    value="1"
                                    className="mt-1"
                                />
                                <span>
                                    Replace days that are already scheduled.
                                    Approved leave and days with a clock-in are
                                    never changed.
                                </span>
                            </label>

                            <p className="text-sm text-muted-foreground">
                                Each employee gets one staggered rest day per
                                week and keeps the same shift for that week.
                                They move to the next selected shift each week.
                                A shift that violates the configured minimum
                                rest period becomes a rest day instead.
                            </p>

                            <Button
                                type="submit"
                                disabled={
                                    people.length === 0 || shifts.length === 0
                                }
                            >
                                Auto-balance {people.length} employee(s)
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

ShiftAutoBalance.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
