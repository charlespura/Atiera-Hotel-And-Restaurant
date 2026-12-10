import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Person = {
    employee_id: string; name: string; hire_date: string | null; department_name: string | null;
    total: number | string; done: number | string; overdue: number | string;
};
type Employee = {
    employee_id: string; employee_code: string; full_name: string; hire_date: string | null;
    department_name: string | null; position_title: string | null;
};
type Task = {
    task_id: string; title: string; owner_area: string; action_url: string | null; due_date: string | null;
    completed_at: string | null; completed_by_name: string | null;
};
type Props = {
    people: Person[]; employee: Employee | null; tasks: Task[]; showAll: boolean;
    canComplete: boolean; canAdd: boolean; canManageTemplates: boolean; areas: string[];
};

const base = '/hr1/onboarding/tasks';
const dayFormat = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium' });
const dateTimeFormat = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium', timeStyle: 'short' });

function dateLabel(value: string | null, withTime = false) {
    if (!value || value.startsWith('0000')) return '?';
    const localValue = value.length === 10 ? value + 'T00:00:00' : value.replace(' ', 'T');
    const date = new Date(localValue + (value.includes('+') || value.endsWith('Z') ? '' : '+08:00'));
    return (withTime ? dateTimeFormat : dayFormat).format(date);
}

function queryFor(employeeId: string | null, showAll: boolean) {
    const query = new URLSearchParams();
    if (employeeId) query.set('employee', employeeId);
    if (showAll) query.set('all', '1');
    const value = query.toString();
    return value ? base + '?' + value : base;
}

function TaskAction({ task, employeeId }: { task: Task; employeeId: string }) {
    const form = useForm({
        employee_id: employeeId,
        task_id: task.task_id,
        action: task.completed_at ? 'reopen' : 'complete',
    });

    return <form onSubmit={(event) => {
        event.preventDefault();
        form.post(base + '/actions', { preserveScroll: true });
    }}>
        <Button size="sm" variant={task.completed_at ? 'outline' : 'default'} disabled={form.processing}>
            {task.completed_at ? 'Reopen' : 'Mark done'}
        </Button>
    </form>;
}

