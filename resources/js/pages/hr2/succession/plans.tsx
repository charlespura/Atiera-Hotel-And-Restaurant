import { t as translate } from '@/lib/i18n';
import { RowAction, FlashMessage, DataTable } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from '@inertiajs/react';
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
    return <Card><CardHeader><CardTitle>{translate("New plan for a key position")}</CardTitle></CardHeader><CardContent>
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(base, { preserveScroll: true }); }}>
            <label className="block space-y-1 text-sm"><span>{translate("Key position")}</span><select required className={field} value={form.data.position_id} onChange={(event) => form.setData('position_id', event.target.value)}><option value="">{translate("Choose position")}</option>{props.positions.map((row) => <option key={row.position_id} value={row.position_id}>{row.title}{row.department_name ? ` · ${row.department_name}` : ''}</option>)}</select></label>
            <label className="block space-y-1 text-sm"><span>{translate("Current incumbent")}</span><select className={field} value={form.data.incumbent} onChange={(event) => form.setData('incumbent', event.target.value)}><option value="">{translate("Vacant or unassigned")}</option>{props.employees.map((row) => <option key={row.employee_id} value={row.employee_id}>{row.name}  {translate("·")} {row.department_name ?? translate("No department")}</option>)}</select></label>
            <label className="block space-y-1 text-sm"><span>{translate("Risk of losing the incumbent")}</span><select className={field} value={form.data.risk} onChange={(event) => form.setData('risk', event.target.value)}>{props.risks.map((risk) => <option key={risk}>{risk}</option>)}</select></label>
            <label className="block space-y-1 text-sm"><span>{translate("Notes")}</span><textarea className={field} rows={3} maxLength={5000} value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} /></label>
            {Object.values(form.errors).map((message, index) => <p key={index} role="alert" className="text-sm text-destructive">{message}</p>)}
            <Button disabled={form.processing || !form.data.position_id}>{translate("Create plan")}</Button>
        </form>
    </CardContent></Card>;
}

function CandidateEditor({ plan, props }: { plan: Plan; props: Props }) {
    const form = useForm({ action: 'add_candidate', plan_id: plan.plan_id, employee_id: '', readiness: '1-2 years', development_plan: '' });
    return <form className="mt-5 grid gap-3 border-t pt-4 md:grid-cols-2 xl:grid-cols-4" onSubmit={(event) => { event.preventDefault(); form.post(base, { preserveScroll: true }); }}>
        <label className="space-y-1 text-sm"><span>{translate("Candidate")}</span><select required className={field} value={form.data.employee_id} onChange={(event) => form.setData('employee_id', event.target.value)}><option value="">{translate("Choose employee")}</option>{props.employees.map((row) => <option key={row.employee_id} value={row.employee_id}>{row.name}  {translate("·")} {row.department_name ?? translate("No department")}</option>)}</select></label>
        <label className="space-y-1 text-sm"><span>{translate("Readiness")}</span><select className={field} value={form.data.readiness} onChange={(event) => form.setData('readiness', event.target.value)}>{props.readiness.map((value) => <option key={value}>{value}</option>)}</select></label>
        <label className="space-y-1 text-sm md:col-span-2"><span>{translate("Development plan")}</span><textarea className={field} rows={2} maxLength={5000} value={form.data.development_plan} onChange={(event) => form.setData('development_plan', event.target.value)} /></label>
        {Object.values(form.errors).map((message, index) => <p key={index} role="alert" className="text-sm text-destructive md:col-span-2">{message}</p>)}
        <div className="md:col-span-2"><Button disabled={form.processing || !form.data.employee_id}>{translate("Save candidate")}</Button></div>
    </form>;
}

function PlanCard({ plan, props }: { plan: Plan; props: Props }) {
    const candidates = props.candidates[plan.plan_id] ?? [];
    const remove = (employeeId: string) => {
        const form = { action: 'remove_candidate', plan_id: plan.plan_id, employee_id: employeeId };
        routerPost(form);
    };
    const removePlan = () => {
        if (window.confirm(translate("Delete this plan and its candidate list?"))) routerPost({ action: 'delete_plan', plan_id: plan.plan_id });
    };
    return <Card><CardHeader className="flex flex-row items-start justify-between gap-3"><div><CardTitle>{plan.position_title}</CardTitle><p className="mt-1 text-sm text-muted-foreground">{plan.department_name ?? translate("Unassigned department")}  {translate("· Incumbent:")} {plan.incumbent ?? translate("vacant")}</p></div><span className={`rounded-full border px-3 py-1 text-sm ${plan.risk === 'High' ? 'border-destructive text-destructive' : ''}`}>{plan.risk}  {translate("risk")}</span></CardHeader>
        <CardContent>{plan.notes && <p className="mb-4 text-sm text-muted-foreground">{plan.notes}</p>}
            <div className="ui-table-scroll overflow-x-auto"><DataTable label={translate("Records")} rows={candidates} rowKey={(candidate) => String(candidate.employee_id)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Candidate"), cell: (candidate) => <><strong>{candidate.name}</strong><p className="text-muted-foreground">{candidate.current_position ?? translate("No current position")}  {translate("·")} {candidate.courses}  {translate("course(s) completed")}</p></> },
    { label: translate("Readiness"), cell: (candidate) => candidate.readiness },
    { label: translate("Competency fit"), cell: (candidate) => candidate.required ? <><div className="h-2 w-28 rounded bg-muted"><div className="h-2 rounded bg-primary" style={{ width: `${Math.round(candidate.met / candidate.required * 100)}%` }} /></div><small>{candidate.met}/{candidate.required}  {translate("met")}</small></> : <span className="text-muted-foreground">{translate("No requirements set")}</span> },
    { label: translate("Development plan"), cell: (candidate) => candidate.development_plan ?? '—' },
    ...(props.canManage ? [{ label: translate("Actions"), cell: (candidate: NonNullable<typeof candidates>[number]) => <><RowAction kind="delete" label={translate("Remove")} onClick={() => remove(candidate.employee_id)} /></> }] : []),
]} />{candidates.length === 0 && <p className="py-4 text-sm text-muted-foreground">{translate("No candidates yet.")}</p>}</div>
            {props.canManage && <><CandidateEditor plan={plan} props={props} /><div className="mt-3 flex justify-end"><RowAction kind="delete" label={translate("Delete plan")} onClick={removePlan} /></div></>}
        </CardContent></Card>;
}

function routerPost(data: Record<string, string>) {
    router.post(base, data, { preserveScroll: true });
}

export default function Plans(props: Props) {
    return <><Head title={translate("Succession plans")} /><div className="space-y-6">
        <header><PageTitle title={translate("Succession plans")} fallback /><p className="text-sm text-muted-foreground">{translate("Confidential development plans for key positions. Candidates are not notified.")}</p></header>
        <FlashMessage />
        <div className="hr-split hr-split-form"><div className="space-y-5">{props.plans.map((plan) => <PlanCard key={plan.plan_id} plan={plan} props={props} />)}{props.plans.length === 0 && <Card><CardContent className="py-6 text-sm text-muted-foreground">{translate("No succession plans yet.")}</CardContent></Card>}</div>{props.canManage && <CreatePlan props={props} />}</div>
    </div></>;
}
Plans.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
