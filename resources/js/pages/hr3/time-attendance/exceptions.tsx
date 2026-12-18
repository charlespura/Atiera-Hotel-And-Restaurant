import { t as translate } from '@/lib/i18n';
import { FlashMessage } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import AppLayout from '@/layouts/app-layout';
import type { ReactNode } from 'react';
import { Head, router } from '@inertiajs/react';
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
    const openRows = props.exceptions.filter((item) => ['Open', 'Explained'].includes(item.status));
    const actionable = new Set(props.actionableIds);

    return (
        <>
            <Head title={translate("Attendance Exceptions")} />
            <div className="space-y-6">
                <header>
                    <PageTitle title={translate("Attendance Exceptions")} fallback />
                    <p className="mt-1 text-sm text-muted-foreground">
                        {props.scope === 'own' ? translate("Differences between your attendance and schedule.") : translate("Attendance problems for employees in your scope.")}
                    </p>
                </header>
                <FlashMessage />

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        ['Open', openRows.length],
                        ['Waiting for you', props.actionableCount + props.ownCount],
                        ['Serious', props.seriousCount],
                        ['Closed in view', props.closedCount],
                    ].map(([label, count]) => <article key={String(label)} className="hr-stat">
                        <p className="text-sm text-muted-foreground">{label}</p><p className="mt-2 text-2xl font-semibold">{count}</p>
                    </article>)}
                </section>

                <section className="hr-card space-y-4">
                    <form method="get" action={page} className="flex flex-wrap items-end gap-3">
                        <label className="space-y-1 text-sm"><span className="block">{translate("Show")}</span><select className="hr-input" name="status" defaultValue={props.filters.status}>
                            <option value="open">{translate("Open and explained")}</option><option value="closed">{translate("Resolved and dismissed")}</option><option value="all">{translate("Everything")}</option>
                        </select></label>
                        <label className="space-y-1 text-sm"><span className="block">{translate("Type")}</span><select className="hr-input" name="type" defaultValue={props.filters.type}>
                            <option value="">{translate("All types")}</option>{Object.entries(props.types).map(([type, [label]]) => <option key={type} value={type}>{label}</option>)}
                        </select></label>
                        <label className="space-y-1 text-sm"><span className="block">{translate("From")}</span><input className="hr-input" type="date" name="from" defaultValue={props.filters.from} /></label>
                        <label className="space-y-1 text-sm"><span className="block">{translate("To")}</span><input className="hr-input" type="date" name="to" defaultValue={props.filters.to} /></label>
                        {Object.keys(props.departments).length > 0 && <label className="space-y-1 text-sm"><span className="block">{translate("Department")}</span><select className="hr-input" name="department" defaultValue={props.filters.department}>
                            <option value="">{translate("All departments")}</option>{Object.entries(props.departments).map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                        </select></label>}
                        {props.scope !== 'own' && <label className="space-y-1 text-sm"><span className="block">{translate("Employee")}</span><input className="hr-input" type="search" name="q" defaultValue={props.filters.q} placeholder={translate("Name or code")} /></label>}
                        <button className="ui-button ui-button-secondary">{translate("Filter")}</button>
                    </form>
                    {props.canDecide && <form onSubmit={post} className="flex flex-wrap items-center gap-3 border-t pt-4">
                        <input type="hidden" name="action" value="recheck" />
                        <input type="hidden" name="from" value={props.filters.from} />
                        <input type="hidden" name="to" value={props.filters.to} />
                        <button className="ui-button ui-button-secondary">{translate("Check again for these dates")}</button>
                        <small className="text-muted-foreground">{translate("Finds absences and schedule differences and closes resolved items.")}</small>
                    </form>}
                </section>

                <section className="hr-card space-y-4">
                    <h2 className="text-lg font-medium">{props.scope === 'own' ? translate("My attendance exceptions") : translate("Attendance exceptions")} <span className="text-sm text-muted-foreground">({props.exceptions.length}  {translate("shown)")}</span></h2>
                    {props.scope === 'own' && <p className="text-sm text-muted-foreground">{translate("Fix a missing clock-out, file overtime or official business, or explain what happened. Your manager decides your explanation.")}</p>}
                    {props.exceptions.length === 0 ? <p className="py-6 text-center text-sm text-muted-foreground">{translate("No exceptions found for these dates.")}</p> : props.exceptions.map((item) => {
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
                                    <p className="font-medium">{item.name}  {translate("·")} {item.work_date}  {translate("·")} {title}</p>
                                    <p className="text-sm">{item.summary}</p>
                                    <p className="text-xs text-muted-foreground">{item.employee_code}{item.department_name ? ` · ${item.department_name}` : ''}  {translate("·")} {item.severity}  {translate("·")} {item.status}{isOpen ? translate(" · With :value1", { value1: owners[item.owner] || item.owner }) : ''}</p>
                                    {item.employee_note && <p className="mt-1 text-sm"><strong>{translate("Employee:")}</strong> {item.employee_note}</p>}
                                    {!isOpen && <p className="mt-1 text-xs text-muted-foreground">{item.resolution}{item.resolution_note ? `: ${item.resolution_note}` : ''}  {translate("·")} {item.resolved_by_name || translate("the system")}{item.resolved_at ? `, ${item.resolved_at}` : ''}</p>}
                                </div>
                                {item.type === 'weak_face_match' && item.attendance_id && props.canDecide && !isMine && <span className="text-xs text-muted-foreground">{translate("Review clock-in/out photos in Attendance.")}</span>}
                            </div>
                            {isOpen && isMine && item.status === 'Open' && <>
                                <div className="flex flex-wrap gap-2">
                                    {correctionTypes.includes(item.type) && <a className="rounded border px-3 py-2 text-sm" href={fixHref}>{translate("Fix attendance")}</a>}
                                    {item.type === 'unapproved_overtime' && <a className="rounded border px-3 py-2 text-sm" href={`/hr3/overtime/requests?work_date=${item.work_date}`}>{translate("File overtime")}</a>}
                                    {item.type === 'early_out' && <a className="rounded border px-3 py-2 text-sm" href={`/hr3/overtime/official-business?work_date=${item.work_date}`}>{translate("File official business")}</a>}
                                </div>
                                <form onSubmit={post} className="flex flex-wrap gap-2">
                                    <input type="hidden" name="action" value="explain" /><input type="hidden" name="exception_id" value={item.exception_id} />
                                    <input className="hr-input min-w-60 flex-1" name="note" maxLength={500} required placeholder={translate("What happened?")} />
                                    <button className="rounded border px-3 py-2 text-sm">{translate("Explain")}</button>
                                </form>
                            </>}
                            {isOpen && actionable.has(item.exception_id) && <>
                                {props.canEnterForOthers && correctionTypes.includes(item.type) && <a className="rounded border px-3 py-2 text-sm" href={fixHref}>{translate("Enter corrected times")}</a>}
                                <details>
                                    <summary className="cursor-pointer text-sm font-medium">{translate("Decide")}</summary>
                                    <form onSubmit={post} className="mt-3 space-y-3">
                                        <input type="hidden" name="action" value="resolve" /><input type="hidden" name="exception_id" value={item.exception_id} />
                                        {item.type === 'absent' && <label className="block space-y-1 text-sm"><span>{translate("Leave type")}</span><select className="hr-input block w-full" name="leave_type_id" defaultValue="">
                                            <option value="">{translate("Choose…")}</option>{Object.entries(props.leaveTypes).map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                                        </select></label>}
                                        <input className="hr-input w-full" name="note" maxLength={500} placeholder={translate("Note (required to excuse or dismiss)")} />
                                        <div className="flex flex-wrap gap-2">{Object.entries(props.resolutions[item.type] || {}).map(([resolution, label]) => <button key={resolution} className="rounded border px-3 py-2 text-sm" name="resolution" value={resolution}>{label}</button>)}</div>
                                    </form>
                                </details>
                            </>}
                            {isOpen && !isMine && !actionable.has(item.exception_id) && <p className="text-xs text-muted-foreground">{translate("Waiting for")} {item.status === 'Open' && item.owner === 'employee' ? translate("the employee") : owners[item.owner] || item.owner}.</p>}
                        </article>;
                    })}
                </section>
            </div>
        </>
    );
}

Exceptions.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
