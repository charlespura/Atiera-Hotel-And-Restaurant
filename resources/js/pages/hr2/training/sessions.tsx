import { RowAction } from '@/components/erp';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Session = { session_id: string; title: string; description: string | null; trainer: string | null; location: string | null; starts_at: string; ends_at: string; capacity: number | null; status: string; participants: number; present: number; avg_rating: number | null; facility_reservation_id: string | null; estimated_cost: number; budget_override_reason: string | null };
type Participant = { employee_id: string; name: string; department_name: string | null; attendance: string; rating: number | null; feedback: string | null };
type Props = { canManage: boolean; canMark: boolean; canOverrideBudget: boolean; me: { department_id: string | null }; session: Session | null; sessions: Session[]; participants: Participant[];
    conflicts: Record<string, string>; bill: { bill_no: string; gross_amount: number; status: string } | null; reservation: { status: string; name: string } | null;
    employees: Array<{ employee_id: string; name: string; department_id: string | null }>;
    facilities: Array<{ facility_id: string; name: string; capacity: number | null }>;
    departments: Array<{ department_id: string; name: string }> };
const base = '/hr2/training/sessions';
const control = 'w-full rounded-md border bg-background px-3 py-2 text-sm';
const dateTime = (value: string) => new Date(value.replace(' ', 'T')).toLocaleString();

function CreateSession({ props }: { props: Props }) {
    const form = useForm({ action: 'create', title: '', description: '', trainer: '', location: '', starts_at: '', ends_at: '', capacity: '', facility_id: '', estimated_cost: '0', department_id: props.me.department_id ?? '', budget_reason: '' });
    return <Card><CardHeader><CardTitle>New session</CardTitle></CardHeader><CardContent><form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(base); }}>
        <label className="block space-y-1 text-sm"><span>Title</span><Input required maxLength={200} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} /></label>
        <label className="block space-y-1 text-sm"><span>Description</span><textarea className={control} rows={2} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} /></label>
        <div className="grid gap-3 sm:grid-cols-2"><label className="block space-y-1 text-sm"><span>Starts</span><Input required type="datetime-local" value={form.data.starts_at} onChange={(event) => form.setData('starts_at', event.target.value)} /></label><label className="block space-y-1 text-sm"><span>Ends</span><Input required type="datetime-local" value={form.data.ends_at} onChange={(event) => form.setData('ends_at', event.target.value)} /></label></div>
        <div className="grid gap-3 sm:grid-cols-2"><label className="block space-y-1 text-sm"><span>Trainer</span><Input maxLength={128} value={form.data.trainer} onChange={(event) => form.setData('trainer', event.target.value)} /></label><label className="block space-y-1 text-sm"><span>Capacity</span><Input type="number" min={1} value={form.data.capacity} onChange={(event) => form.setData('capacity', event.target.value)} /></label></div>
        <label className="block space-y-1 text-sm"><span>Room or hall (books ADM Facilities)</span><select className={control} value={form.data.facility_id} onChange={(event) => form.setData('facility_id', event.target.value)}><option value="">No room needed / outside venue</option>{props.facilities.map((facility) => <option key={facility.facility_id} value={facility.facility_id}>{facility.name}{facility.capacity ? ` · ${facility.capacity} people` : ''}</option>)}</select></label>
        <label className="block space-y-1 text-sm"><span>Other location (outside venue, online)</span><Input maxLength={128} value={form.data.location} onChange={(event) => form.setData('location', event.target.value)} /></label>
        <div className="grid gap-3 sm:grid-cols-2"><label className="block space-y-1 text-sm"><span>Estimated cost (trainer fee, materials)</span><Input type="number" min={0} step="0.01" value={form.data.estimated_cost} onChange={(event) => form.setData('estimated_cost', event.target.value)} /></label><label className="block space-y-1 text-sm"><span>Paid by department</span><select className={control} value={form.data.department_id} onChange={(event) => form.setData('department_id', event.target.value)}><option value="">Use my department</option>{props.departments.map((department) => <option key={department.department_id} value={department.department_id}>{department.name}</option>)}</select></label></div>
        {props.canOverrideBudget && <label className="block space-y-1 text-sm"><span>Reason if over budget</span><Input maxLength={500} value={form.data.budget_reason} onChange={(event) => form.setData('budget_reason', event.target.value)} /></label>}
        <p className="text-xs text-muted-foreground">The cost is checked against the department’s 5800 training budget. Finance links the trainer’s bill to this session in Payables.</p>
        {Object.values(form.errors).map((error, index) => <p role="alert" key={index} className="text-sm text-destructive">{error}</p>)}
        <Button disabled={form.processing}>Create session</Button>
    </form></CardContent></Card>;
}

