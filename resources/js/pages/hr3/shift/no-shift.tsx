import { PageTitle } from '@/components/shell/page-title';
import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

const base = '/hr3/shift/no-shift';

type Person = {
    employee_id: string;
    first_name: string;
    last_name: string;
    employee_code: string | null;
    department_name: string | null;
    position_title: string | null;
    missing: string[];
};
type EmployeeOption = { employee_id: string; full_name: string; department_name: string | null };
type Props = {
    allDepartments: boolean;
    byDate: Record<string, Person[]>;
    dates: string[];
    department: string;
    departmentCount: number;
    departments: Record<string, string>;
    employee: string;
    employeeOptions: EmployeeOption[];
    end: string;
    error: string;
    missingDays: number;
    people: Person[];
    start: string;
};

function dateLabel(date: string, options: Intl.DateTimeFormatOptions = { month: 'short', day: 'numeric' }): string {
    return new Intl.DateTimeFormat('en', options).format(new Date(`${date}T12:00:00`));
}

export default function NoShift(props: Props) {
    const {
        allDepartments, byDate, dates, department, departmentCount, departments, employee, employeeOptions,
        end, error, missingDays, people, start,
    } = props;

    return <><Head title="Employees without a schedule" /><div className="space-y-6">
        <header><PageTitle title="Employees without a schedule" fallback /><p className="text-sm text-muted-foreground">{dateLabel(start, { month: 'long', day: 'numeric', year: 'numeric' })} – {dateLabel(end, { month: 'long', day: 'numeric', year: 'numeric' })}</p></header>

        <Card><CardContent className="pt-6">
            <form method="get" action={base} className="flex flex-wrap items-end gap-3">
                <label className="space-y-1 text-sm"><span>From</span><Input type="date" name="start_date" required defaultValue={start} /></label>
                <label className="space-y-1 text-sm"><span>To</span><Input type="date" name="end_date" required defaultValue={end} /></label>
                {allDepartments && <label className="space-y-1 text-sm"><span>Department</span><select name="department_id" defaultValue={department} className="block rounded border bg-background p-2">
                    <option value="">All departments</option>{Object.entries(departments).map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                </select></label>}
                <label className="space-y-1 text-sm"><span>Employee</span><select name="employee_id" defaultValue={employee} className="block min-w-56 rounded border bg-background p-2">
                    <option value="">All employees</option>{employeeOptions.map((option) => <option key={option.employee_id} value={option.employee_id}>
                        {option.full_name} · {option.department_name ?? 'No department'}
                    </option>)}
                </select></label>
                <div className="flex gap-2"><Button type="submit">Show</Button><Button asChild variant="outline"><Link href={base}>This week</Link></Button></div>
            </form>
        </CardContent></Card>

        {error ? <p role="alert" className="rounded border border-destructive p-3 text-sm text-destructive">{error}</p> : <>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {[['Employees without a shift', people.length], ['Days missing', missingDays], ['Departments', departmentCount], ['Dates checked', dates.length]].map(([label, count]) =>
                    <Card key={String(label)}><CardHeader><CardTitle>{label}</CardTitle></CardHeader><CardContent className="text-2xl font-semibold">{count}</CardContent></Card>)}
            </div>
            <div className="hr-split">
                <Card><CardHeader><CardTitle>By employee <Link className="float-right text-sm font-normal underline" href="/hr3/shift/assign-shift">Assign shifts</Link></CardTitle></CardHeader>
                    <CardContent><div className="ui-table-scroll overflow-x-auto"><table className="ui-table w-full min-w-[680px] text-left text-sm">
                        <thead><tr className="border-b">{['Employee', 'Department', 'Position', 'Days', 'Dates without a schedule'].map((heading) => <th key={heading} className="p-2">{heading}</th>)}</tr></thead>
                        <tbody>{people.map((person) => <tr key={person.employee_id} className="border-b">
                            <td className="p-2"><strong>{person.first_name} {person.last_name}</strong>{person.employee_code && <small className="block text-muted-foreground">{person.employee_code}</small>}</td>
                            <td className="p-2">{person.department_name ?? 'Unassigned'}</td>
                            <td className="p-2">{person.position_title ?? '—'}</td>
                            <td className="p-2">{person.missing.length}</td>
                            <td className="p-2">{person.missing.map((date) => dateLabel(date)).join(', ')}</td>
                        </tr>)}</tbody>
                    </table>{people.length === 0 && <p className="py-5 text-sm text-muted-foreground">Everyone has a shift or a rest day on these dates.</p>}</div></CardContent>
                </Card>
                <Card><CardHeader><CardTitle>By date</CardTitle></CardHeader><CardContent><div className="ui-table-scroll overflow-x-auto"><table className="ui-table w-full text-left text-sm">
                    <thead><tr className="border-b"><th className="p-2">Date and who</th><th className="p-2 text-right">Employees</th></tr></thead>
                    <tbody>{Object.entries(byDate).map(([date, peopleForDate]) => <tr key={date} className="border-b">
                        <td className="p-2"><strong>{dateLabel(date, { weekday: 'long', month: 'short', day: 'numeric', year: 'numeric' })}</strong><small className="block">{peopleForDate.map((person) => `${person.first_name} ${person.last_name}`).join(', ')}</small></td>
                        <td className="p-2 text-right">{peopleForDate.length}</td>
                    </tr>)}</tbody>
                </table>{Object.keys(byDate).length === 0 && <p className="py-5 text-sm text-muted-foreground">No missing days.</p>}</div></CardContent></Card>
            </div>
        </>}
    </div></>;
}

NoShift.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