export default function Tasks(props: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string; warning?: string; info?: string } }>().props.flash;
    const addForm = useForm({
        employee_id: props.employee?.employee_id ?? '',
        action: 'add',
        title: '',
        owner_area: 'Department',
        due_date: '',
    });
    const done = props.tasks.filter((task) => task.completed_at).length;

    return <>
        <Head title="Onboarding tasks" />
        <main className="mx-auto w-full max-w-7xl space-y-4 p-4 md:p-6">
            <header className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p className="text-sm text-muted-foreground">HR1 / Onboarding</p>
                    <h1 className="text-2xl font-semibold">Onboarding tasks</h1>
                    <p className="mt-1 text-sm text-muted-foreground">Track each new hire?s checklist and complete or add tasks.</p>
                </div>
                {props.canManageTemplates && <Link className="text-sm underline underline-offset-4" href="/hr1/onboarding/templates">Manage templates</Link>}
            </header>
            {(flash?.success || flash?.info) && <div role="status" className="rounded-md border p-3 text-sm">{flash.success ?? flash.info}</div>}
            {(flash?.danger || flash?.warning) && <div role="alert" className="rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm">{flash.danger ?? flash.warning}</div>}

            <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1.6fr)_minmax(300px,0.8fr)]">
                <Card>
                    <CardHeader>
                        <CardTitle>{props.employee ? props.employee.full_name : 'Onboarding'}</CardTitle>
                        {props.employee && <p className="text-sm text-muted-foreground">
                            {props.employee.employee_code} ? {props.employee.position_title ?? 'Position'} ? {props.employee.department_name ?? 'No department'} ? hired {dateLabel(props.employee.hire_date)}
                        </p>}
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {props.employee ? <>
                            <p className="text-sm text-muted-foreground">{done} of {props.tasks.length} tasks complete</p>
                            <div className="h-2 overflow-hidden rounded-full bg-muted">
                                <div className="h-full bg-primary" style={{ width: (props.tasks.length ? Math.round(done / props.tasks.length * 100) : 0) + '%' }} />
                            </div>
                            {props.tasks.length === 0
                                ? <p className="py-5 text-sm text-muted-foreground">No onboarding tasks for this employee.</p>
                                : <div className="overflow-x-auto">
                                    <table className="w-full min-w-[720px] text-left text-sm">
                                        <thead><tr className="border-b text-muted-foreground">
                                            <th className="p-2 font-medium">Task</th><th className="p-2 font-medium">Owner</th>
                                            <th className="p-2 font-medium">Due</th><th className="p-2 font-medium">Status</th>
                                            {props.canComplete && <th className="p-2 font-medium" />}
                                        </tr></thead>
                                        <tbody>{props.tasks.map((task) => {
                                            const today = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });
                                            const overdue = !task.completed_at && task.due_date && task.due_date < today;
                                            const actionUrl = task.action_url
                                                ? task.action_url + (task.action_url.includes('governmentIds') ? '?employee=' + encodeURIComponent(props.employee!.employee_id) : '')
                                                : null;
                                            return <tr key={task.task_id} className="border-b align-top last:border-0">
                                                <td className="p-2">
                                                    {task.title}
                                                    {actionUrl && !task.completed_at && <Link className="mt-1 block text-xs underline underline-offset-4" href={actionUrl}>Open related page</Link>}
                                                </td>
                                                <td className="p-2">{task.owner_area}</td>
                                                <td className="p-2">{dateLabel(task.due_date)}</td>
                                                <td className="p-2">
                                                    {task.completed_at
                                                        ? <><Badge variant="secondary">Done</Badge><span className="mt-1 block text-xs text-muted-foreground">{task.completed_by_name ?? 'Staff'} ? {dateLabel(task.completed_at, true)}</span></>
                                                        : <Badge variant={overdue ? 'destructive' : 'outline'}>{overdue ? 'Overdue' : 'Pending'}</Badge>}
                                                </td>
                                                {props.canComplete && <td className="p-2"><TaskAction task={task} employeeId={props.employee!.employee_id} /></td>}
                                            </tr>;
                                        })}</tbody>
                                    </table>
                                </div>}

                            {props.canAdd && <form className="grid gap-3 border-t pt-4 md:grid-cols-4" onSubmit={(event) => {
                                event.preventDefault();
                                addForm.post(base + '/actions', { preserveScroll: true, onSuccess: () => addForm.reset('title', 'due_date') });
                            }}>
                                <label className="space-y-1 text-sm md:col-span-2">
                                    <span>Task</span>
                                    <Input required maxLength={200} value={addForm.data.title} onChange={(event) => addForm.setData('title', event.target.value)} />
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>Owner</span>
                                    <select className="w-full rounded-md border bg-background px-3 py-2" value={addForm.data.owner_area} onChange={(event) => addForm.setData('owner_area', event.target.value)}>
                                        {props.areas.map((area) => <option key={area} value={area}>{area}</option>)}
                                    </select>
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>Due date</span>
                                    <Input type="date" value={addForm.data.due_date} onChange={(event) => addForm.setData('due_date', event.target.value)} />
                                </label>
                                <div className="md:col-span-4"><Button disabled={addForm.processing}>Add task</Button></div>
                            </form>}
                        </> : <p className="py-5 text-sm text-muted-foreground">Choose a new hire on the right to see and complete their tasks.</p>}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex-row items-center justify-between gap-2">
                        <CardTitle>New hires</CardTitle>
                        <Link className="text-sm underline underline-offset-4" href={queryFor(props.employee?.employee_id ?? null, !props.showAll)}>
                            {props.showAll ? 'Open only' : 'Show all'}
                        </Link>
                    </CardHeader>
                    <CardContent className="space-y-2">
                        {props.people.map((person) => <Link key={person.employee_id}
                            className={'block rounded-lg border p-3 hover:bg-muted ' + (props.employee?.employee_id === person.employee_id ? 'border-primary' : '')}
                            href={queryFor(person.employee_id, props.showAll)}>
                            <strong className="block">{person.name}</strong>
                            <span className="block text-xs text-muted-foreground">{person.department_name ?? 'No department'} ? hired {dateLabel(person.hire_date)}</span>
                            <span className="block text-xs text-muted-foreground">
                                {Number(person.done)} / {Number(person.total)} done{Number(person.overdue) > 0 ? ' ? ' + Number(person.overdue) + ' overdue' : ''}
                            </span>
                        </Link>)}
                        {props.people.length === 0 && <p className="text-sm text-muted-foreground">No one is onboarding right now.</p>}
                    </CardContent>
                </Card>
            </div>
        </main>
    </>;
}

Tasks.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