function Attendance({ props }: { props: Props }) {
    const form = useForm({ action: 'attendance', attendance: Object.fromEntries(props.participants.map((row) => [row.employee_id, row.attendance])) as Record<string, string> });
    return <form className="space-y-3" onSubmit={(event) => { event.preventDefault(); form.post(base + '?id=' + encodeURIComponent(props.session!.session_id), { preserveScroll: true }); }}>
        <div className="ui-table-scroll overflow-x-auto"><table className="ui-table w-full text-left text-sm"><thead><tr className="border-b"><th className="p-2">Participant</th><th className="p-2">HR3 shift</th><th className="p-2">Attendance</th><th className="p-2">Feedback</th>{props.canManage && <th />}</tr></thead><tbody>
            {props.participants.map((participant) => <tr key={participant.employee_id} className="border-b"><td className="p-2">{participant.name}<p className="text-xs text-muted-foreground">{participant.department_name}</p></td><td className="p-2">{props.conflicts[participant.employee_id] ? <span className="text-amber-700">Conflict: {props.conflicts[participant.employee_id]}</span> : <span className="text-muted-foreground">Free</span>}</td><td className="p-2">{props.canMark && props.session?.status !== 'Cancelled' ? <select aria-label={'Attendance for ' + participant.name} className={control} value={form.data.attendance[participant.employee_id]} onChange={(event) => form.setData('attendance', { ...form.data.attendance, [participant.employee_id]: event.target.value })}>{['Invited', 'Present', 'Absent'].map((status) => <option key={status}>{status}</option>)}</select> : participant.attendance}</td><td className="p-2">{participant.rating ? participant.rating + '/5 ' : ''}<span className="text-xs text-muted-foreground">{participant.feedback}</span></td>{props.canManage && <td className="p-2"><RemoveParticipant sessionId={props.session!.session_id} participant={participant} /></td>}</tr>)}
        </tbody></table>{props.participants.length === 0 && <p className="py-4 text-sm text-muted-foreground">No participants yet.</p>}</div>
        {props.participants.length > 0 && props.canMark && props.session?.status !== 'Cancelled' && <Button disabled={form.processing}>Save attendance</Button>}
    </form>;
}

function RemoveParticipant({ sessionId, participant }: { sessionId: string; participant: Participant }) {
    const form = useForm({ action: 'remove', employee_id: participant.employee_id });
    return <RowAction kind="delete" label="Remove" disabled={form.processing} onClick={() => { if (window.confirm('Remove ' + participant.name + ' from this session?')) form.post(base + '?id=' + encodeURIComponent(sessionId)); }} />;
}

function AddParticipants({ props }: { props: Props }) {
    const form = useForm({ action: 'add_participants', employees: [] as string[] });
    return <Card><CardHeader><CardTitle>Add participants</CardTitle></CardHeader><CardContent><form className="space-y-3" onSubmit={(event) => { event.preventDefault(); form.post(base + '?id=' + encodeURIComponent(props.session!.session_id), { preserveScroll: true }); }}>
        <label className="block space-y-1 text-sm"><span>Employees (hold Ctrl/Cmd to pick several)</span><select required multiple size={8} className={control} value={form.data.employees} onChange={(event) => form.setData('employees', Array.from(event.target.selectedOptions, (option) => option.value))}>{props.employees.map((employee) => <option key={employee.employee_id} value={employee.employee_id}>{employee.name}</option>)}</select></label>
        <Button disabled={form.processing}>Add and notify</Button>
    </form></CardContent></Card>;
}

