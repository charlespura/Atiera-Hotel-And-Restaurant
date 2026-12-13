import { RowAction } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Plan = { plan_id: string; position_id: string; position_title: string; department_name: string | null; incumbent: string | null; risk: string; notes: string | null };
type Candidate = { employee_id: string; name: string; current_position: string | null; readiness: string; development_plan: string | null; required: number; met: number; courses: number };
type Person = { employee_id: string; name: string; current_position: string | null; department_name: string | null };
type Props = { plans: Plan[]; candidates: Record<string, Candidate[]>; positions: Array<{ position_id: string; title: string; department_name: string | null }>;
    employees: Person[]; canManage: boolean; risks: string[]; readiness: string[] };
const base = '/hr2/succession/plans';
const field = 'w-full rounded-md border bg-background px-3 py-2 text-sm';

function CreatePlan({ props }: { props: Props }) {
    const form = useForm({ action: 'create', position_id: '', incumbent: '', risk: 'Medium', notes: '' });
    return <Card><CardHeader><CardTitle>New plan for a key position</CardTitle></CardHeader><CardContent>
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(base, { preserveScroll: true }); }}>
            <label className="block space-y-1 text-sm"><span>Key position</span><select required className={field} value={form.data.position_id} onChange={(event) => form.setData('position_id', event.target.value)}><option value="">Choose position</option>{props.positions.map((row) => <option key={row.position_id} value={row.position_id}>{row.title}{row.department_name ? ` · ${row.department_name}` : ''}</option>)}</select></label>
            <label className="block space-y-1 text-sm"><span>Current incumbent</span><select className={field} value={form.data.incumbent} onChange={(event) => form.setData('incumbent', event.target.value)}><option value="">Vacant or unassigned</option>{props.employees.map((row) => <option key={row.employee_id} value={row.employee_id}>{row.name} · {row.department_name ?? 'No department'}</option>)}</select></label>
            <label className="block space-y-1 text-sm"><span>Risk of losing the incumbent</span><select className={field} value={form.data.risk} onChange={(event) => form.setData('risk', event.target.value)}>{props.risks.map((risk) => <option key={risk}>{risk}</option>)}</select></label>
            <label className="block space-y-1 text-sm"><span>Notes</span><textarea className={field} rows={3} maxLength={5000} value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} /></label>
            {Object.values(form.errors).map((message, index) => <p key={index} role="alert" className="text-sm text-destructive">{message}</p>)}
            <Button disabled={form.processing || !form.data.position_id}>Create plan</Button>
        </form>
    </CardContent></Card>;
}

function CandidateEditor({ plan, props }: { plan: Plan; props: Props }) {
    const form = useForm({ action: 'add_candidate', plan_id: plan.plan_id, employee_id: '', readiness: '1-2 years', development_plan: '' });
    return <form className="mt-5 grid gap-3 border-t pt-4 md:grid-cols-2 xl:grid-cols-4" onSubmit={(event) => { event.preventDefault(); form.post(base, { preserveScroll: true }); }}>
        <label className="space-y-1 text-sm"><span>Candidate</span><select required className={field} value={form.data.employee_id} onChange={(event) => form.setData('employee_id', event.target.value)}><option value="">Choose employee</option>{props.employees.map((row) => <option key={row.employee_id} value={row.employee_id}>{row.name} · {row.department_name ?? 'No department'}</option>)}</select></label>
        <label className="space-y-1 text-sm"><span>Readiness</span><select className={field} value={form.data.readiness} onChange={(event) => form.setData('readiness', event.target.value)}>{props.readiness.map((value) => <option key={value}>{value}</option>)}</select></label>
        <label className="space-y-1 text-sm md:col-span-2"><span>Development plan</span><textarea className={field} rows={2} maxLength={5000} value={form.data.development_plan} onChange={(event) => form.setData('development_plan', event.target.value)} /></label>
        {Object.values(form.errors).map((message, index) => <p key={index} role="alert" className="text-sm text-destructive md:col-span-2">{message}</p>)}
        <div className="md:col-span-2"><Button disabled={form.processing || !form.data.employee_id}>Save candidate</Button></div>
    </form>;
}

