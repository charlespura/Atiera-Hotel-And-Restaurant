import { t as translate } from '@/lib/i18n';
import { FlashMessage } from '@/components/erp';
import { EmployeePicker } from '@/components/erp/employee-picker';
import { PageTitle } from '@/components/shell/page-title';
import AppLayout from '@/layouts/app-layout';
import type { ReactNode } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Correction = Record<string, string | null> & {
    correction_id: string;
    employee_id: string;
    work_date: string;
    status: string;
    clock_in: string | null;
    clock_out: string | null;
    old_clock_in: string | null;
    old_clock_out: string | null;
    reason: string;
    name?: string;
};

type Day = { date: string; label: string; shift: string; in: string; out: string; recorded: string; pending: boolean };
type Props = {
    currentEmployeeId: string;
    selectedEmployeeId: string;
    selectedDate: string;
    exceptionId: string;
    canApprove: boolean;
    canFile: boolean;
    canEnterForOthers: boolean;
    hrEntry: boolean;
    employeeOptions: Record<string, string>;
    days: Day[];
    mine: Correction[];
    queue: Correction[];
    history: Correction[];
    filters: Record<string, string>;
    reasons: Record<string, string>;
};

const page = '/hr3/time-attendance/corrections';

export default function Corrections(props: Props) {
    const selectedDay = props.days.find((day) => day.date === props.selectedDate);
    const form = useForm({
        action: 'file', correction_id: '', employee_id: props.canEnterForOthers ? props.selectedEmployeeId : props.currentEmployeeId,
        work_date: props.selectedDate, clock_in: selectedDay?.in || '', clock_out: selectedDay?.out || '', reason_type: 'forgot', reason: '', exception_id: props.exceptionId, note: '',
    });
    function submit(event: FormEvent<HTMLFormElement>, action: string, id = '') {
        event.preventDefault();
        form.transform((data) => ({ ...data, action, correction_id: id || data.correction_id }));
        form.post(window.location.pathname + window.location.search);
    }

    const hasForm = props.canFile || props.canEnterForOthers;
    const [rejecting, setRejecting] = useState('');

    return (
        <>
            <Head title={translate("Attendance Corrections")} />
            <div className="space-y-6">
                <header>
                    <PageTitle title={translate("Attendance Corrections")} fallback />
                    <p className="mt-1 text-sm text-muted-foreground">{translate("Request or enter a correction to a scheduled shift's clock-in or clock-out.")}</p>
                </header>
                <FlashMessage />

                <div className={hasForm ? 'hr-split' : ''}>
                <div className="space-y-6">


                {props.canApprove && <section className="hr-card space-y-3">
                    <h2 className="text-lg font-medium">{translate("Waiting for approval")}</h2>
                    {props.queue.length === 0 ? <p className="text-sm text-muted-foreground">{translate("No pending corrections.")}</p> : props.queue.map((item) => <article key={item.correction_id} className="flex flex-wrap items-center justify-between gap-3 border-t py-3">
                        <div><p className="font-medium">{item.name}  {translate("·")} {item.work_date}</p><p className="text-sm text-muted-foreground">{item.old_clock_in || translate("No clock-in")} → {item.clock_in || translate("unchanged")}  {translate("·")} {item.old_clock_out || translate("No clock-out")} → {item.clock_out || translate("unchanged")}  {translate("·")} {item.reason}</p></div>
                        <div className="flex gap-2">
                            <form onSubmit={(event) => submit(event, 'approve', item.correction_id)}><button className="ui-button ui-button-primary" disabled={form.processing}>{translate("Approve")}</button></form>
                            {rejecting === item.correction_id ? <form className="flex flex-wrap items-center gap-2" onSubmit={(event) => {
                                event.preventDefault();
                                if (!form.data.note.trim()) return;
                                form.transform((data) => ({ ...data, action: 'reject', correction_id: item.correction_id }));
                                form.post(window.location.pathname + window.location.search, { onSuccess: () => { setRejecting(''); form.setData('note', ''); } });
                            }}>
                                <input className="hr-input" required autoFocus maxLength={500} placeholder={translate("Reason for rejecting")} aria-label={translate("Reason for rejecting")} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} />
                                <button className="ui-button ui-button-danger" disabled={form.processing}>{translate("Reject")}</button>
                                <button type="button" className="ui-button ui-button-secondary" onClick={() => setRejecting('')}>{translate("Cancel")}</button>
                            </form> : <button type="button" className="ui-button ui-button-secondary" onClick={() => { form.setData('note', ''); setRejecting(item.correction_id); }}>{translate("Reject")}</button>}
                        </div>
                    </article>)}
                </section>}

                <section className="hr-card space-y-3">
                    <h2 className="text-lg font-medium">{translate("My corrections")}</h2>
                    {props.mine.length === 0 ? <p className="text-sm text-muted-foreground">{translate("No correction requests yet.")}</p> : props.mine.map((item) => <article key={item.correction_id} className="flex flex-wrap justify-between gap-3 border-t py-3">
                        <div><p className="font-medium">{item.work_date}  {translate("·")} {item.status}</p><p className="text-sm text-muted-foreground">{item.clock_in || '—'} / {item.clock_out || '—'}  {translate("·")} {item.reason}</p></div>
                        {item.status === 'Pending' && <form onSubmit={(event) => submit(event, 'cancel', item.correction_id)}><button className="ui-button ui-button-secondary">{translate("Cancel request")}</button></form>}
                    </article>)}
                </section>

                {props.canApprove && <section className="hr-card space-y-3">
                    <h2 className="text-lg font-medium">{translate("Correction history")}</h2>
                    <form method="get" action={page} className="flex flex-wrap items-end gap-3">
                        <label className="space-y-1 text-sm"><span className="block">{translate("From")}</span><input className="hr-input" type="date" name="from" defaultValue={props.filters.from} /></label>
                        <label className="space-y-1 text-sm"><span className="block">{translate("To")}</span><input className="hr-input" type="date" name="to" defaultValue={props.filters.to} /></label>
                        <label className="space-y-1 text-sm"><span className="block">{translate("Employee")}</span><input className="hr-input" type="search" name="q" placeholder={translate("Name or employee code")} defaultValue={props.filters.q} /></label>
                        <label className="space-y-1 text-sm"><span className="block">{translate("Status")}</span><select className="hr-input" name="status" defaultValue={props.filters.status}><option value="">{translate("All statuses")}</option>{['Pending', 'Approved', 'Rejected', 'Cancelled'].map((status) => <option key={status}>{translate(status, undefined, 'status')}</option>)}</select></label>
                        <button className="ui-button ui-button-secondary">{translate("Filter")}</button>
                    </form>
                    {props.history.length === 0 ? <p className="text-sm text-muted-foreground">{translate("No corrections match these filters.")}</p> : props.history.map((item) => <article key={item.correction_id} className="border-t py-3">
                        <p className="font-medium">{item.name}  {translate("·")} {item.work_date}  {translate("·")} {item.status}</p>
                        <p className="text-sm text-muted-foreground">{item.old_clock_in || translate("No clock-in")} → {item.clock_in || translate("unchanged")}  {translate("·")} {item.old_clock_out || translate("No clock-out")} → {item.clock_out || translate("unchanged")}  {translate("·")} {item.reason}{item.review_note ? ` · ${item.review_note}` : ''}</p>
                    </article>)}
                </section>}
                </div>
                {hasForm && (<aside>
                    <section id="correctionForm" className="hr-card space-y-4">
                        <h2 className="text-lg font-medium">{props.hrEntry ? translate("Enter a correction for an employee") : translate("Request or enter a correction")}</h2>
                        <form onSubmit={(event) => submit(event, 'file')} className="grid gap-4">
                            {props.canEnterForOthers && <label className="space-y-1 text-sm"><span className="block">{translate("Employee")}</span>
                                <EmployeePicker name="employee_id" value={form.data.employee_id} options={props.employeeOptions} extraOptions={props.canFile ? [{ value: props.currentEmployeeId, label: translate("Myself") }] : []} onChange={(id) => router.get(page, { employee_id: id }, { preserveScroll: true })} required />
                            </label>}
                            <label className="space-y-1 text-sm"><span className="block">{translate("Scheduled day")}</span>
                                <select className="hr-input w-full" name="work_date" value={form.data.work_date} onChange={(event) => {
                                    const selected = props.days.find((day) => day.date === event.target.value);
                                    form.setData('work_date', event.target.value);
                                    form.setData('clock_in', selected?.in || '');
                                    form.setData('clock_out', selected?.out || '');
                                }} required>
                                    <option value="">{translate("Select day")}</option>{props.days.map((day) => <option key={day.date} value={day.date} disabled={day.pending}>{day.label} — {day.shift}{day.pending ? translate(" (pending)") : ''}</option>)}
                                </select>
                            </label>
                            {props.days.find((day) => day.date === form.data.work_date) && <p className="text-sm text-muted-foreground ">{translate("Recorded:")} {props.days.find((day) => day.date === form.data.work_date)?.recorded}</p>}
                            <label className="space-y-1 text-sm"><span className="block">{translate("Clock-in")}</span><input className="hr-input w-full" type="time" name="clock_in" value={form.data.clock_in} onChange={(event) => form.setData('clock_in', event.target.value)} /></label>
                            <label className="space-y-1 text-sm"><span className="block">{translate("Clock-out")}</span><input className="hr-input w-full" type="time" name="clock_out" value={form.data.clock_out} onChange={(event) => form.setData('clock_out', event.target.value)} /></label>
                            <label className="space-y-1 text-sm"><span className="block">{translate("Reason")}</span><select className="hr-input w-full" name="reason_type" value={form.data.reason_type} onChange={(event) => form.setData('reason_type', event.target.value)}>{Object.entries(props.reasons).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></label>
                            <label className="space-y-1 text-sm"><span className="block">{translate("Additional details")}</span><input className="hr-input w-full" name="reason" maxLength={500} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} /></label>
                            <button className="ui-button ui-button-primary justify-self-start" disabled={form.processing}>{translate("Submit correction")}</button>
                        </form>
                    </section>
                </aside>)}
                </div>
            </div>
        </>
    );
}

Corrections.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