export default function Sessions(props: Props) {
    const flash = usePage<{ flash?: { success?: string; warning?: string; danger?: string } }>().props.flash;
    return <><Head title={props.session?.title ?? 'Training sessions'} /><div className="space-y-6">
        <header className="flex flex-wrap items-end justify-between gap-3"><div><h2 className="hr-card-title" style={{ margin: 0 }}>{props.session?.title ?? 'Training sessions'}</h2><p className="text-sm text-muted-foreground">Classroom training with HR3 schedule checks</p></div><Link className="text-sm underline" href="/hr2/learning/my-learning">My learning</Link></header>
        {(flash?.success || flash?.warning || flash?.danger) && <p role={flash?.danger ? 'alert' : 'status'} className="rounded border p-3 text-sm">{[flash.success, flash.warning, flash.danger].filter(Boolean).join(' ')}</p>}
        {!props.session ? <div className={'grid items-start gap-6 ' + (props.canManage ? 'xl:grid-cols-[minmax(0,1fr)_380px]' : '')}>
            <Card><CardHeader><CardTitle>Sessions</CardTitle></CardHeader><CardContent><div className="ui-table-scroll overflow-x-auto"><table className="ui-table w-full text-left text-sm"><thead><tr className="border-b"><th className="p-2">Session</th><th className="p-2">When</th><th className="p-2">Participants</th><th className="p-2">Rating</th><th className="p-2">Status</th></tr></thead><tbody>
                {props.sessions.map((session) => <tr key={session.session_id} className="border-b"><td className="p-2"><Link className="underline" href={base + '?id=' + encodeURIComponent(session.session_id)}>{session.title}</Link><p className="text-xs text-muted-foreground">{session.location}</p></td><td className="p-2">{dateTime(session.starts_at)}</td><td className="p-2">{session.present} present / {session.participants}</td><td className="p-2">{session.avg_rating ? session.avg_rating + '/5' : '—'}</td><td className="p-2">{session.status}</td></tr>)}
            </tbody></table>{props.sessions.length === 0 && <p className="py-4 text-sm text-muted-foreground">No training sessions yet.</p>}</div></CardContent></Card>
            {props.canManage && <CreateSession props={props} />}
        </div> : <div className="hr-split hr-split-form">
            <div className="space-y-4"><Card><CardHeader><CardTitle className="flex items-center justify-between gap-3">Session details <span className="rounded border px-2 py-1 text-xs">{props.session.status}</span></CardTitle></CardHeader><CardContent className="space-y-4 text-sm">
                <dl className="grid gap-x-3 gap-y-2 sm:grid-cols-[100px_1fr]"><dt className="font-medium">When</dt><dd>{dateTime(props.session.starts_at)} – {dateTime(props.session.ends_at)}</dd><dt className="font-medium">Where</dt><dd>{props.session.location || '—'}</dd><dt className="font-medium">Trainer</dt><dd>{props.session.trainer || '—'}</dd><dt className="font-medium">Capacity</dt><dd>{props.participants.length}{props.session.capacity ? ' / ' + props.session.capacity : ''}</dd>
                    {props.reservation && <><dt className="font-medium">Room (ADM)</dt><dd>{props.reservation.name} · {props.reservation.status}</dd></>}{props.session.estimated_cost > 0 && <><dt className="font-medium">Cost (FIN)</dt><dd>₱{Number(props.session.estimated_cost).toLocaleString()} estimated · {props.bill ? `billed ${props.bill.bill_no} ₱${Number(props.bill.gross_amount).toLocaleString()} ${props.bill.status === 'Open' ? 'Unpaid' : props.bill.status}` : 'committed against the 5800 training budget'}{props.session.budget_override_reason && <p className="mt-1 text-amber-700">Over budget: {props.session.budget_override_reason}</p>}</dd></>}</dl>
                {props.session.description && <p className="text-muted-foreground">{props.session.description}</p>}{Object.keys(props.conflicts).length > 0 && <p role="status" className="rounded border border-amber-600 p-3">HR3 schedule conflicts: {Object.keys(props.conflicts).length} participant(s) have a shift during this session. Adjust their schedule or the session.</p>}
            </CardContent></Card>
                <Card><CardHeader><CardTitle>Participants and attendance</CardTitle></CardHeader><CardContent><Attendance props={props} /></CardContent></Card>
                {props.canManage && props.session.status === 'Scheduled' && <Card><CardContent className="flex flex-wrap gap-3 pt-6"><SessionAction sessionId={props.session.session_id} action="complete" label="Mark completed" /><SessionAction sessionId={props.session.session_id} action="cancel" label="Cancel session" confirm="Cancel this session? Participants stay on record." /></CardContent></Card>}
            </div>
            {props.canManage && props.session.status === 'Scheduled' && <AddParticipants props={props} />}
        </div>}
    </div></>;
}

function SessionAction({ sessionId, action, label, confirm }: { sessionId: string; action: 'complete' | 'cancel'; label: string; confirm?: string }) {
    const form = useForm({ action });
    return <form onSubmit={(event) => { event.preventDefault(); if (!confirm || window.confirm(confirm)) form.post(base + '?id=' + encodeURIComponent(sessionId)); }}><Button variant={action === 'cancel' ? 'destructive' : 'default'} disabled={form.processing}>{label}</Button></form>;
}
Sessions.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