function PlanCard({ plan, props }: { plan: Plan; props: Props }) {
    const candidates = props.candidates[plan.plan_id] ?? [];
    const remove = (employeeId: string) => {
        const form = { action: 'remove_candidate', plan_id: plan.plan_id, employee_id: employeeId };
        routerPost(form);
    };
    const removePlan = () => {
        if (window.confirm('Delete this plan and its candidate list?')) routerPost({ action: 'delete_plan', plan_id: plan.plan_id });
    };
    return <Card><CardHeader className="flex flex-row items-start justify-between gap-3"><div><CardTitle>{plan.position_title}</CardTitle><p className="mt-1 text-sm text-muted-foreground">{plan.department_name ?? 'Unassigned department'} · Incumbent: {plan.incumbent ?? 'vacant'}</p></div><span className={`rounded-full border px-3 py-1 text-sm ${plan.risk === 'High' ? 'border-destructive text-destructive' : ''}`}>{plan.risk} risk</span></CardHeader>
        <CardContent>{plan.notes && <p className="mb-4 text-sm text-muted-foreground">{plan.notes}</p>}
            <div className="ui-table-scroll overflow-x-auto"><table className="ui-table w-full text-left text-sm"><thead><tr className="border-b text-muted-foreground"><th className="p-2">Candidate</th><th className="p-2">Readiness</th><th className="p-2">Competency fit</th><th className="p-2">Development plan</th>{props.canManage && <th className="p-2">Actions</th>}</tr></thead><tbody>
                {candidates.map((candidate) => <tr key={candidate.employee_id} className="border-b align-top"><td className="p-2"><strong>{candidate.name}</strong><p className="text-muted-foreground">{candidate.current_position ?? 'No current position'} · {candidate.courses} course(s) completed</p></td><td className="p-2">{candidate.readiness}</td><td className="p-2">{candidate.required ? <><div className="h-2 w-28 rounded bg-muted"><div className="h-2 rounded bg-primary" style={{ width: `${Math.round(candidate.met / candidate.required * 100)}%` }} /></div><small>{candidate.met}/{candidate.required} met</small></> : <span className="text-muted-foreground">No requirements set</span>}</td><td className="max-w-sm whitespace-pre-wrap p-2">{candidate.development_plan ?? '—'}</td>{props.canManage && <td className="p-2"><RowAction kind="delete" label="Remove" onClick={() => remove(candidate.employee_id)} /></td>}</tr>)}
            </tbody></table>{candidates.length === 0 && <p className="py-4 text-sm text-muted-foreground">No candidates yet.</p>}</div>
            {props.canManage && <><CandidateEditor plan={plan} props={props} /><div className="mt-3 flex justify-end"><Button variant="destructive" onClick={removePlan}>Delete plan</Button></div></>}
        </CardContent></Card>;
}

function routerPost(data: Record<string, string>) {
    router.post(base, data, { preserveScroll: true });
}

export default function Plans(props: Props) {
    const flash = usePage<{ flash?: { success?: string; info?: string; warning?: string; danger?: string } }>().props.flash;
    const message = flash?.success || flash?.info || flash?.warning || flash?.danger;
    return <><Head title="Succession plans" /><div className="space-y-6">
        <header><PageTitle title="Succession plans" fallback /><p className="text-sm text-muted-foreground">Confidential development plans for key positions. Candidates are not notified.</p></header>
        {message && <p role={flash?.danger ? 'alert' : 'status'} className="rounded border p-3 text-sm">{message}</p>}
        <div className="hr-split hr-split-form"><div className="space-y-5">{props.plans.map((plan) => <PlanCard key={plan.plan_id} plan={plan} props={props} />)}{props.plans.length === 0 && <Card><CardContent className="py-6 text-sm text-muted-foreground">No succession plans yet.</CardContent></Card>}</div>{props.canManage && <CreatePlan props={props} />}</div>
    </div></>;
}
Plans.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
