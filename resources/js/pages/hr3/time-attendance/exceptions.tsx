import { PageTitle } from '@/components/shell/page-title';
import AppLayout from '@/layouts/app-layout';
import type { ReactNode } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { FormEvent } from 'react';

type ExceptionRow = {
    exception_id: string;
    employee_id: string;
    work_date: string;
    type: string;
    severity: string;
    owner: string;
    summary: string;
    status: string;
    resolution: string | null;
    resolution_note: string | null;
    employee_note: string | null;
    resolved_by_name: string | null;
    resolved_at: string | null;
    department_id: string;
    department_name: string | null;
    employee_code: string;
    attendance_id: string | null;
    name: string;
};

type Props = {
    exceptions: ExceptionRow[];
    filters: Record<string, string>;
    scope: 'all' | 'department' | 'own';
    currentEmployeeId: string;
    canDecide: boolean;
    canEnterForOthers: boolean;
    actionableIds: string[];
    actionableCount: number;
    ownCount: number;
    seriousCount: number;
    closedCount: number;
    departments: Record<string, string>;
    leaveTypes: Record<string, string>;
    types: Record<string, [string, string]>;
    resolutions: Record<string, Record<string, string>>;
};

const page = '/hr3/time-attendance/exceptions';
const correctionTypes = ['missing_clock_out', 'early_out', 'absent'];
const owners: Record<string, string> = { employee: 'the employee', manager: 'the manager', hr: 'HR' };

function post(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data: Record<string, string> = {};
    const submitter = event.nativeEvent instanceof SubmitEvent ? event.nativeEvent.submitter : null;
    new FormData(event.currentTarget, submitter).forEach((value, key) => {
        if (typeof value === 'string') data[key] = value;
    });
    router.post(page + window.location.search, data, { preserveScroll: true });
}

