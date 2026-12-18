import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { FlashMessage, FormErrors } from '@/components/erp';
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
type BalanceCell = {
    employee_id: string;
    date: string;
    current: string;
    value: string;
    status: 'add' | 'replace' | 'kept' | 'unchanged' | 'skipped';
    reasons: string[];
};
type BalancePlan = {
    cells: BalanceCell[];
    changes: number;
    fingerprint: string;
    shiftLabels: Record<string, string>;
    publishedWeeks: string[];
};
type BalanceSettings = { startDate: string; durationDays: number; shiftIds: string[]; replace: boolean };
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
    plan?: BalancePlan | null;
    previewError?: string | null;
    previewSettings?: BalanceSettings | null;
};

function time(value: string) {
    return value.slice(0, 5);
}

const dayLabel = new Intl.DateTimeFormat('en', { weekday: 'short', month: 'short', day: 'numeric' });
const cellStatus = {
    add: 'New',
    replace: 'Replace',
    kept: 'Kept',
    unchanged: 'Unchanged',
    skipped: 'Skipped',
};

function BalancePreview({ plan, people }: { plan: BalancePlan; people: Person[] }) {
    const weeks: string[][] = [];
    for (const date of [...new Set(plan.cells.map((cell) => cell.date))].sort()) {
        if (weeks.length === 0 || new Date(`${date}T12:00:00`).getDay() === 1) weeks.push([]);
        weeks[weeks.length - 1].push(date);
    }
    const cells = new Map(plan.cells.map((cell) => [`${cell.employee_id}:${cell.date}`, cell]));
    const shiftLabel = (value: string) => value === '' ? 'Unassigned' : value === 'rest' ? 'Rest day' : plan.shiftLabels[value] ?? 'Shift';
    const skipped = plan.cells.filter((cell) => cell.status === 'skipped').length;
    return <>
        <p role="status" className="text-sm">
            {plan.changes} to change · {plan.cells.length - plan.changes - skipped} kept or unchanged · {skipped} skipped
        </p>
        {weeks.map((dates) => <div key={dates[0]} className="ui-table-scroll overflow-x-auto" tabIndex={0} role="region"
            aria-label={`Preview starting ${dayLabel.format(new Date(`${dates[0]}T12:00:00`))}`}>
            <table className="ui-table w-full table-fixed text-left text-sm" style={{ minWidth: `${10 + dates.length * 8}rem` }}>
                <colgroup><col className="w-40" /><col span={dates.length} /></colgroup>
                <thead><tr><th scope="col">{translate("Employee")}</th>{dates.map((date) =>
                    <th key={date} scope="col"><span className="whitespace-normal">{dayLabel.format(new Date(`${date}T12:00:00`))}</span></th>)}</tr></thead>
                <tbody>{people.map((person) => <tr key={person.employee_id}>
                    <th scope="row" className="break-words">{person.name}</th>
                    {dates.map((date) => {
                        const cell = cells.get(`${person.employee_id}:${date}`);
                        if (!cell) return <td key={date}>—</td>;
                        return <td key={date} className={cell.status === 'skipped' ? 'bg-destructive/10' : ''}>
                            <strong className="block">{shiftLabel(cell.status === 'skipped' ? cell.current : cell.value)}</strong>
                            <span className="block text-xs text-muted-foreground">{cellStatus[cell.status]}
                                {cell.status === 'replace' ? ` · Was ${shiftLabel(cell.current)}` : ''}
                            </span>
                            {cell.reasons.map((reason) => <span key={reason} className="mt-1 block text-xs">{reason}</span>)}
                        </td>;
                    })}
                </tr>)}</tbody>
            </table>
        </div>)}
    </>;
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
    plan,
    previewError,
    previewSettings,
}: Props) {
    const [settingsChanged, setSettingsChanged] = useState(false);
    const [applying, setApplying] = useState(false);
    const { errors } = usePage().props;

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
                <FlashMessage />
                <FormErrors errors={errors} />
                {previewError && <p role="alert" className="hr-alert hr-alert-danger">{previewError}</p>}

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
                                    <span>{translate("Department")}</span>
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
                                        <option value="" disabled={departments.length === 1 && departmentId !== ''}>
                                            {translate("Select department")}</option>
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
                                <span>{translate("Position")}</span>
                                <select
                                    name="position_id"
                                    defaultValue={positionId}
                                    disabled={positions.length === 0}
                                    onChange={(event) => event.currentTarget.form?.requestSubmit()}
                                    className="block min-w-48 rounded border bg-background p-2"
                                >
                                    <option value="" disabled={positions.length === 1 && positionId !== ''}>{!departmentId ? translate("Select department first") : positions.length ? translate("Select position") : translate("No positions available")}</option>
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
                        </form>
                        <div className="ui-table-scroll mt-4 overflow-x-auto">
                            <table className="ui-table w-full min-w-[420px] text-left text-sm">
                                <thead>
                                    <tr className="border-b">
                                        <th className="p-2">#</th>
                                        <th className="p-2">{translate("Employee")}</th>
                                        <th className="p-2">{translate("Rest day")}</th>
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
                                                {departmentId === '' ? 'Choose a department to see its positions.'
                                                    : positions.length === 0 ? 'This department has no positions with active employees.'
                                                        : 'Choose a position to see its active employees.'}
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
                            method="get"
                            action={base}
                            className="space-y-5"
                            onChange={() => setSettingsChanged(true)}
                        >
                            <input type="hidden" name="preview" value="1" />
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
                                    <span>{translate("Start date")}</span>
                                    <Input
                                        type="date"
                                        name="start_date"
                                        min={minDate}
                                        required
                                        defaultValue={previewSettings?.startDate ?? minDate}
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>{translate("Duration")}</span>
                                    <select
                                        name="duration_days"
                                        defaultValue={previewSettings?.durationDays ?? durationDays}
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
                                            defaultChecked={previewSettings?.shiftIds.includes(shift.shift_id) ?? true}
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
                                    defaultChecked={previewSettings?.replace ?? false}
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
                                Generate preview
                            </Button>
                        </form>
                    </CardContent>
                </Card>
                {plan && previewSettings && (
                    <Card>
                        <CardHeader><CardTitle>Proposed schedule</CardTitle></CardHeader>
                        <CardContent className="space-y-4">
                            {settingsChanged && <p role="status" className="hr-alert hr-alert-warning">Generate a new preview to use your updated settings.</p>}
                            {plan.publishedWeeks.length > 0 && <p className="hr-alert hr-alert-warning">
                                Changes in already published weeks notify the affected employees. Draft weeks still need to be published.
                            </p>}
                            <BalancePreview plan={plan} people={people} />
                            <form method="post" action={base} onSubmit={() => setApplying(true)}>
                                <input type="hidden" name="_token" value={csrfToken} />
                                <input type="hidden" name="department_id" value={departmentId} />
                                <input type="hidden" name="position_id" value={positionId} />
                                <input type="hidden" name="start_date" value={previewSettings.startDate} />
                                <input type="hidden" name="duration_days" value={previewSettings.durationDays} />
                                <input type="hidden" name="replace_existing" value={previewSettings.replace ? '1' : '0'} />
                                <input type="hidden" name="reviewed" value={plan.fingerprint} />
                                {previewSettings.shiftIds.map((id) => <input key={id} type="hidden" name="shift_ids[]" value={id} />)}
                                <Button type="submit" disabled={applying || settingsChanged || plan.changes === 0}>Apply schedule</Button>
                            </form>
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}

ShiftAutoBalance.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
