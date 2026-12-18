import { t as translate } from '@/lib/i18n';
import { EmployeePicker } from '@/components/erp/employee-picker';
import { DataTable } from '@/components/erp';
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

    return <><Head title={translate("Employees without a schedule")} /><div className="space-y-6">
        <header><PageTitle title={translate("Employees without a schedule")} fallback /><p className="text-sm text-muted-foreground">{dateLabel(start, { month: 'long', day: 'numeric', year: 'numeric' })} – {dateLabel(end, { month: 'long', day: 'numeric', year: 'numeric' })}</p></header>

        <Card><CardContent className="pt-6">
            <form method="get" action={base} className="flex flex-wrap items-end gap-3">
                <label className="space-y-1 text-sm"><span>{translate("From")}</span><Input type="date" name="start_date" required defaultValue={start} /></label>
                <label className="space-y-1 text-sm"><span>{translate("To")}</span><Input type="date" name="end_date" required defaultValue={end} /></label>
                {allDepartments && <label className="space-y-1 text-sm"><span>{translate("Department")}</span><select name="department_id" defaultValue={department} className="block rounded border bg-background p-2">
                    <option value="">{translate("All departments")}</option>{Object.entries(departments).map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                </select></label>}
                <label className="space-y-1 text-sm"><span>{translate("Employee")}</span><EmployeePicker name="employee_id" defaultValue={employee} placeholder={translate("All employees")} options={employeeOptions.map((option) => ({ value: String(option.employee_id), label: `${option.full_name} · ${option.department_name ?? 'No department'}` }))} /></label>
                <div className="flex gap-2"><Button type="submit">{translate("Show")}</Button><Button asChild variant="outline"><Link href={base}>{translate("This week")}</Link></Button></div>
            </form>
        </CardContent></Card>

        {error ? <p role="alert" className="rounded border border-destructive p-3 text-sm text-destructive">{error}</p> : <>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {[['Employees without a shift', people.length], ['Days missing', missingDays], ['Departments', departmentCount], ['Dates checked', dates.length]].map(([label, count]) =>
                    <Card key={String(label)}><CardHeader><CardTitle>{label}</CardTitle></CardHeader><CardContent className="text-2xl font-semibold">{count}</CardContent></Card>)}
            </div>
            <div className="hr-split">
                <Card><CardHeader><CardTitle>{translate("By employee")} <Link className="float-right text-sm font-normal underline" href="/hr3/shift/assign-shift">{translate("Assign shifts")}</Link></CardTitle></CardHeader>
                    <CardContent><div className="ui-table-scroll overflow-x-auto"><DataTable label={translate("Records")} rows={people} rowKey={(person) => String(person.employee_id)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Employee"), cell: (person) => <><strong>{person.first_name} {person.last_name}</strong>{person.employee_code && <small className="block text-muted-foreground">{person.employee_code}</small>}</> },
    { label: translate("Department"), cell: (person) => person.department_name ?? 'Unassigned' },
    { label: translate("Position"), cell: (person) => person.position_title ?? '—' },
    { label: translate("Days"), cell: (person) => person.missing.length },
    { label: translate("Dates without a schedule"), cell: (person) => person.missing.map((date) => dateLabel(date)).join(', ') },
]} />{people.length === 0 && <p className="py-5 text-sm text-muted-foreground">{translate("Everyone has a shift or a rest day on these dates.")}</p>}</div></CardContent>
                </Card>
                <Card><CardHeader><CardTitle>{translate("By date")}</CardTitle></CardHeader><CardContent><div className="ui-table-scroll overflow-x-auto"><table className="ui-table w-full text-left text-sm">
                    <thead><tr className="border-b"><th className="p-2">{translate("Date and who")}</th><th className="p-2 text-right">{translate("Employees")}</th></tr></thead>
                    <tbody>{Object.entries(byDate).map(([date, peopleForDate]) => <tr key={date} className="border-b">
                        <td className="p-2"><strong>{dateLabel(date, { weekday: 'long', month: 'short', day: 'numeric', year: 'numeric' })}</strong><small className="block">{peopleForDate.map((person) => `${person.first_name} ${person.last_name}`).join(', ')}</small></td>
                        <td className="p-2 text-right">{peopleForDate.length}</td>
                    </tr>)}</tbody>
                </table>{Object.keys(byDate).length === 0 && <p className="py-5 text-sm text-muted-foreground">{translate("No missing days.")}</p>}</div></CardContent></Card>
            </div>
        </>}
    </div></>;
}

NoShift.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