export default function Exceptions(props: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string } }>().props.flash;
    const openRows = props.exceptions.filter((item) => ['Open', 'Explained'].includes(item.status));
    const actionable = new Set(props.actionableIds);

    return (
        <>
            <Head title="Attendance Exceptions" />
            <div className="space-y-6">
                <header>
                    <PageTitle title="Attendance Exceptions" fallback />
                    <p className="mt-1 text-sm text-muted-foreground">
                        {props.scope === 'own' ? 'Differences between your attendance and schedule.' : 'Attendance problems for employees in your scope.'}
                    </p>
                </header>
                {(flash?.success || flash?.danger) && <p className="rounded border p-3 text-sm" role={flash.danger ? 'alert' : 'status'}>{flash.danger || flash.success}</p>}

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        ['Open', openRows.length],
                        ['Waiting for you', props.actionableCount + props.ownCount],
                        ['Serious', props.seriousCount],
                        ['Closed in view', props.closedCount],
                    ].map(([label, count]) => <article key={String(label)} className="rounded-lg border p-4">
                        <p className="text-sm text-muted-foreground">{label}</p><p className="mt-2 text-2xl font-semibold">{count}</p>
                    </article>)}
                </section>

                <section className="space-y-4 rounded-lg border p-5">
                    <form method="get" action={page} className="flex flex-wrap items-end gap-3">
                        <label className="space-y-1 text-sm"><span className="block">Show</span><select className="rounded-md border px-3 py-2" name="status" defaultValue={props.filters.status}>
                            <option value="open">Open and explained</option><option value="closed">Resolved and dismissed</option><option value="all">Everything</option>
                        </select></label>
                        <label className="space-y-1 text-sm"><span className="block">Type</span><select className="rounded-md border px-3 py-2" name="type" defaultValue={props.filters.type}>
                            <option value="">All types</option>{Object.entries(props.types).map(([type, [label]]) => <option key={type} value={type}>{label}</option>)}
                        </select></label>
                        <label className="space-y-1 text-sm"><span className="block">From</span><input className="rounded-md border px-3 py-2" type="date" name="from" defaultValue={props.filters.from} /></label>
                        <label className="space-y-1 text-sm"><span className="block">To</span><input className="rounded-md border px-3 py-2" type="date" name="to" defaultValue={props.filters.to} /></label>
                        {Object.keys(props.departments).length > 0 && <label className="space-y-1 text-sm"><span className="block">Department</span><select className="rounded-md border px-3 py-2" name="department" defaultValue={props.filters.department}>
                            <option value="">All departments</option>{Object.entries(props.departments).map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                        </select></label>}
                        {props.scope !== 'own' && <label className="space-y-1 text-sm"><span className="block">Employee</span><input className="rounded-md border px-3 py-2" type="search" name="q" defaultValue={props.filters.q} placeholder="Name or code" /></label>}
                        <button className="rounded-md border px-4 py-2">Filter</button>
                    </form>
                    {props.canDecide && <form onSubmit={post} className="flex flex-wrap items-center gap-3 border-t pt-4">
                        <input type="hidden" name="action" value="recheck" />
                        <input type="hidden" name="from" value={props.filters.from} />
                        <input type="hidden" name="to" value={props.filters.to} />
                        <button className="rounded-md border px-4 py-2">Check again for these dates</button>
                        <small className="text-muted-foreground">Finds absences and schedule differences and closes resolved items.</small>
                    </form>}
                </section>

                <section className="space-y-4 rounded-lg border p-5">
                    <h2 className="text-lg font-medium">{props.scope === 'own' ? 'My attendance exceptions' : 'Attendance exceptions'} <span className="text-sm text-muted-foreground">({props.exceptions.length} shown)</span></h2>
                    {props.scope === 'own' && <p className="text-sm text-muted-foreground">Fix a missing clock-out, file overtime or official business, or explain what happened. Your manager decides your explanation.</p>}
                    {props.exceptions.length === 0 ? <p className="py-6 text-center text-sm text-muted-foreground">No exceptions found for these dates.</p> : props.exceptions.map((item) => {
                        const isMine = item.employee_id === props.currentEmployeeId;
                        const isOpen = ['Open', 'Explained'].includes(item.status);
                        const title = props.types[item.type]?.[0] || item.type;
                        const fixHref = `${'/hr3/time-attendance/corrections'}?${new URLSearchParams({
                            ...(props.canEnterForOthers && !isMine ? { employee_id: item.employee_id } : {}),
                            date: item.work_date, exception: item.exception_id,
                        }).toString()}#correctionForm`;
                        return <article key={item.exception_id} className="space-y-3 border-t py-4">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p className="font-medium">{item.name} · {item.work_date} · {title}</p>
                                    <p className="text-sm">{item.summary}</p>
                                    <p className="text-xs text-muted-foreground">{item.employee_code}{item.department_name ? ` · ${item.department_name}` : ''} · {item.severity} · {item.status}{isOpen ? ` · With ${owners[item.owner] || item.owner}` : ''}</p>
                                    {item.employee_note && <p className="mt-1 text-sm"><strong>Employee:</strong> {item.employee_note}</p>}
                                    {!isOpen && <p className="mt-1 text-xs text-muted-foreground">{item.resolution}{item.resolution_note ? `: ${item.resolution_note}` : ''} · {item.resolved_by_name || 'the system'}{item.resolved_at ? `, ${item.resolved_at}` : ''}</p>}
                                </div>
                                {item.type === 'weak_face_match' && item.attendance_id && props.canDecide && !isMine && <span className="text-xs text-muted-foreground">Review clock-in/out photos in Attendance.</span>}
                            </div>
                            {isOpen && isMine && item.status === 'Open' && <>
                                <div className="flex flex-wrap gap-2">
                                    {correctionTypes.includes(item.type) && <a className="rounded border px-3 py-2 text-sm" href={fixHref}>Fix attendance</a>}
                                    {item.type === 'unapproved_overtime' && <a className="rounded border px-3 py-2 text-sm" href={`/hr3/overtime/requests?work_date=${item.work_date}`}>File overtime</a>}
                                    {item.type === 'early_out' && <a className="rounded border px-3 py-2 text-sm" href={`/hr3/overtime/official-business?work_date=${item.work_date}`}>File official business</a>}
                                </div>
                                <form onSubmit={post} className="flex flex-wrap gap-2">
                                    <input type="hidden" name="action" value="explain" /><input type="hidden" name="exception_id" value={item.exception_id} />
                                    <input className="min-w-60 flex-1 rounded-md border px-3 py-2 text-sm" name="note" maxLength={500} required placeholder="What happened?" />
                                    <button className="rounded border px-3 py-2 text-sm">Explain</button>
                                </form>
                            </>}
                            {isOpen && actionable.has(item.exception_id) && <>
                                {props.canEnterForOthers && correctionTypes.includes(item.type) && <a className="rounded border px-3 py-2 text-sm" href={fixHref}>Enter corrected times</a>}
                                <details>
                                    <summary className="cursor-pointer text-sm font-medium">Decide</summary>
                                    <form onSubmit={post} className="mt-3 space-y-3">
                                        <input type="hidden" name="action" value="resolve" /><input type="hidden" name="exception_id" value={item.exception_id} />
                                        {item.type === 'absent' && <label className="block space-y-1 text-sm"><span>Leave type</span><select className="block w-full rounded-md border px-3 py-2" name="leave_type_id" defaultValue="">
                                            <option value="">Choose…</option>{Object.entries(props.leaveTypes).map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                                        </select></label>}
                                        <input className="w-full rounded-md border px-3 py-2 text-sm" name="note" maxLength={500} placeholder="Note (required to excuse or dismiss)" />
                                        <div className="flex flex-wrap gap-2">{Object.entries(props.resolutions[item.type] || {}).map(([resolution, label]) => <button key={resolution} className="rounded border px-3 py-2 text-sm" name="resolution" value={resolution}>{label}</button>)}</div>
                                    </form>
                                </details>
                            </>}
                            {isOpen && !isMine && !actionable.has(item.exception_id) && <p className="text-xs text-muted-foreground">Waiting for {item.status === 'Open' && item.owner === 'employee' ? 'the employee' : owners[item.owner] || item.owner}.</p>}
                        </article>;
                    })}
                </section>
            </div>
        </>
    );
}

Exceptions.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
